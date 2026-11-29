<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Productie draait geen volle migrate, alleen de paden in pull-deploy.sh.
 * Een camera in de doos hoort bij het klokscherm. Een camera op een unit blijft zoals ze was.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cameras')) {
            return;
        }

        if (Schema::hasColumn('cameras', 'unit_id')) {
            Schema::table('cameras', function (Blueprint $table) {
                $table->dropForeign(['unit_id']);
                $table->dropUnique(['unit_id']);
            });

            Schema::table('cameras', function (Blueprint $table) {
                $table->unsignedBigInteger('unit_id')->nullable()->change();
                $table->foreign('unit_id')->references('id')->on('units')->cascadeOnDelete();
                $table->unique('unit_id');
            });
        }

        if (! Schema::hasColumn('cameras', 'clock_point_id')) {
            Schema::table('cameras', function (Blueprint $table) {
                $table->foreignId('clock_point_id')->nullable()->unique()->constrained()->nullOnDelete();
            });
        }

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

    public function down(): void
    {
        Schema::dropIfExists('camera_box_arrivals');

        if (Schema::hasTable('cameras') && Schema::hasColumn('cameras', 'clock_point_id')) {
            Schema::table('cameras', function (Blueprint $table) {
                $table->dropConstrainedForeignId('clock_point_id');
            });
        }
    }
};
