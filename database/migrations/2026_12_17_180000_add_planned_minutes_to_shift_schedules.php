<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Te presteren netto minuten van een glijdienst. Start en einde volgen het
 * glijvenster en zijn dus geen duur. Leeg = de dagnorm van de uitvoerder.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['shift_types', 'planned_shifts'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->unsignedSmallInteger('planned_minutes')->nullable()->after('glide_out_end');
            });
        }
    }

    public function down(): void
    {
        foreach (['planned_shifts', 'shift_types'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn('planned_minutes');
            });
        }
    }
};
