<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Datafix vóór de looncodes-migratie. Oude rijen kunnen een nuldatum
     * ('0000-00-00 00:00:00') hebben. MySQL kopieert de tabel bij het
     * toevoegen van een foreign key en weigert die waarde dan in strict
     * mode. Nullable kolommen worden NULL; verplichte kolommen krijgen
     * 1970-01-02 (een geldige datum die duidelijk "onbekend" is).
     */
    private const TABLES = ['shift_types', 'planned_shifts', 'absence_requests', 'tenants'];

    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $connection = DB::connection();
        $previousMode = (string) $connection->selectOne('SELECT @@SESSION.sql_mode AS mode')->mode;
        $connection->statement("SET SESSION sql_mode = ''");

        try {
            foreach (self::TABLES as $table) {
                if (! Schema::hasTable($table)) {
                    continue;
                }
                foreach (Schema::getColumns($table) as $column) {
                    $type = strtolower((string) $column['type_name']);
                    if (! in_array($type, ['datetime', 'timestamp', 'date'], true)) {
                        continue;
                    }
                    $name = $column['name'];
                    $replacement = $column['nullable'] ? null : ($type === 'date' ? '1970-01-02' : '1970-01-02 00:00:00');
                    DB::table($table)
                        ->whereRaw('CAST(`'.$name.'` AS CHAR) LIKE ?', ['0000-00-00%'])
                        ->update([$name => $replacement]);
                }
            }
        } finally {
            $connection->statement('SET SESSION sql_mode = '.$connection->getPdo()->quote($previousMode));
        }
    }

    public function down(): void
    {
        // Datafix: niets terug te zetten.
    }
};
