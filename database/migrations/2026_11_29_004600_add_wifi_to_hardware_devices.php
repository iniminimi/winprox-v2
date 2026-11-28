<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hardware_devices', function (Blueprint $table) {
            $table->string('wifi_ssid', 32)->nullable();
            $table->text('wifi_password')->nullable();
        });

        Schema::dropIfExists('platform_camera_wifi');
    }

    public function down(): void
    {
        Schema::table('hardware_devices', function (Blueprint $table) {
            $table->dropColumn(['wifi_ssid', 'wifi_password']);
        });

        Schema::create('platform_camera_wifi', function (Blueprint $table) {
            $table->id();
            $table->string('ssid', 32);
            $table->text('password');
            $table->timestamps();
        });
    }
};
