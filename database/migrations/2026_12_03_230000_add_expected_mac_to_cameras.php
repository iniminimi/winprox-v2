<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * De technieker zet in Platform > Toestellen een camera klaar voor een scherm.
 * Alleen de camera met die MAC mag zich daar met een ticket van het scherm inschrijven.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cameras', function (Blueprint $table) {
            $table->char('expected_mac', 12)->nullable()->after('device_hint')->index()
                ->comment('MAC van de camera die zich hier mag inschrijven (12 hex); leeg = elke camera.');
        });
    }

    public function down(): void
    {
        Schema::table('cameras', function (Blueprint $table) {
            $table->dropIndex(['expected_mac']);
            $table->dropColumn('expected_mac');
        });
    }
};
