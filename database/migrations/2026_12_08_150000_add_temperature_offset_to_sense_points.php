<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Temperatuurcorrectie per Sense-punt (prikklok D1S). De sensor in de doos meet
 * te warm; de prikklok trekt dit af en rekent de vochtigheid mee om, vóór het
 * scherm, de meting naar WinProx en de alarmpiep. Standaard -2,0 °C
 * (nagemeten met een thermometer naast de doos, 8 december 2026).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sense_points', function (Blueprint $table): void {
            $table->decimal('temperature_offset', 3, 1)->default(-2.0)->after('voc_high');
        });
    }

    public function down(): void
    {
        Schema::table('sense_points', function (Blueprint $table): void {
            $table->dropColumn('temperature_offset');
        });
    }
};
