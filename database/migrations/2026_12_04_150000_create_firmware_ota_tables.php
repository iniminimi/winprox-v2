<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Firmware-updates op afstand (OTA) voor prikklokken D1 en D1S.
 * - firmware_releases: ondertekende builds (bestand op de private disk).
 * - firmware_rollouts: een uitrol van één release naar een groepje toestellen.
 * - platform_ota_settings: één rij, de noodrem "Alle updates stoppen".
 * - hardware_devices: variant, plaats, vorige versie en het laatste OTA-resultaat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('firmware_releases', function (Blueprint $table) {
            $table->id();
            $table->string('variant', 8);
            $table->string('version', 32);
            $table->unsignedInteger('size');
            $table->char('sha256', 64);
            $table->text('signature');
            $table->string('path');
            $table->text('test_evidence');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['variant', 'version']);
        });

        Schema::create('firmware_rollouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firmware_release_id')->constrained('firmware_releases')->restrictOnDelete();
            $table->string('status', 16)->default('active');
            $table->string('stopped_reason', 120)->nullable();
            $table->timestamp('stopped_at')->nullable();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('stopped_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('status');
        });

        Schema::create('platform_ota_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('updates_stopped')->default(false);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('hardware_devices', function (Blueprint $table) {
            $table->string('ota_variant', 8)->nullable()->after('heap_max_alloc');
            $table->string('ota_slot', 16)->nullable()->after('ota_variant');
            $table->string('ota_previous_version', 32)->nullable()->after('ota_slot');
            $table->foreignId('ota_rollout_id')->nullable()->after('ota_previous_version')
                ->constrained('firmware_rollouts')->nullOnDelete();
            $table->string('ota_state', 24)->nullable()->after('ota_rollout_id');
            $table->string('ota_last_result', 96)->nullable()->after('ota_state');
            $table->timestamp('ota_last_result_at')->nullable()->after('ota_last_result');
            $table->timestamp('ota_rollback_requested_at')->nullable()->after('ota_last_result_at');
            $table->string('ota_rollback_from', 32)->nullable()->after('ota_rollback_requested_at');
        });
    }

    public function down(): void
    {
        Schema::table('hardware_devices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ota_rollout_id');
            $table->dropColumn([
                'ota_variant', 'ota_slot', 'ota_previous_version', 'ota_state', 'ota_last_result',
                'ota_last_result_at', 'ota_rollback_requested_at', 'ota_rollback_from',
            ]);
        });
        Schema::dropIfExists('platform_ota_settings');
        Schema::dropIfExists('firmware_rollouts');
        Schema::dropIfExists('firmware_releases');
    }
};
