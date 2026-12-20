<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('channel_connections', function (Blueprint $table) {
            $table->id();

            $table->foreignId('ai_agent_id')
                ->constrained('ai_agents')
                ->cascadeOnDelete();

            $table->string('channel', 30)->default('telegram');

            $table->string('name', 150);

            // Telegram Bot information
            $table->string('external_account_id', 100)->nullable();
            $table->string('bot_username', 100)->nullable();

            // Store encrypted credentials through Laravel model casts
            $table->text('access_token')->nullable();
            $table->text('webhook_secret')->nullable();

            $table->boolean('is_active')->default(false);
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('last_webhook_at')->nullable();

            $table->foreignId('connected_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->json('settings')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['channel', 'is_active']);
            $table->unique(
                ['channel', 'external_account_id'],
                'channel_external_account_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('channel_connections');
    }
};
