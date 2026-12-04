<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Wat een klokscherm bij elke ping meestuurt: firmwareversie (git-hash van de build)
 * en het interne geheugen. Platform > Toestellen waarschuwt als het grootste blok
 * krimpt of de ping uitblijft, vóór de klant het merkt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hardware_devices', function (Blueprint $table) {
            $table->timestamp('last_ping_at')->nullable()->after('flashed_at')
                ->comment('Laatste ping van het klokscherm (op MAC).');
            $table->string('firmware_version', 32)->nullable()->after('last_ping_at')
                ->comment('Korte git-hash van de firmware, uit X-WinProx-Firmware.');
            $table->unsignedInteger('heap_free')->nullable()->after('firmware_version')
                ->comment('Vrij intern geheugen (bytes) bij de laatste ping.');
            $table->unsignedInteger('heap_max_alloc')->nullable()->after('heap_free')
                ->comment('Grootste vrije interne blok (bytes) bij de laatste ping.');
        });
    }

    public function down(): void
    {
        Schema::table('hardware_devices', function (Blueprint $table) {
            $table->dropColumn(['last_ping_at', 'firmware_version', 'heap_free', 'heap_max_alloc']);
        });
    }
};
