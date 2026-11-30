<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('clock_points', 'unit_id')) {
            Schema::table('clock_points', function (Blueprint $table) {
                // Waar de klok hangt. De prik zelf bewaart clock_point_id, niet dit lokaal.
                $table->foreignId('unit_id')
                    ->nullable()
                    ->after('location_id')
                    ->constrained()
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('clock_points', 'unit_id')) {
            Schema::table('clock_points', function (Blueprint $table) {
                $table->dropConstrainedForeignId('unit_id');
            });
        }
    }
};
