<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Productie draait geen volle migrate, alleen de paden in pull-deploy.sh.
 * Een scherm onder een Unit kan nu ook de camera in zijn doos inschrijven.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('camera_enrollment_tickets') || Schema::hasColumn('camera_enrollment_tickets', 'unit_id')) {
            return;
        }

        Schema::table('camera_enrollment_tickets', function (Blueprint $table) {
            $table->unsignedBigInteger('clock_point_id')->nullable()->change();
            $table->foreignId('unit_id')->nullable()->after('clock_point_id')->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('camera_enrollment_tickets') || ! Schema::hasColumn('camera_enrollment_tickets', 'unit_id')) {
            return;
        }

        Schema::table('camera_enrollment_tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('unit_id');
        });
    }
};
