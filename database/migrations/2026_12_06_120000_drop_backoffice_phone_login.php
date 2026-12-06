<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aanmelden met de telefoon (QR op het loginscherm) is weg: aanmelden gebeurt met een
 * passkey op het toestel zelf. Tickettabel en de gsm-kolommen op users verdwijnen.
 * De organisatiekolommen backoffice_phone_login_* blijven: ze dragen nu de passkey-keuze.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('backoffice_login_challenges');

        foreach (['phone_revoked_label', 'phone_reregistration_open'] as $column) {
            if (Schema::hasColumn('users', $column)) {
                Schema::table('users', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }

    public function down(): void
    {
        // Geen weg terug: de telefoonflow bestaat niet meer.
    }
};
