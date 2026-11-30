<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Productie draait geen volle migrate, alleen de paden in pull-deploy.sh.
 * Een beheerder vraagt de foto's van de camera in de doos op voor een
 * bepaalde dag en tijd, zodat niet een hele maand binnenkomt.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cameras') && ! Schema::hasColumn('cameras', 'photos_from')) {
            Schema::table('cameras', function (Blueprint $table) {
                $table->timestamp('photos_from')->nullable();
                $table->timestamp('photos_until')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cameras') && Schema::hasColumn('cameras', 'photos_from')) {
            Schema::table('cameras', function (Blueprint $table) {
                $table->dropColumn(['photos_from', 'photos_until']);
            });
        }
    }
};
