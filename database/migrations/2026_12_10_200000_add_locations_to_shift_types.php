<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Shifttypes per locatie: een type geldt voor alle locaties (bestaande
     * types blijven zo) of voor de locaties in de koppeltabel. Dezelfde code
     * mag op een andere locatie andere uren hebben, dus de code is niet meer
     * uniek per tenant. SaveShiftTypeAction bewaakt overlap per locatie.
     */
    public function up(): void
    {
        Schema::table('shift_types', function (Blueprint $table): void {
            $table->boolean('all_locations')->default(true)->after('is_replacement_pool')
                ->comment('Geldt op elke locatie, ook nieuwe. Uit = alleen de locaties in location_shift_type.');
            $table->index(['tenant_id', 'code'], 'shift_types_tenant_code_index');
        });

        Schema::table('shift_types', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'code']);
        });

        Schema::create('location_shift_type', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shift_type_id')->constrained('shift_types')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['shift_type_id', 'location_id']);
            $table->index('location_id');
            $table->comment('Op welke locaties een shifttype geldt (alleen als all_locations uit staat).');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('location_shift_type');

        Schema::table('shift_types', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'code']);
        });

        Schema::table('shift_types', function (Blueprint $table): void {
            $table->dropIndex('shift_types_tenant_code_index');
            $table->dropColumn('all_locations');
        });
    }
};
