<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Looncodes: elke tenant beheert zelf de codes van zijn loonadministratie
     * (bv. 001 · verlof · Opleidingsverlof). Eén generiek mechanisme, geen
     * secretariaat in het datamodel. Een shifttype kan een standaardcode van
     * dezelfde soort hebben. Leeg tenants.payroll_codes_required_from = de
     * plicht staat uit.
     */
    public function up(): void
    {
        Schema::create('payroll_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('code', 16);
            $table->string('label', 80);
            $table->string('kind', 16)->comment('ShiftTypeKind: work, leave, recup, sick, other');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('description', 500)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'code'], 'payroll_codes_tenant_code_unique');
            $table->index(['tenant_id', 'kind', 'is_active'], 'payroll_codes_tenant_kind_active_index');
            $table->comment('Looncodes van de klant per soort (werk/afwezigheid). Label voor de loonadministratie, geen berekening.');
        });

        Schema::table('shift_types', function (Blueprint $table): void {
            $table->foreignId('default_payroll_code_id')->nullable()->after('all_locations')
                ->constrained('payroll_codes')->nullOnDelete();
        });

        // Een gebruikte code is niet wisbaar (restrict); deactiveren kan.
        Schema::table('planned_shifts', function (Blueprint $table): void {
            $table->foreignId('payroll_code_id')->nullable()->after('shift_type_id')
                ->constrained('payroll_codes')->restrictOnDelete();
        });

        Schema::table('absence_requests', function (Blueprint $table): void {
            $table->foreignId('payroll_code_id')->nullable()->after('shift_type_id')
                ->constrained('payroll_codes')->restrictOnDelete();
        });

        Schema::table('tenants', function (Blueprint $table): void {
            $table->date('payroll_codes_required_from')->nullable()->after('time_employee_roster_corrections')
                ->comment('Vanaf deze dag is een looncode verplicht op elke afwezigheidsdag. Leeg = niet verplicht.');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn('payroll_codes_required_from');
        });

        Schema::table('absence_requests', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('payroll_code_id');
        });

        Schema::table('planned_shifts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('payroll_code_id');
        });

        Schema::table('shift_types', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('default_payroll_code_id');
        });

        Schema::dropIfExists('payroll_codes');
    }
};
