<?php

namespace App\Livewire\Components;

use App\Actions\HelpChat\EscalateHelpChatAnswerAction;
use App\Actions\HelpChat\ListHelpChatAnswersAction;
use App\Actions\HelpChat\MarkHelpChatAnswersSeenAction;
use App\Actions\HelpChat\ProcessHelpChatMessageAction;
use App\Models\ClockPoint;
use App\Models\Tenant;
use App\Support\Portal\PortalEntryToken;
use App\Support\ResolveAppLocale;
use Livewire\Attributes\On;
use Livewire\Component;

class HelpChat extends Component
{
    /** @var list<array{id: int, role: string, content: string}> */
    public array $messages = [];

    public string $draft = '';

    public ?string $escalationQuestion = null;

    public ?string $escalationReply = null;

    public int $messageSeq = 0;

    /** Clock Point-portaal: zelfde antwoorden, zonder beheeraccount. Doorsturen noemt het Clock Point. */
    public bool $portal = false;

    /** Token waarmee dit portaal geopend is. Alleen geldig samen met de sessie-grant. */
    public ?string $portalToken = null;

    public function mount(): void
    {
        if (! $this->portal || (is_string($this->portalToken) && $this->portalToken !== '')) {
            return;
        }

        $token = (string) request()->route('token', '');
        if ($token !== '' && PortalEntryToken::clockPointId($token) !== null) {
            $this->portalToken = $token;
        }
    }

    /**
     * Portaal: elke Livewire-request volgt de taal die op het portaal gekozen is
     * (ook pt/ro/pl, die de gewone taalkeuze van het beheer niet kent).
     */
    public function hydrate(): void
    {
        if ($this->portal) {
            app()->setLocale(ResolveAppLocale::resolve(request(), ResolveAppLocale::portalLocales()));
        }
    }

    /** Het portaal koos een andere taal: formulier opnieuw tonen en de kop van het venster bijwerken. */
    #[On('portal-locale-changed')]
    public function refreshLocale(): void
    {
        $this->dispatch('wp-help-labels', labels: self::labels());
    }

    /**
     * Teksten van het venster rond de chat, in de huidige taal.
     *
     * @return array{panel_title: string, avatar_alt: string, open_fab: string, close_fab: string, welcome: string}
     */
    public static function labels(): array
    {
        return [
            'panel_title' => __('help.panel_title'),
            'avatar_alt' => __('help.avatar_alt'),
            'open_fab' => __('help.open_fab'),
            'close_fab' => __('help.close_fab'),
            'welcome' => __('help.welcome'),
        ];
    }

    /** Venster geopend: de antwoorden van de helpdesk zijn gezien. */
    #[On('wp-help-opened')]
    public function markAnswersSeen(MarkHelpChatAnswersSeenAction $markSeen): void
    {
        $user = $this->portal ? null : auth()->user();
        if ($user !== null) {
            $markSeen->handle($user);
        }
    }

    public function send(ProcessHelpChatMessageAction $process): void
    {
        $text = trim($this->draft);

        if ($text === '') {
            return;
        }

        $user = $this->portal ? null : auth()->user();
        if (! $this->portal && $user === null) {
            return;
        }

        $this->draft = '';

        $rateKey = $user !== null
            ? 'help-chat:'.$user->id
            : 'help-chat:portal:'.session()->getId();

        $reply = $process->handle($user, $text, $rateKey);

        // Newest exchange at the top of the panel (under the form).
        array_unshift(
            $this->messages,
            $this->makeMessage('user', $text),
            $this->makeMessage($reply['role'], $reply['content']),
        );

        $this->escalationQuestion = $text;
        $this->escalationReply = $reply['content'];
    }

    public function escalateToHelpdesk(EscalateHelpChatAnswerAction $escalate): void
    {
        if ($this->escalationQuestion === null) {
            return;
        }

        if ($this->portal) {
            $clockPoint = $this->portalClockPoint();
            if ($clockPoint === null) {
                return;
            }

            $tenant = $clockPoint->tenant;
            if (! $tenant instanceof Tenant) {
                return;
            }

            $escalate->escalate(
                $tenant,
                null,
                $this->escalationQuestion,
                $this->escalationReply,
                $clockPoint->name,
            );
        } else {
            $user = auth()->user();
            if ($user === null) {
                return;
            }

            $tenant = $user->tenant;

            $escalate->escalate(
                $tenant instanceof Tenant ? $tenant : null,
                $user,
                $this->escalationQuestion,
                $this->escalationReply,
            );
        }

        $this->escalationQuestion = null;
        $this->escalationReply = null;

        array_unshift(
            $this->messages,
            $this->makeMessage('assistant', __($this->portal ? 'help.escalated' : 'help.escalated_followup')),
        );
    }

    /**
     * @return array{id: int, role: string, content: string}
     */
    protected function makeMessage(string $role, string $content): array
    {
        $this->messageSeq++;

        return [
            'id' => $this->messageSeq,
            'role' => $role,
            'content' => $content,
        ];
    }

    public function render()
    {
        $user = $this->portal ? null : auth()->user();
        $answers = $user !== null ? app(ListHelpChatAnswersAction::class)->handle($user) : collect();

        return view('livewire.components.help-chat', [
            'answers' => $answers,
            'hasUnseenAnswer' => $answers->contains(fn ($row): bool => $row->answer_seen_at === null),
        ]);
    }

    private function portalClockPoint(): ?ClockPoint
    {
        $token = $this->portalToken;
        if (! is_string($token) || $token === '') {
            return null;
        }

        $id = PortalEntryToken::clockPointId($token);
        if ($id === null) {
            return null;
        }

        return ClockPoint::query()->withoutGlobalScope('tenant')->find($id);
    }
}


