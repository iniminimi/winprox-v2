<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Laatste geslaagde USB-flash. Een vers geflasht toestel is nog nooit online
 * geweest; zo toont de inventaris "Geflasht op …" in plaats van "Nog nooit gezien".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hardware_devices', function (Blueprint $table) {
            $table->timestamp('flashed_at')->nullable()->after('last_seen_at')
                ->comment('Laatste geslaagde USB-flash vanuit Platform > Toestellen.');
        });
    }

    public function down(): void
    {
        Schema::table('hardware_devices', function (Blueprint $table) {
            $table->dropColumn('flashed_at');
        });
    }
};
