<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('help_chat_unanswered_questions')) {
            return;
        }

        $user = collect(Schema::getColumns('help_chat_unanswered_questions'))->firstWhere('name', 'user_id');
        if ($user === null || ($user['nullable'] ?? false)) {
            return;
        }

        Schema::table('help_chat_unanswered_questions', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });

        Schema::table('help_chat_unanswered_questions', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
        });

        Schema::table('help_chat_unanswered_questions', function (Blueprint $table) {
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        // Een vraag van Clock Point hoort bij de organisatie, niet bij een beheeraccount.
    }
};
