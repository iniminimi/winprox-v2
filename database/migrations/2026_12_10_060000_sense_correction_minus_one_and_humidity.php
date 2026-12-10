<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Nagemeten met drie andere sensoren (dominique, 8 december 2026): -1 °C is
 * de juiste temperatuurcorrectie; de vochtigheid leest daarna nog 4 % te laag.
 * Standaard wordt -1,0 °C en +4 % vocht. Schermen die nog op de oude standaard
 * -2,0 stonden, gaan mee naar -1,0; een zelf gekozen andere waarde blijft.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sense_points', function (Blueprint $table): void {
            $table->decimal('temperature_offset', 3, 1)->default(-1.0)->change();
            $table->decimal('humidity_offset', 3, 1)->default(4.0)->after('temperature_offset');
        });

        DB::table('sense_points')->where('temperature_offset', -2.0)->update(['temperature_offset' => -1.0]);
    }

    public function down(): void
    {
        Schema::table('sense_points', function (Blueprint $table): void {
            $table->dropColumn('humidity_offset');
            $table->decimal('temperature_offset', 3, 1)->default(-2.0)->change();
        });
    }
};
