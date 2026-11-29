<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Productie draait geen volle migrate, alleen de paden in pull-deploy.sh.
 * De camera in de doos schrijft zich nu in met een ticket van het scherm.
 * De oude aankomsten op MAC-adres (met terug te halen sleutel) verdwijnen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('camera_box_arrivals');
    }

    public function down(): void
    {
        if (! Schema::hasTable('camera_box_arrivals')) {
            Schema::create('camera_box_arrivals', function (Blueprint $table) {
                $table->id();
                $table->char('screen_mac', 12)->unique();
                $table->char('camera_mac', 12);
                $table->text('camera_key')->nullable();
                $table->timestamps();
            });
        }
    }
};
