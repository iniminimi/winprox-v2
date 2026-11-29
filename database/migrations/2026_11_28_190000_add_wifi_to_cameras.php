<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cameras')) {
            return;
        }

        if (! Schema::hasColumn('cameras', 'wifi_ssid')) {
            $afterTokenPrefix = Schema::hasColumn('cameras', 'token_prefix');

            Schema::table('cameras', function (Blueprint $table) use ($afterTokenPrefix) {
                $column = $table->string('wifi_ssid', 32)->nullable();

                if ($afterTokenPrefix) {
                    $column->after('token_prefix');
                }
            });
        }

        if (! Schema::hasColumn('cameras', 'wifi_password')) {
            $afterSsid = Schema::hasColumn('cameras', 'wifi_ssid');

            Schema::table('cameras', function (Blueprint $table) use ($afterSsid) {
                $column = $table->text('wifi_password')->nullable();

                if ($afterSsid) {
                    $column->after('wifi_ssid');
                }
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('cameras')) {
            return;
        }

        $drop = array_values(array_filter(
            ['wifi_ssid', 'wifi_password'],
            fn (string $column): bool => Schema::hasColumn('cameras', $column),
        ));

        if ($drop === []) {
            return;
        }

        Schema::table('cameras', function (Blueprint $table) use ($drop) {
            $table->dropColumn($drop);
        });
    }
};
