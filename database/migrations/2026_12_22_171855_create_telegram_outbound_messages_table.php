
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_outbound_messages', function (Blueprint $table) {
            $table->id();

            $table->foreignId('channel_connection_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->unsignedBigInteger('telegram_update_id');

            $table->foreignId('conversation_id')
                ->constrained('ai_conversations')
                ->cascadeOnDelete();

            $table->foreignId('inbound_message_id')
                ->constrained('ai_messages')
                ->cascadeOnDelete();

            $table->string('chat_id', 100);
            $table->longText('content');

            $table->string('status', 20)->default('pending');

            $table->string('telegram_message_id', 100)->nullable();

            $table->unsignedTinyInteger('attempts')->default(0);

            $table->text('last_error')->nullable();

            $table->timestamp('sending_started_at')->nullable();
            $table->timestamp('sent_at')->nullable();

            $table->timestamps();

            $table->unique(
                ['channel_connection_id', 'telegram_update_id'],
                'telegram_outbound_update_unique'
            );

            $table->index(
                ['status', 'created_at'],
                'telegram_outbound_status_created_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_outbound_messages');
    }
};
