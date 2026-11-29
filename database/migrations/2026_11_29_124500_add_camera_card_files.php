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
        if (! Schema::hasTable('hardware_devices')) {
            return;
        }

        if (! Schema::hasColumn('hardware_devices', 'card_pull')) {
            Schema::table('hardware_devices', function (Blueprint $table) {
                $table->string('card_pull', 16)->nullable();
            });
        }

        if (! Schema::hasTable('camera_card_files')) {
            Schema::create('camera_card_files', function (Blueprint $table) {
                $table->id();
                $table->foreignId('hardware_device_id')->constrained('hardware_devices')->cascadeOnDelete();
                $table->string('name', 16);
                $table->unsignedInteger('byte_size');
                $table->string('path')->nullable();
                $table->timestamps();
                $table->unique(['hardware_device_id', 'name']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('camera_card_files');

        if (Schema::hasTable('hardware_devices') && Schema::hasColumn('hardware_devices', 'card_pull')) {
            Schema::table('hardware_devices', function (Blueprint $table) {
                $table->dropColumn('card_pull');
            });
        }
    }
};
