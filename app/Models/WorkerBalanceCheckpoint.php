<?php

namespace App\Models;

use App\Enums\BalanceCheckpointReason;
use App\Enums\BalanceCounter;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ijkpunt van een saldo: vanaf `effective_date` geldt `balance_minutes` en
 * telt WinProx verder. `calculated_minutes` onthoudt het berekende saldo net
 * vóór die dag (bv. wat er bij een uitbetaling opstond).
 */
class WorkerBalanceCheckpoint extends Model
{
    use BelongsToTenant;
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'worker_id',
        'counter',
        'reason',
        'effective_date',
        'balance_minutes',
        'calculated_minutes',
        'description',
        'batch_id',
        'created_by_user_id',
    ];

    protected $casts = [
        'counter' => BalanceCounter::class,
        'reason' => BalanceCheckpointReason::class,
        'effective_date' => 'date',
        'balance_minutes' => 'integer',
        'calculated_minutes' => 'integer',
    ];

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
