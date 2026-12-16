<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Elke Clock Point met een locatie hangt voortaan aan een unit. Bestaande zonder
 * unit krijgen de locatie-unit, anders de eerste actieve unit van die locatie.
 * Heeft de locatie geen actieve unit, dan blijft het leeg tot iemand de Clock
 * Point bewaart.
 */
return new class extends Migration
{
    public function up(): void
    {
        $points = DB::table('clock_points')
            ->whereNull('unit_id')
            ->whereNotNull('location_id')
            ->get(['id', 'tenant_id', 'location_id']);

        foreach ($points as $point) {
            $unitId = DB::table('units')
                ->where('tenant_id', $point->tenant_id)
                ->where('location_id', $point->location_id)
                ->where('is_active', true)
                ->orderByDesc('is_site_unit')
                ->orderBy('name')
                ->value('id');

            if ($unitId !== null) {
                DB::table('clock_points')->where('id', $point->id)->update(['unit_id' => $unitId]);
            }
        }
    }

    public function down(): void
    {
        // Niet terug te draaien: welke Clock Points eerst geen unit hadden, is niet bewaard.
    }
};
