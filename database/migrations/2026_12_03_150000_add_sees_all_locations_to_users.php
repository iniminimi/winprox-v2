<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Medewerker: ofwel alle locaties (vlag), ofwel minstens één gekoppelde locatie.
 * Nooit geen locatie. Tot nu betekende een lege location_user-pivot "alle
 * locaties"; die medewerkers houden de vlag (standaard aan). Wie locaties
 * gekoppeld heeft, krijgt de vlag uit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('sees_all_locations')->default(true)->after('role')
                ->comment('Medewerker ziet alle locaties, ook nieuwe. Uit = alleen de gekoppelde locaties.');
        });

        DB::table('users')
            ->whereExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('location_user')
                    ->whereColumn('location_user.user_id', 'users.id');
            })
            ->update(['sees_all_locations' => false]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('sees_all_locations');
        });
    }
};
