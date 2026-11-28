<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('cameras', 'wifi_ssid')) {
            return;
        }

        Schema::table('cameras', function (Blueprint $table) {
            $table->string('wifi_ssid', 32)->nullable()->after('token_prefix');
            $table->text('wifi_password')->nullable()->after('wifi_ssid');
        });
    }

    public function down(): void
    {
        Schema::table('cameras', function (Blueprint $table) {
            $table->dropColumn(['wifi_ssid', 'wifi_password']);
        });
    }
};
