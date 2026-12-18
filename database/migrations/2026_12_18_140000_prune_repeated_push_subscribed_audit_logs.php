<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tot 18 dec 2026 schreef het portaal bij elk bezoek een worker.push_subscribed-regel.
 * Per toestel blijft alleen de oudste regel staan: het moment waarop die gsm
 * pushmeldingen aanzette. Andere auditregels worden niet geraakt.
 */
return new class extends Migration
{
    public function up(): void
    {
        $keep = DB::table('audit_logs')
            ->where('action', 'worker.push_subscribed')
            ->whereNotNull('model_id')
            ->groupBy('tenant_id', 'model_type', 'model_id')
            ->selectRaw('MIN(id) as id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        DB::table('audit_logs')
            ->where('action', 'worker.push_subscribed')
            ->whereNotNull('model_id')
            ->whereNotIn('id', $keep === [] ? [0] : $keep)
            ->orderBy('id')
            ->chunkById(500, function ($rows): void {
                DB::table('audit_logs')->whereIn('id', $rows->pluck('id')->all())->delete();
            });
    }

    public function down(): void
    {
        // Verwijderde herhalingen komen niet terug.
    }
};
