<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hardware_devices')) {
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

        Schema::dropIfExists('platform_camera_wifi');
    }

    public function down(): void
    {
        if (Schema::hasTable('hardware_devices')) {
            $drop = array_values(array_filter(
                ['wifi_ssid', 'wifi_password'],
                fn (string $column): bool => Schema::hasColumn('hardware_devices', $column),
            ));

            if ($drop !== []) {
                Schema::table('hardware_devices', function (Blueprint $table) use ($drop) {
                    $table->dropColumn($drop);
                });
            }
        }

        if (! Schema::hasTable('platform_camera_wifi')) {
            Schema::create('platform_camera_wifi', function (Blueprint $table) {
                $table->id();
                $table->string('ssid', 32);
                $table->text('password');
                $table->timestamps();
            });
        }
    }
};
