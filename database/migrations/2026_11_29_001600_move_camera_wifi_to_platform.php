<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('cameras', 'wifi_ssid')) {
            Schema::dropColumns('cameras', ['wifi_ssid', 'wifi_password']);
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

        Schema::table('cameras', function (Blueprint $table) {
            $table->string('wifi_ssid', 32)->nullable();
            $table->text('wifi_password')->nullable();
        });
    }
};
