<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_conversations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('ai_agent_id')
                ->constrained('ai_agents')
                ->cascadeOnDelete();

            $table->foreignId('channel_connection_id')
                ->constrained('channel_connections')
                ->cascadeOnDelete();

            $table->foreignId('customer_id')
                ->nullable()
                ->constrained('customers')
                ->nullOnDelete();

            // Telegram identification
            $table->string('external_chat_id', 100);
            $table->string('external_user_id', 100)->nullable();

            $table->string('customer_name', 150)->nullable();
            $table->string('customer_username', 100)->nullable();

            // Conversation status
            $table->string('status', 30)->default('open');

            $table->timestamp('last_message_at')->nullable();

            // Optional linked order
            $table->foreignId('order_id')
                ->nullable()
                ->constrained('orders')
                ->nullOnDelete();

            $table->json('metadata')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->unique(
                ['channel_connection_id', 'external_chat_id'],
                'channel_chat_unique'
            );

            $table->index(['ai_agent_id', 'status']);
            $table->index('last_message_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_conversations');
    }
};
