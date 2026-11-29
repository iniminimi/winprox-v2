<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Productie draait geen volle migrate, alleen de paden in pull-deploy.sh.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('hardware_devices') || Schema::hasColumn('hardware_devices', 'ble_until')) {
            return;
        }

        Schema::table('hardware_devices', function (Blueprint $table) {
            $table->timestamp('ble_until')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('hardware_devices') || ! Schema::hasColumn('hardware_devices', 'ble_until')) {
            return;
        }

        Schema::table('hardware_devices', function (Blueprint $table) {
            $table->dropColumn('ble_until');
        });
    }
};
