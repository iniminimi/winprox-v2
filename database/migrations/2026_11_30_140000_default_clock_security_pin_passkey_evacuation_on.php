<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('tenants')->update([
            'time_require_worker_pin' => true,
            'time_worker_passkeys' => true,
            'time_evacuation_list' => true,
        ]);

        Schema::table('tenants', function (Blueprint $table) {
            $table->boolean('time_require_worker_pin')->default(true)->change();
            $table->boolean('time_worker_passkeys')->default(true)->change();
            $table->boolean('time_evacuation_list')->default(true)->change();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->boolean('time_require_worker_pin')->default(false)->change();
            $table->boolean('time_worker_passkeys')->default(true)->change();
            $table->boolean('time_evacuation_list')->default(false)->change();
        });
    }
};
