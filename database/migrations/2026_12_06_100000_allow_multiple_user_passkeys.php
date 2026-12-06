<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Een beheerder of medewerker mag een passkey per toestel hebben (Windows Hello, Touch ID, ...).
 * Eerst een gewone index op user_id (de foreign key heeft er een nodig), dan pas de unieke weg.
 */
return new class extends Migration
{
    public function up(): void
    {
        $indexes = collect(Schema::getIndexes('user_passkey_credentials'))->pluck('name');

        if (! $indexes->contains('user_passkey_credentials_user_id_index')) {
            Schema::table('user_passkey_credentials', function (Blueprint $table) {
                $table->index('user_id');
            });
        }

        if ($indexes->contains('user_passkey_credentials_user_id_unique')) {
            Schema::table('user_passkey_credentials', function (Blueprint $table) {
                $table->dropUnique(['user_id']);
            });
        }
    }

    public function down(): void
    {
        // Geen weg terug: met meerdere sleutels per gebruiker kan de unieke index niet terug.
    }
};
