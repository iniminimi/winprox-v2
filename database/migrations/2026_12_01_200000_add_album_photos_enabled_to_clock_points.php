<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('clock_points', 'album_photos_enabled')) {
            Schema::table('clock_points', function (Blueprint $table) {
                // Na scan albumfoto's nemen voor het lokaal (unit_id) waar de klok hangt.
                $table->boolean('album_photos_enabled')->default(true)->after('unit_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('clock_points', 'album_photos_enabled')) {
            Schema::table('clock_points', function (Blueprint $table) {
                $table->dropColumn('album_photos_enabled');
            });
        }
    }
};
