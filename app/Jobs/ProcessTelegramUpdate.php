<?php

namespace App\Jobs;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\ChannelConnection;
use App\Services\AI\TelegramAiService;
use App\Services\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class ProcessTelegramUpdate implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * Maximum processing attempts.
     */
    public int $tries = 3;

    /**
     * Maximum job execution time.
     */
    public int $timeout = 120;

    /**
     * Delay between retry attempts.
     */
    public array $backoff = [10, 30, 60];

    /**
     * Fail permanently when the job times out.
     */
    public bool $failOnTimeout = true;

    public function __construct(
        public int $channelConnectionId,
        public int $updateId,
        public int $conversationId,
        public int $inboundMessageId,
        public string $chatId
    ) {
        $this->onQueue('telegram');
    }

    /**
     * Prevent concurrent processing of the same Telegram update.
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping(
                "telegram-update:{$this->channelConnectionId}:{$this->updateId}"
            ))
                ->releaseAfter(10)
                ->expireAfter(180),
        ];
    }

    /**
     * Process the incoming Telegram message.
     */
    public function handle(
        TelegramAiService $aiService,
        TelegramService $telegramService
    ): void {
        $update = DB::table('telegram_updates')
            ->where('channel_connection_id', $this->channelConnectionId)
            ->where('update_id', $this->updateId)
            ->first();

        if (!$update) {
            return;
        }

        // Never process an already completed or skipped update.
        if (in_array($update->status, ['processed', 'skipped'], true)) {
            return;
        }

        $channelConnection = ChannelConnection::find(
            $this->channelConnectionId
        );

        if (
            !$channelConnection ||
            $channelConnection->channel !== 'telegram' ||
            !$channelConnection->is_active
        ) {
            throw new RuntimeException(
                'Telegram connection is unavailable.'
            );
        }

        $conversation = AiConversation::with('agent')
            ->find($this->conversationId);

        if (!$conversation || !$conversation->agent) {
            throw new RuntimeException(
                'Telegram conversation or AI agent not found.'
            );
        }

        $agent = $conversation->agent;

        if (!$agent->is_active || !$agent->auto_reply_enabled) {
            DB::table('telegram_updates')
                ->where('id', $update->id)
                ->update([
                    'status' => 'skipped',
                    'processed_at' => now(),
                    'updated_at' => now(),
                ]);

            return;
        }

        $inboundMessage = AiMessage::find(
            $this->inboundMessageId
        );

        if (!$inboundMessage) {
            throw new RuntimeException(
                'Inbound Telegram message not found.'
            );
        }

        // Already completed: do not send another reply.
        if ($inboundMessage->status === 'processed') {
            return;
        }

        DB::table('telegram_updates')
            ->where('id', $update->id)
            ->update([
                'status' => 'processing',
                'error_message' => null,
                'updated_at' => now(),
            ]);

        $inboundMessage->update([
            'status' => 'processing',
            'error_message' => null,
        ]);

        // Generate AI reply using current database information.
        $reply = $aiService->generateReply(
            $agent,
            $inboundMessage->content,
            $conversation->customer_name
        );

        // Send reply to Telegram.
        $telegramResult = $telegramService->sendMessage(
            $channelConnection,
            $this->chatId,
            $reply
        );

        // Store successful outgoing message.
        DB::transaction(function () use (
            $conversation,
            $inboundMessage,
            $update,
            $reply,
            $telegramResult
        ) {
            AiMessage::create([
                'conversation_id' => $conversation->id,
                'direction' => 'outbound',
                'sender_type' => 'ai',
                'message_type' => 'text',
                'content' => $reply,
                'external_message_id' =>
                $this->chatId . ':' .
                    ($telegramResult['message_id'] ?? ''),
                'status' => 'sent',
                'metadata' => [
                    'telegram_update_id' => $this->updateId,
                    'telegram_message_id' =>
                    $telegramResult['message_id'] ?? null,
                ],
                'processed_at' => now(),
            ]);

            $inboundMessage->update([
                'status' => 'processed',
                'error_message' => null,
                'processed_at' => now(),
            ]);

            DB::table('telegram_updates')
                ->where('id', $update->id)
                ->update([
                    'status' => 'processed',
                    'error_message' => null,
                    'processed_at' => now(),
                    'updated_at' => now(),
                ]);
        });

        Log::info('Telegram AI reply sent.', [
            'connection_id' => $this->channelConnectionId,
            'update_id' => $this->updateId,
            'conversation_id' => $this->conversationId,
        ]);
    }

    /**
     * Called after all retry attempts fail.
     */
    public function failed(?Throwable $exception): void
    {
        $errorMessage = 'Telegram AI processing failed after retries.';

        if ($exception) {
            Log::error('Telegram queue job permanently failed.', [
                'connection_id' => $this->channelConnectionId,
                'update_id' => $this->updateId,
                'exception' => get_class($exception),
                'message' => $exception->getMessage(),
            ]);
        }

        DB::table('telegram_updates')
            ->where('channel_connection_id', $this->channelConnectionId)
            ->where('update_id', $this->updateId)
            ->whereNotIn('status', ['processed', 'skipped'])
            ->update([
                'status' => 'failed',
                'error_message' => $errorMessage,
                'updated_at' => now(),
            ]);

        $inboundMessage = AiMessage::find(
            $this->inboundMessageId
        );

        if ($inboundMessage && $inboundMessage->status !== 'processed') {
            $inboundMessage->update([
                'status' => 'failed',
                'error_message' => $errorMessage,
            ]);
        }
    }
}
