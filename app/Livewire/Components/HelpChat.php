<?php

namespace App\Livewire\Components;

use App\Actions\HelpChat\EscalateHelpChatAnswerAction;
use App\Actions\HelpChat\ProcessHelpChatMessageAction;
use Livewire\Component;

class HelpChat extends Component
{
    /** @var list<array{id: int, role: string, content: string}> */
    public array $messages = [];

    public string $draft = '';

    public ?string $escalationQuestion = null;

    public ?string $escalationReply = null;

    public int $messageSeq = 0;

    /** Clock Point-portaal: zelfde antwoorden, zonder beheeraccount en zonder doorsturen. */
    public bool $portal = false;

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
        $user = auth()->user();
        if ($this->portal || $this->escalationQuestion === null || $user === null) {
            return;
        }

        $escalate->escalate(
            $user,
            $this->escalationQuestion,
            $this->escalationReply,
        );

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
}


