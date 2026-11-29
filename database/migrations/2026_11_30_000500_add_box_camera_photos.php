<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Productie draait geen volle migrate, alleen de paden in pull-deploy.sh.
 * Een beheerder vraagt de foto's van de camera in de doos op. Ze komen
 * versleuteld binnen en blijven versleuteld op de server staan.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cameras') && ! Schema::hasColumn('cameras', 'photos_requested_at')) {
            Schema::table('cameras', function (Blueprint $table) {
                $table->timestamp('photos_requested_at')->nullable();
            });
        }

        if (Schema::hasTable('camera_photos') && ! Schema::hasColumn('camera_photos', 'encrypted')) {
            Schema::table('camera_photos', function (Blueprint $table) {
                $table->boolean('encrypted')->default(false);
                $table->string('name', 32)->nullable();
                $table->unique(['camera_id', 'name']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('camera_photos') && Schema::hasColumn('camera_photos', 'encrypted')) {
            Schema::table('camera_photos', function (Blueprint $table) {
                $table->dropUnique(['camera_id', 'name']);
                $table->dropColumn(['encrypted', 'name']);
            });
        }

        if (Schema::hasTable('cameras') && Schema::hasColumn('cameras', 'photos_requested_at')) {
            Schema::table('cameras', function (Blueprint $table) {
                $table->dropColumn('photos_requested_at');
            });
        }
    }
};
