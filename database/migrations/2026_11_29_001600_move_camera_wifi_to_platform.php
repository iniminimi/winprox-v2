<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cameras')) {
            $drop = array_values(array_filter(
                ['wifi_ssid', 'wifi_password'],
                fn (string $column): bool => Schema::hasColumn('cameras', $column),
            ));

            if ($drop !== []) {
                Schema::table('cameras', function (Blueprint $table) use ($drop) {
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

    public function down(): void
    {
        Schema::dropIfExists('platform_camera_wifi');

        if (! Schema::hasTable('cameras')) {
            return;
        }

        if (! Schema::hasColumn('cameras', 'wifi_ssid')) {
            Schema::table('cameras', function (Blueprint $table) {
                $table->string('wifi_ssid', 32)->nullable();
            });
        }

        if (! Schema::hasColumn('cameras', 'wifi_password')) {
            Schema::table('cameras', function (Blueprint $table) {
                $table->text('wifi_password')->nullable();
            });
        }
    }
};
