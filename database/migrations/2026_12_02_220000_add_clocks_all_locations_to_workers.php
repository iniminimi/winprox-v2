<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Eigen vlag "overal inklokken" per uitvoerder. Tot nu betekende een lege
 * location_worker-pivot op de prikklok "overal"; die uitvoerders krijgen de
 * vlag, zodat er op de prikklok niets verandert. Daarna betekent een lege
 * pivot zonder vlag "op geen enkele vestiging".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workers', function (Blueprint $table) {
            $table->boolean('clocks_all_locations')->default(false)->after('is_active')
                ->comment('Mag op elke vestiging inklokken, ook op nieuwe vestigingen.');
        });

        DB::table('workers')
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('location_worker')
                    ->whereColumn('location_worker.worker_id', 'workers.id');
            })
            ->update(['clocks_all_locations' => true]);
    }

    public function down(): void
    {
        Schema::table('workers', function (Blueprint $table) {
            $table->dropColumn('clocks_all_locations');
        });
    }
};
