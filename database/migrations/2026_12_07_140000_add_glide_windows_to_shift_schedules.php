<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['shift_types', 'planned_shifts'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->char('glide_in_start', 5)->nullable();
                $table->char('glide_in_end', 5)->nullable();
                $table->char('glide_break_start', 5)->nullable();
                $table->char('glide_break_end', 5)->nullable();
                $table->char('glide_out_start', 5)->nullable();
                $table->char('glide_out_end', 5)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['planned_shifts', 'shift_types'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn([
                    'glide_in_start',
                    'glide_in_end',
                    'glide_break_start',
                    'glide_break_end',
                    'glide_out_start',
                    'glide_out_end',
                ]);
            });
        }
    }
};
