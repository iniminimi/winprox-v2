<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Looncodes: elke tenant beheert zelf de codes van zijn loonadministratie
     * (bv. 001 · verlof · Opleidingsverlof). Eén generiek mechanisme, geen
     * secretariaat in het datamodel. Een shifttype kan een standaardcode van
     * dezelfde soort hebben. Leeg tenants.payroll_codes_required_from = de
     * plicht staat uit.
     *
     * Idempotent: MySQL-DDL is niet transactioneel. Een run die halverwege
     * stopte (bv. op een nuldatum, zie 2026_12_11_165900) slaagt bij een
     * nieuwe run zonder handwerk: elke stap kijkt eerst of hij al gebeurd is.
     */
    public function up(): void
    {
        $this->withRelaxedSqlMode(function (): void {
            $this->createPayrollCodesTable();

            $this->addCodeColumn('shift_types', 'default_payroll_code_id', 'all_locations', 'set null');
            // Een gebruikte code is niet wisbaar (restrict); deactiveren kan.
            $this->addCodeColumn('planned_shifts', 'payroll_code_id', 'shift_type_id', 'restrict');
            $this->addCodeColumn('absence_requests', 'payroll_code_id', 'shift_type_id', 'restrict');

            if (! Schema::hasColumn('tenants', 'payroll_codes_required_from')) {
                Schema::table('tenants', function (Blueprint $table): void {
                    $table->date('payroll_codes_required_from')->nullable()->after('time_employee_roster_corrections')
                        ->comment('Vanaf deze dag is een looncode verplicht op elke afwezigheidsdag. Leeg = niet verplicht.');
                });
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('tenants', 'payroll_codes_required_from')) {
            Schema::table('tenants', function (Blueprint $table): void {
                $table->dropColumn('payroll_codes_required_from');
            });
        }

        $this->dropCodeColumn('absence_requests', 'payroll_code_id');
        $this->dropCodeColumn('planned_shifts', 'payroll_code_id');
        $this->dropCodeColumn('shift_types', 'default_payroll_code_id');

        Schema::dropIfExists('payroll_codes');
    }

    private function createPayrollCodesTable(): void
    {
        if (! Schema::hasTable('payroll_codes')) {
            Schema::create('payroll_codes', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->string('code', 16);
                $table->string('label', 80);
                $table->string('kind', 16)->comment('ShiftTypeKind: work, leave, recup, sick, other');
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->string('description', 500)->nullable();
                $table->timestamps();
                $table->comment('Looncodes van de klant per soort (werk/afwezigheid). Label voor de loonadministratie, geen berekening.');
            });
        }

        if (! $this->hasForeignKey('payroll_codes', 'tenant_id')) {
            Schema::table('payroll_codes', function (Blueprint $table): void {
                $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            });
        }
        if (! Schema::hasIndex('payroll_codes', 'payroll_codes_tenant_code_unique')) {
            Schema::table('payroll_codes', function (Blueprint $table): void {
                $table->unique(['tenant_id', 'code'], 'payroll_codes_tenant_code_unique');
            });
        }
        if (! Schema::hasIndex('payroll_codes', 'payroll_codes_tenant_kind_active_index')) {
            Schema::table('payroll_codes', function (Blueprint $table): void {
                $table->index(['tenant_id', 'kind', 'is_active'], 'payroll_codes_tenant_kind_active_index');
            });
        }
    }

    private function addCodeColumn(string $tableName, string $column, string $after, string $onDelete): void
    {
        if (! Schema::hasColumn($tableName, $column)) {
            Schema::table($tableName, function (Blueprint $table) use ($column, $after): void {
                $table->unsignedBigInteger($column)->nullable()->after($after);
            });
        }

        if (! $this->hasForeignKey($tableName, $column)) {
            Schema::table($tableName, function (Blueprint $table) use ($column, $onDelete): void {
                $table->foreign($column)->references('id')->on('payroll_codes')->onDelete($onDelete);
            });
        }
    }

    private function dropCodeColumn(string $tableName, string $column): void
    {
        if ($this->hasForeignKey($tableName, $column)) {
            Schema::table($tableName, function (Blueprint $table) use ($column): void {
                $table->dropForeign([$column]);
            });
        }
        if (Schema::hasColumn($tableName, $column)) {
            Schema::table($tableName, function (Blueprint $table) use ($column): void {
                $table->dropColumn($column);
            });
        }
    }

    private function hasForeignKey(string $table, string $column): bool
    {
        foreach (Schema::getForeignKeys($table) as $foreignKey) {
            if ($foreignKey['columns'] === [$column]) {
                return true;
            }
        }

        return false;
    }

    /**
     * MySQL kopieert de tabel bij een nieuwe foreign key; een overgebleven
     * nuldatum mag die kopie niet laten falen. Daarna exact de oude modus.
     */
    private function withRelaxedSqlMode(callable $callback): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $callback();

            return;
        }

        $connection = DB::connection();
        $previousMode = (string) $connection->selectOne('SELECT @@SESSION.sql_mode AS mode')->mode;
        $relaxed = implode(',', array_filter(
            explode(',', $previousMode),
            fn (string $mode) => ! in_array($mode, ['NO_ZERO_DATE', 'NO_ZERO_IN_DATE', 'STRICT_TRANS_TABLES', 'STRICT_ALL_TABLES', 'TRADITIONAL'], true),
        ));
        $connection->statement('SET SESSION sql_mode = '.$connection->getPdo()->quote($relaxed));

        try {
            $callback();
        } finally {
            $connection->statement('SET SESSION sql_mode = '.$connection->getPdo()->quote($previousMode));
        }
    }
};
