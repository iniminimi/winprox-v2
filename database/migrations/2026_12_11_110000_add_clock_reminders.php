<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->boolean('time_clock_reminders')->default(true)->after('time_replacement_include_unplanned');
            $table->unsignedSmallInteger('time_clock_reminder_minutes')->default(5)->after('time_clock_reminders');
        });

        Schema::table('workers', function (Blueprint $table): void {
            $table->boolean('clock_reminders')->default(true)->after('clock_device_id');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn(['time_clock_reminders', 'time_clock_reminder_minutes']);
        });

        Schema::table('workers', function (Blueprint $table): void {
            $table->dropColumn('clock_reminders');
        });
    }
};
