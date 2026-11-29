<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Productie draait geen volle migrate, alleen de paden in pull-deploy.sh.
 * 004600 kan al als gedraaid staan of eerder zijn overgeslagen terwijl de
 * kolommen ontbreken. Deze migratie zet ze als ze er nog niet zijn.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('hardware_devices')) {
            return;
        }

        if (! Schema::hasColumn('hardware_devices', 'wifi_ssid')) {
            Schema::table('hardware_devices', function (Blueprint $table) {
                $table->string('wifi_ssid', 32)->nullable();
            });
        }

        if (! Schema::hasColumn('hardware_devices', 'wifi_password')) {
            Schema::table('hardware_devices', function (Blueprint $table) {
                $table->text('wifi_password')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('hardware_devices')) {
            return;
        }

        $drop = array_values(array_filter(
            ['wifi_ssid', 'wifi_password'],
            fn (string $column): bool => Schema::hasColumn('hardware_devices', $column),
        ));

        if ($drop === []) {
            return;
        }

        Schema::table('hardware_devices', function (Blueprint $table) use ($drop) {
            $table->dropColumn($drop);
        });
    }
};
