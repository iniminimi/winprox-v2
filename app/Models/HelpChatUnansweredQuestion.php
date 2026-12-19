<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HelpChatUnansweredQuestion extends Model
{
    /** Zo lang blijft een antwoord zichtbaar in de assistent. */
    public const ANSWER_VISIBLE_DAYS = 30;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'locale',
        'question',
        'answer',
        'answered_at',
        'answer_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'answered_at' => 'datetime',
            'answer_seen_at' => 'datetime',
        ];
    }

    /** Nog te beantwoorden door de helpdesk. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('answered_at');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
