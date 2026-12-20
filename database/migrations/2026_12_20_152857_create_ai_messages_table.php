<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_messages', function (Blueprint $table) {
            $table->id();

            $table->foreignId('conversation_id')
                ->constrained('ai_conversations')
                ->cascadeOnDelete();

            // inbound / outbound
            $table->string('direction', 20);

            // customer / ai / human / system
            $table->string('sender_type', 30);

            // text / photo / document / voice
            $table->string('message_type', 30)->default('text');

            $table->longText('content')->nullable();

            // Telegram message ID
            $table->string('external_message_id', 100)->nullable();

            // received / queued / processing / sent / failed
            $table->string('status', 30)->default('received');

            $table->text('error_message')->nullable();

            $table->json('metadata')->nullable();

            $table->timestamp('processed_at')->nullable();

            $table->timestamps();

            $table->index(['conversation_id', 'created_at']);
            $table->index(['status', 'created_at']);
            $table->index('external_message_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_messages');
    }
};
