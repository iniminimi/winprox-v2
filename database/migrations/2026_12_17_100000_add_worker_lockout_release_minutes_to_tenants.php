<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Geblokkeerde uitvoerders (foute icoon- of pincode-aanmelding) komen na
 * zoveel minuten vanzelf weer vrij. 0 = nooit (alleen manueel ontgrendelen).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->unsignedSmallInteger('worker_lockout_release_minutes')->default(5);
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('worker_lockout_release_minutes');
        });
    }
};
