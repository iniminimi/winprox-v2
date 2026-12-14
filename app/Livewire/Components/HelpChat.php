<?php

namespace App\Livewire\Components;

use App\Actions\HelpChat\EscalateHelpChatAnswerAction;
use App\Actions\HelpChat\ProcessHelpChatMessageAction;
use App\Models\ClockPoint;
use App\Models\Tenant;
use App\Support\Portal\PortalEntryToken;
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
            $this->makeMessage('assistant', __('help.escalated')),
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
        return view('livewire.components.help-chat');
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


