<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ijkpunten op het overurensaldo: start uurregistratie met beginsaldo,
 * uitbetaling of correctie. Het saldo telt vanaf het laatste ijkpunt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('worker_balance_checkpoints', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('worker_id')->constrained('workers')->cascadeOnDelete();
            $table->string('counter', 32)->comment('Teller: overtime (later verlofstelsels).');
            $table->string('reason', 16)->comment('start, payout of correction.');
            $table->date('effective_date')->comment('Saldo geldt bij het begin van deze dag; vanaf hier telt WinProx verder.');
            $table->integer('balance_minutes')->comment('Saldo in minuten op die dag, mag negatief.');
            $table->integer('calculated_minutes')->nullable()->comment('Berekend saldo net vóór dit ijkpunt (historiek).');
            $table->string('description', 500)->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['worker_id', 'counter', 'effective_date'], 'worker_balance_checkpoints_day_unique');
            $table->index(['tenant_id', 'counter', 'effective_date'], 'worker_balance_checkpoints_tenant_index');
            $table->comment('Ijkpunten van een saldo per uitvoerder: start uurregistratie, uitbetaling, correctie.');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('worker_balance_checkpoints');
    }
};
