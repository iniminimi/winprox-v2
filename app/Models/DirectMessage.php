<?php

namespace App\Models;

use App\Data\Messages\MessageParticipant;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Een 1-op-1-bericht (Berichten v1). Privé: alleen afzender en ontvanger
 * lezen het. De tekst staat versleuteld in de database.
 */
class DirectMessage extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'sender_worker_id',
        'sender_user_id',
        'recipient_worker_id',
        'recipient_user_id',
        'description',
        'read_at',
    ];

    protected $casts = [
        'description' => 'encrypted',
        'read_at' => 'datetime',
    ];

    public function senderWorker(): BelongsTo
    {
        return $this->belongsTo(Worker::class, 'sender_worker_id');
    }

    public function senderUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }

    public function sender(): MessageParticipant
    {
        return $this->sender_worker_id !== null
            ? MessageParticipant::worker((int) $this->sender_worker_id)
            : MessageParticipant::user((int) $this->sender_user_id);
    }

    public function recipient(): MessageParticipant
    {
        return $this->recipient_worker_id !== null
            ? MessageParticipant::worker((int) $this->recipient_worker_id)
            : MessageParticipant::user((int) $this->recipient_user_id);
    }

    public function isSentBy(MessageParticipant $participant): bool
    {
        return $this->sender()->equals($participant);
    }

    /**
     * @param  Builder<DirectMessage>  $query
     * @return Builder<DirectMessage>
     */
    public function scopeSentBy(Builder $query, MessageParticipant $participant): Builder
    {
        return $participant->isWorker()
            ? $query->where('sender_worker_id', $participant->id)
            : $query->where('sender_user_id', $participant->id);
    }

    /**
     * @param  Builder<DirectMessage>  $query
     * @return Builder<DirectMessage>
     */
    public function scopeReceivedBy(Builder $query, MessageParticipant $participant): Builder
    {
        return $participant->isWorker()
            ? $query->where('recipient_worker_id', $participant->id)
            : $query->where('recipient_user_id', $participant->id);
    }

    /**
     * @param  Builder<DirectMessage>  $query
     * @return Builder<DirectMessage>
     */
    public function scopeInvolving(Builder $query, MessageParticipant $participant): Builder
    {
        return $query->where(function (Builder $inner) use ($participant) {
            $inner->where(fn (Builder $q) => $q->sentBy($participant))
                ->orWhere(fn (Builder $q) => $q->receivedBy($participant));
        });
    }

    /**
     * @param  Builder<DirectMessage>  $query
     * @return Builder<DirectMessage>
     */
    public function scopeBetween(Builder $query, MessageParticipant $a, MessageParticipant $b): Builder
    {
        return $query->where(function (Builder $inner) use ($a, $b) {
            $inner->where(fn (Builder $q) => $q->sentBy($a)->receivedBy($b))
                ->orWhere(fn (Builder $q) => $q->sentBy($b)->receivedBy($a));
        });
    }
}
