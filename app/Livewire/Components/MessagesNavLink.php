<?php

declare(strict_types=1);

namespace App\Livewire\Components;

use App\Actions\Messages\CountUnreadDirectMessagesAction;
use App\Data\Messages\MessageParticipant;
use App\Models\DirectMessage;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Component;

/** Menu-item Berichten met teller voor ongelezen berichten. */
class MessagesNavLink extends Component
{
    use AuthorizesRequests;

    /** Bij het laden bepaald; een poll-request heeft een andere route. */
    public bool $active = false;

    public function mount(): void
    {
        $this->active = request()->routeIs('messages.*');
    }

    public function render(CountUnreadDirectMessagesAction $count)
    {
        $user = auth()->user();
        $unread = 0;
        if ($user instanceof User && $user->can('viewAny', DirectMessage::class)) {
            $unread = $count->handle((int) $user->tenant_id, MessageParticipant::user($user));
        }

        return view('livewire.components.messages-nav-link', ['unread' => $unread]);
    }
}
