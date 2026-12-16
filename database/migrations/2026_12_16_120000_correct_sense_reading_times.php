<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Sense-metingen kwamen binnen als UTC en werden als Belgische tijd gelezen,
 * daardoor stond het uur één te vroeg. De tabel bestaat sinds 24 november 2026,
 * dus alles valt in de winter (CET, +1). Alleen een rij die duidelijk ongeveer
 * een uur achter haar invoertijd ligt schuift op. Een meting die de nieuwe code
 * net al goed wegschreef, blijft staan.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('sense_readings')
            ->select(['id', 'sense_point_id', 'recorded_at', 'created_at'])
            ->orderBy('id')
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    if ($row->recorded_at === null || $row->created_at === null) {
                        continue;
                    }

                    $recorded = CarbonImmutable::parse((string) $row->recorded_at);
                    $created = CarbonImmutable::parse((string) $row->created_at);
                    if ($recorded->gt($created->subMinutes(30))) {
                        continue;
                    }

                    $target = $recorded->addHour()->format('Y-m-d H:i:s');
                    $clash = DB::table('sense_readings')
                        ->where('sense_point_id', $row->sense_point_id)
                        ->where('id', '!=', $row->id)
                        ->where('recorded_at', $target)
                        ->exists();

                    if ($clash) {
                        DB::table('sense_readings')->where('id', $row->id)->delete();

                        continue;
                    }

                    DB::table('sense_readings')->where('id', $row->id)->update([
                        'recorded_at' => $target,
                    ]);
                }
            });

        foreach (DB::table('sense_points')->pluck('id') as $pointId) {
            $latest = DB::table('sense_readings')
                ->where('sense_point_id', $pointId)
                ->orderByDesc('recorded_at')
                ->value('recorded_at');

            if ($latest === null) {
                continue;
            }

            DB::table('sense_points')->where('id', $pointId)->update([
                'last_recorded_at' => $latest,
            ]);
        }
    }

    public function down(): void
    {
        // Niet terugdraaien: een gecorrigeerde rij lijkt op een nieuwe, juiste meting.
    }
};
