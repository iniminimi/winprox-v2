<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('help_chat_unanswered_questions', function (Blueprint $table) {
            $table->text('answer')->nullable()->comment('Antwoord van de helpdesk, zichtbaar voor de vraagsteller in de assistent.');
            $table->timestamp('answered_at')->nullable()->index();
            $table->timestamp('answer_seen_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('help_chat_unanswered_questions', function (Blueprint $table) {
            $table->dropIndex(['answered_at']);
            $table->dropColumn(['answer', 'answered_at', 'answer_seen_at']);
        });
    }
};
