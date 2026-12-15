<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_time_archives', function (Blueprint $table) {
            $table->timestamp('ready_mailed_at')->nullable()->after('available_until');
            $table->timestamp('warning_mailed_at')->nullable()->after('ready_mailed_at');
        });
    }

    public function down(): void
    {
        Schema::table('tenant_time_archives', function (Blueprint $table) {
            $table->dropColumn(['ready_mailed_at', 'warning_mailed_at']);
        });
    }
};
