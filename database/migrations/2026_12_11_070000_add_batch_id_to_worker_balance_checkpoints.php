<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reeksnummer: ijkpunten die in één keer per locatie gezet zijn, kunnen samen
 * teruggedraaid worden.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('worker_balance_checkpoints', function (Blueprint $table): void {
            $table->string('batch_id', 36)->nullable()->after('description')
                ->comment('Reeks van ijkpunten die samen gezet zijn (per locatie).');
            $table->index(['tenant_id', 'batch_id'], 'worker_balance_checkpoints_batch_index');
        });
    }

    public function down(): void
    {
        Schema::table('worker_balance_checkpoints', function (Blueprint $table): void {
            $table->dropIndex('worker_balance_checkpoints_batch_index');
            $table->dropColumn('batch_id');
        });
    }
};
