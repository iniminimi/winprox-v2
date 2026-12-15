<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Berichten v1: 1-op-1 tussen uitvoerders en backofficemedewerkers.
 *
 * Afzender en ontvanger zijn elk een worker of een user (precies één van de
 * twee kolommen gevuld). Wordt een van beiden gewist, dan verdwijnt het hele
 * gesprek mee (cascade op beide kanten). De tekst staat versleuteld in de
 * database (encrypted cast); daarom TEXT in plaats van VARCHAR(500). De
 * limiet van 500 tekens geldt op de invoer (TextDescriptionLimits::MAX).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('direct_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_worker_id')->nullable()->constrained('workers')->cascadeOnDelete();
            $table->foreignId('sender_user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignId('recipient_worker_id')->nullable()->constrained('workers')->cascadeOnDelete();
            $table->foreignId('recipient_user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->text('description');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'recipient_worker_id', 'read_at'], 'direct_messages_recipient_worker_idx');
            $table->index(['tenant_id', 'recipient_user_id', 'read_at'], 'direct_messages_recipient_user_idx');
            $table->index(['tenant_id', 'sender_worker_id'], 'direct_messages_sender_worker_idx');
            $table->index(['tenant_id', 'sender_user_id'], 'direct_messages_sender_user_idx');
            $table->index('created_at');
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->boolean('messages_enabled')->default(false);
            $table->string('messages_contact_scope', 16)->default('location');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['messages_enabled', 'messages_contact_scope']);
        });

        Schema::dropIfExists('direct_messages');
    }
};
