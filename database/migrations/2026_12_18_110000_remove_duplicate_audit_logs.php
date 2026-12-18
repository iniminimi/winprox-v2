<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tot 18 dec 2026 liep elke listener twee keer (event discovery + Event::listen),
 * waardoor domein-events twee identieke audit_logs-rijen schreven. Deze migratie
 * houdt per groep exacte dubbels (zelfde tenant, gebruiker, actie, model, payload
 * en seconde) alleen de oudste rij (laagste id) over. Niets anders wordt geraakt.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('SET SESSION group_concat_max_len = 1048576');
        }

        $groups = DB::table('audit_logs')
            ->selectRaw('GROUP_CONCAT(id) as ids, COUNT(*) as n')
            ->groupBy('tenant_id', 'user_id', 'action', 'model_type', 'model_id', 'payload', 'created_at')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        $remove = [];
        foreach ($groups as $group) {
            $list = array_map('intval', explode(',', (string) $group->ids));
            // Afgekapte lijst: groep overslaan in plaats van een verkeerde id te raken.
            if (count($list) !== (int) $group->n) {
                continue;
            }
            sort($list);
            array_shift($list);
            array_push($remove, ...$list);
        }

        foreach (array_chunk($remove, 500) as $chunk) {
            DB::table('audit_logs')->whereIn('id', $chunk)->delete();
        }
    }

    public function down(): void
    {
        // Verwijderde dubbels komen niet terug.
    }
};
