<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Productie draait geen volle migrate, alleen de paden in pull-deploy.sh.
 * Een camera in de doos krijgt een eigen sleutel. Het gekoppelde scherm vraagt
 * een eenmalig ticket aan; daarmee schrijft de camera zich in.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cameras') && ! Schema::hasColumn('cameras', 'key_fingerprint')) {
            Schema::table('cameras', function (Blueprint $table) {
                $table->text('public_key')->nullable();
                $table->char('key_fingerprint', 64)->nullable()->unique();
            });
        }

        if (! Schema::hasTable('camera_enrollment_tickets')) {
            Schema::create('camera_enrollment_tickets', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
                $table->foreignId('clock_point_id')->constrained()->cascadeOnDelete();
                $table->char('ticket_hash', 64)->unique();
                $table->char('camera_fingerprint', 64);
                $table->timestamp('expires_at');
                $table->timestamp('used_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('camera_enrollment_tickets');

        if (Schema::hasTable('cameras') && Schema::hasColumn('cameras', 'key_fingerprint')) {
            Schema::table('cameras', function (Blueprint $table) {
                $table->dropUnique(['key_fingerprint']);
                $table->dropColumn(['public_key', 'key_fingerprint']);
            });
        }
    }
};
