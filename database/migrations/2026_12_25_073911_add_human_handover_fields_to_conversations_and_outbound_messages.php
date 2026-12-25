
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * Conversation AI handover fields.
         */
        Schema::table('ai_conversations', function (Blueprint $table) {
            $table->timestamp('ai_paused_at')->nullable();

            $table->foreignId('ai_paused_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('ai_pause_reason', 255)->nullable();

            $table->index(
                'ai_paused_at',
                'ai_conversations_ai_paused_at_index'
            );
        });

        /*
         * Allow outbound messages from both:
         * - AI replies linked to Telegram updates
         * - Human replies initiated by admins
         */
        Schema::table('telegram_outbound_messages', function (Blueprint $table) {
            $table->dropForeign(
                'telegram_outbound_messages_inbound_message_id_foreign'
            );

            $table->unsignedBigInteger('telegram_update_id')
                ->nullable()
                ->change();

            $table->unsignedBigInteger('inbound_message_id')
                ->nullable()
                ->change();

            $table->foreign('inbound_message_id')
                ->references('id')
                ->on('ai_messages')
                ->cascadeOnDelete();

            $table->foreignId('created_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('idempotency_key', 100)
                ->nullable()
                ->unique('telegram_outbound_idempotency_unique');
        });
    }

    public function down(): void
    {
        /*
         * Do not silently destroy human outbound records
         * when rolling back this migration.
         */
        if (
            DB::table('telegram_outbound_messages')
            ->whereNull('telegram_update_id')
            ->orWhereNull('inbound_message_id')
            ->exists()
        ) {
            throw new RuntimeException(
                'Cannot rollback: human outbound messages exist.'
            );
        }

        Schema::table('telegram_outbound_messages', function (Blueprint $table) {
            $table->dropUnique('telegram_outbound_idempotency_unique');

            $table->dropForeign(
                'telegram_outbound_messages_created_by_user_id_foreign'
            );

            $table->dropForeign(
                'telegram_outbound_messages_inbound_message_id_foreign'
            );

            $table->dropColumn('created_by_user_id');

            $table->unsignedBigInteger('telegram_update_id')
                ->nullable(false)
                ->change();

            $table->unsignedBigInteger('inbound_message_id')
                ->nullable(false)
                ->change();

            $table->foreign('inbound_message_id')
                ->references('id')
                ->on('ai_messages')
                ->cascadeOnDelete();
        });

        Schema::table('ai_conversations', function (Blueprint $table) {
            $table->dropIndex(
                'ai_conversations_ai_paused_at_index'
            );

            $table->dropForeign(
                'ai_conversations_ai_paused_by_foreign'
            );

            $table->dropColumn([
                'ai_paused_at',
                'ai_paused_by',
                'ai_pause_reason',
            ]);
        });
    }
};
