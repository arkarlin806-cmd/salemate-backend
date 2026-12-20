<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_agents', function (Blueprint $table) {
            $table->id();

            // Agent Information
            $table->string('name', 150);
            $table->string('slug', 180)->unique();
            $table->text('description')->nullable();

            // AI Provider
            $table->string('provider', 50)->default('openai');
            $table->string('model', 100)->default('gpt-4.1-mini');

            // AI Instructions
            $table->longText('system_prompt')->nullable();
            $table->text('welcome_message')->nullable();
            $table->text('fallback_message')->nullable();

            // AI Configuration
            $table->decimal('temperature', 3, 2)->default(0.70);
            $table->unsignedInteger('max_tokens')->default(2000);

            // Automation Settings
            $table->boolean('is_active')->default(true);
            $table->boolean('auto_reply_enabled')->default(false);
            $table->boolean('order_creation_enabled')->default(false);
            $table->boolean('require_customer_confirmation')->default(true);
            $table->boolean('supports_myanmar')->default(true);

            // Agent Owner
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();
            $table->softDeletes();

            $table->index([
                'is_active',
                'auto_reply_enabled',
            ]);

            $table->index('provider');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_agents');
    }
};
