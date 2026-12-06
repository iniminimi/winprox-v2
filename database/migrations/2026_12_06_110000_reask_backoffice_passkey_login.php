<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * De organisatievraag gaat voortaan over Windows Hello / Touch ID op het toestel zelf,
 * niet meer over de telefoon. Wie eerder nee zei, krijgt de nieuwe vraag opnieuw.
 * Een ja blijft staan.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tenants', 'backoffice_phone_login_decided_at')) {
            return;
        }

        DB::table('tenants')
            ->where('backoffice_phone_login_enabled', false)
            ->whereNotNull('backoffice_phone_login_decided_at')
            ->update(['backoffice_phone_login_decided_at' => null]);
    }

    public function down(): void
    {
        // Geen weg terug: het oude nee is niet bewaard.
    }
};
