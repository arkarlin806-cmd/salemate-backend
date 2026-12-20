<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_updates', function (Blueprint $table) {
            $table->id();

            $table->foreignId('channel_connection_id')
                ->constrained('channel_connections')
                ->cascadeOnDelete();

            $table->unsignedBigInteger('update_id');

            $table->string('status', 30)->default('received');

            $table->json('payload')->nullable();

            $table->text('error_message')->nullable();

            $table->timestamp('processed_at')->nullable();

            $table->timestamps();

            $table->unique(
                ['channel_connection_id', 'update_id'],
                'telegram_connection_update_unique'
            );

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_updates');
    }
};
