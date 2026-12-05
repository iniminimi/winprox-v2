<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prikklok-updates op afstand met goedkeuring door de superuser.
 * - firmware_releases: status (bestaande versies blijven goedgekeurd), "wat is er veranderd",
 *   wie keurde goed of wees af en waarom.
 * - firmware_rollouts: wanneer (vannacht / tijdstip / onmiddellijk), fase 1 (testtoestellen)
 *   en fase 2 (klanten in groepjes). Bestaande uitrollen (mode leeg) werken zoals voorheen.
 * - hardware_devices: vinkje testtoestel, eigen tijdvenster, sinds wanneer een update klaarstaat.
 * - platform_ota_settings: groepsgrootte voor fase 2.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('firmware_releases', function (Blueprint $table) {
            $table->string('status', 16)->default('approved')->after('version');
            $table->string('description', 500)->nullable()->after('test_evidence');
            $table->foreignId('reviewed_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->string('rejected_reason', 500)->nullable()->after('reviewed_at');
            $table->index('status');
        });

        Schema::table('firmware_rollouts', function (Blueprint $table) {
            $table->string('mode', 16)->nullable()->after('status');
            $table->timestamp('starts_at')->nullable()->after('mode');
            $table->string('window_from', 5)->nullable()->after('starts_at');
            $table->string('window_until', 5)->nullable()->after('window_from');
            $table->unsignedTinyInteger('phase')->nullable()->after('window_until');
            $table->timestamp('test_phase_done_at')->nullable()->after('phase');
            $table->timestamp('next_batch_at')->nullable()->after('test_phase_done_at');
            $table->unsignedSmallInteger('batches_released')->default(0)->after('next_batch_at');
            $table->unsignedSmallInteger('batch_size')->nullable()->after('batches_released');
        });

        Schema::table('hardware_devices', function (Blueprint $table) {
            $table->boolean('is_test_device')->default(false)->after('ota_rollback_from');
            $table->string('ota_window_from', 5)->nullable()->after('is_test_device');
            $table->string('ota_window_until', 5)->nullable()->after('ota_window_from');
            $table->timestamp('ota_offered_at')->nullable()->after('ota_window_until');
        });

        Schema::table('platform_ota_settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('batch_size')->default(5)->after('updates_stopped');
        });
    }

    public function down(): void
    {
        Schema::table('platform_ota_settings', function (Blueprint $table) {
            $table->dropColumn('batch_size');
        });
        Schema::table('hardware_devices', function (Blueprint $table) {
            $table->dropColumn(['is_test_device', 'ota_window_from', 'ota_window_until', 'ota_offered_at']);
        });
        Schema::table('firmware_rollouts', function (Blueprint $table) {
            $table->dropColumn([
                'mode', 'starts_at', 'window_from', 'window_until', 'phase', 'test_phase_done_at',
                'next_batch_at', 'batches_released', 'batch_size',
            ]);
        });
        Schema::table('firmware_releases', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['status', 'description', 'reviewed_at', 'rejected_reason']);
        });
    }
};
