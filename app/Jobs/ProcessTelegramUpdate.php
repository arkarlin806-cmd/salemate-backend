<?php

// namespace App\Jobs;

// use App\Models\AiConversation;
// use App\Models\AiMessage;
// use App\Models\ChannelConnection;
// use App\Services\AI\TelegramAiService;
// use App\Services\TelegramService;
// use Illuminate\Bus\Queueable;
// use Illuminate\Contracts\Queue\ShouldQueue;
// use Illuminate\Foundation\Bus\Dispatchable;
// use Illuminate\Queue\InteractsWithQueue;
// use Illuminate\Queue\Middleware\WithoutOverlapping;
// use Illuminate\Queue\SerializesModels;
// use Illuminate\Support\Facades\DB;
// use Illuminate\Support\Facades\Log;
// use RuntimeException;
// use Throwable;

// class ProcessTelegramUpdate implements ShouldQueue
// {
//     use Dispatchable;
//     use InteractsWithQueue;
//     use Queueable;
//     use SerializesModels;

//     /**
//      * Maximum processing attempts.
//      */
//     public int $tries = 3;

//     /**
//      * Maximum job execution time.
//      */
//     public int $timeout = 120;

//     /**
//      * Delay between retry attempts.
//      */
//     public array $backoff = [10, 30, 60];

//     /**
//      * Fail permanently when the job times out.
//      */
//     public bool $failOnTimeout = true;

//     public function __construct(
//         public int $channelConnectionId,
//         public int $updateId,
//         public int $conversationId,
//         public int $inboundMessageId,
//         public string $chatId
//     ) {
//         $this->onQueue('telegram');
//     }

//     /**
//      * Prevent concurrent processing of the same Telegram update.
//      */
//     public function middleware(): array
//     {
//         return [
//             (new WithoutOverlapping(
//                 "telegram-update:{$this->channelConnectionId}:{$this->updateId}"
//             ))
//                 ->releaseAfter(10)
//                 ->expireAfter(180),
//         ];
//     }

//     /**
//      * Process the incoming Telegram message.
//      */
//     public function handle(
//         TelegramAiService $aiService,
//         TelegramService $telegramService
//     ): void {
//         $update = DB::table('telegram_updates')
//             ->where('channel_connection_id', $this->channelConnectionId)
//             ->where('update_id', $this->updateId)
//             ->first();

//         if (!$update) {
//             return;
//         }

//         // Never process an already completed or skipped update.
//         if (in_array($update->status, ['processed', 'skipped'], true)) {
//             return;
//         }

//         $channelConnection = ChannelConnection::find(
//             $this->channelConnectionId
//         );

//         if (
//             !$channelConnection ||
//             $channelConnection->channel !== 'telegram' ||
//             !$channelConnection->is_active
//         ) {
//             throw new RuntimeException(
//                 'Telegram connection is unavailable.'
//             );
//         }

//         $conversation = AiConversation::with('agent')
//             ->find($this->conversationId);

//         if (!$conversation || !$conversation->agent) {
//             throw new RuntimeException(
//                 'Telegram conversation or AI agent not found.'
//             );
//         }

//         $agent = $conversation->agent;

//         if (!$agent->is_active || !$agent->auto_reply_enabled) {
//             DB::table('telegram_updates')
//                 ->where('id', $update->id)
//                 ->update([
//                     'status' => 'skipped',
//                     'processed_at' => now(),
//                     'updated_at' => now(),
//                 ]);

//             return;
//         }

//         $inboundMessage = AiMessage::find(
//             $this->inboundMessageId
//         );

//         if (!$inboundMessage) {
//             throw new RuntimeException(
//                 'Inbound Telegram message not found.'
//             );
//         }

//         // Already completed: do not send another reply.
//         if ($inboundMessage->status === 'processed') {
//             return;
//         }

//         DB::table('telegram_updates')
//             ->where('id', $update->id)
//             ->update([
//                 'status' => 'processing',
//                 'error_message' => null,
//                 'updated_at' => now(),
//             ]);

//         $inboundMessage->update([
//             'status' => 'processing',
//             'error_message' => null,
//         ]);

//         // Generate AI reply using current database information.
//         $reply = $aiService->generateReply(
//             $agent,
//             $inboundMessage->content,
//             $conversation->customer_name
//         );

//         // Send reply to Telegram.
//         $telegramResult = $telegramService->sendMessage(
//             $channelConnection,
//             $this->chatId,
//             $reply
//         );

//         // Store successful outgoing message.
//         DB::transaction(function () use (
//             $conversation,
//             $inboundMessage,
//             $update,
//             $reply,
//             $telegramResult
//         ) {
//             AiMessage::create([
//                 'conversation_id' => $conversation->id,
//                 'direction' => 'outbound',
//                 'sender_type' => 'ai',
//                 'message_type' => 'text',
//                 'content' => $reply,
//                 'external_message_id' =>
//                 $this->chatId . ':' .
//                     ($telegramResult['message_id'] ?? ''),
//                 'status' => 'sent',
//                 'metadata' => [
//                     'telegram_update_id' => $this->updateId,
//                     'telegram_message_id' =>
//                     $telegramResult['message_id'] ?? null,
//                 ],
//                 'processed_at' => now(),
//             ]);

//             $inboundMessage->update([
//                 'status' => 'processed',
//                 'error_message' => null,
//                 'processed_at' => now(),
//             ]);

//             DB::table('telegram_updates')
//                 ->where('id', $update->id)
//                 ->update([
//                     'status' => 'processed',
//                     'error_message' => null,
//                     'processed_at' => now(),
//                     'updated_at' => now(),
//                 ]);
//         });

//         Log::info('Telegram AI reply sent.', [
//             'connection_id' => $this->channelConnectionId,
//             'update_id' => $this->updateId,
//             'conversation_id' => $this->conversationId,
//         ]);
//     }

//     /**
//      * Called after all retry attempts fail.
//      */
//     public function failed(?Throwable $exception): void
//     {
//         $errorMessage = 'Telegram AI processing failed after retries.';

//         if ($exception) {
//             Log::error('Telegram queue job permanently failed.', [
//                 'connection_id' => $this->channelConnectionId,
//                 'update_id' => $this->updateId,
//                 'exception' => get_class($exception),
//                 'message' => $exception->getMessage(),
//             ]);
//         }

//         DB::table('telegram_updates')
//             ->where('channel_connection_id', $this->channelConnectionId)
//             ->where('update_id', $this->updateId)
//             ->whereNotIn('status', ['processed', 'skipped'])
//             ->update([
//                 'status' => 'failed',
//                 'error_message' => $errorMessage,
//                 'updated_at' => now(),
//             ]);

//         $inboundMessage = AiMessage::find(
//             $this->inboundMessageId
//         );

//         if ($inboundMessage && $inboundMessage->status !== 'processed') {
//             $inboundMessage->update([
//                 'status' => 'failed',
//                 'error_message' => $errorMessage,
//             ]);
//         }
//     }
// }


namespace App\Jobs;

use App\Exceptions\TelegramDeliveryUnknownException;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\ChannelConnection;
use App\Models\TelegramOutboundMessage;
use App\Services\AI\TelegramAiService;
use App\Services\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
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

    public int $tries = 3;

    public int $timeout = 120;

    public array $backoff = [10, 30, 60];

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

        if (in_array($update->status, [
            'processed',
            'skipped',
            'sent',
            'unknown',
        ], true)) {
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

        $inboundMessage = AiMessage::find(
            $this->inboundMessageId
        );

        if (!$inboundMessage) {
            throw new RuntimeException(
                'Inbound Telegram message not found.'
            );
        }

        if ($inboundMessage->status === 'processed') {
            return;
        }

        /*
         * Preserve inbound messages while AI is paused.
         */
        if ($conversation->isAiPaused()) {
            $this->markPaused($update->id, $inboundMessage);

            return;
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

            $inboundMessage->update([
                'status' => 'skipped',
            ]);

            return;
        }

        /*
         * Generate the response outside the conversation lock.
         * This prevents slow AI generation from blocking admin pause.
         */
        $reply = $aiService->generateReply(
            $agent,
            $inboundMessage->content,
            $conversation->customer_name
        );

        if (!is_string($reply) || trim($reply) === '') {
            throw new RuntimeException(
                'AI returned an empty Telegram reply.'
            );
        }

        $reply = trim($reply);

        /*
         * Use one shared lock for AI send, human send and pause/resume.
         * Admin pause/resume endpoints must use this exact key.
         */
        $lockKey = "telegram-conversation:{$this->conversationId}";

        Cache::lock($lockKey, 35)->block(5, function () use (
            $conversation,
            $inboundMessage,
            $update,
            $channelConnection,
            $reply,
            $telegramService
        ) {
            $freshConversation = AiConversation::with('agent')
                ->find($this->conversationId);

            if (!$freshConversation) {
                throw new RuntimeException(
                    'Conversation no longer exists.'
                );
            }

            /*
             * Recheck after acquiring the lock.
             * Pause may have happened during AI generation.
             */
            if ($freshConversation->isAiPaused()) {
                $this->markPaused($update->id, $inboundMessage);

                return;
            }

            if (
                !$freshConversation->agent ||
                !$freshConversation->agent->is_active ||
                !$freshConversation->agent->auto_reply_enabled
            ) {
                DB::table('telegram_updates')
                    ->where('id', $update->id)
                    ->update([
                        'status' => 'skipped',
                        'processed_at' => now(),
                        'updated_at' => now(),
                    ]);

                $inboundMessage->update([
                    'status' => 'skipped',
                ]);

                return;
            }

            /*
             * Create durable outbound ledger before sending.
             */
            $outbound = TelegramOutboundMessage::firstOrCreate(
                [
                    'channel_connection_id' => $this->channelConnectionId,
                    'telegram_update_id' => $this->updateId,
                ],
                [
                    'conversation_id' => $this->conversationId,
                    'inbound_message_id' => $this->inboundMessageId,
                    'chat_id' => $this->chatId,
                    'content' => $reply,
                    'status' => 'pending',
                    'attempts' => 0,
                ]
            );

            /*
             * Never automatically resend a message whose
             * delivery may already have happened.
             */
            if (in_array($outbound->status, [
                'sent',
                'sending',
                'unknown',
                'failed',
            ], true)) {
                if ($outbound->status === 'sending') {
                    $outbound->update([
                        'status' => 'unknown',
                        'last_error' =>
                        'Previous sending attempt ended without a confirmed result.',
                    ]);

                    DB::table('telegram_updates')
                        ->where('id', $update->id)
                        ->update([
                            'status' => 'unknown',
                            'error_message' =>
                            'Previous sending attempt has an unknown outcome.',
                            'updated_at' => now(),
                        ]);

                    $inboundMessage->update([
                        'status' => 'unknown',
                        'error_message' =>
                        'Telegram delivery outcome is unknown.',
                    ]);
                }

                return;
            }

            /*
             * Mark sending before making the external API call.
             */
            $outbound->update([
                'status' => 'sending',
                'attempts' => $outbound->attempts + 1,
                'sending_started_at' => now(),
                'last_error' => null,
            ]);

            DB::table('telegram_updates')
                ->where('id', $update->id)
                ->update([
                    'status' => 'sending',
                    'updated_at' => now(),
                ]);

            try {
                $telegramResult = $telegramService->sendMessage(
                    $channelConnection,
                    $this->chatId,
                    $reply
                );
            } catch (TelegramDeliveryUnknownException $e) {
                $outbound->update([
                    'status' => 'unknown',
                    'last_error' => $e->getMessage(),
                ]);

                DB::table('telegram_updates')
                    ->where('id', $update->id)
                    ->update([
                        'status' => 'unknown',
                        'error_message' => $e->getMessage(),
                        'updated_at' => now(),
                    ]);

                $inboundMessage->update([
                    'status' => 'unknown',
                    'error_message' => $e->getMessage(),
                ]);

                Log::critical('Telegram AI delivery outcome unknown.', [
                    'connection_id' => $this->channelConnectionId,
                    'update_id' => $this->updateId,
                    'conversation_id' => $this->conversationId,
                ]);

                // Do not throw. Do not automatically retry.
                return;
            } catch (Throwable $e) {
                $outbound->update([
                    'status' => 'failed',
                    'last_error' => $e->getMessage(),
                ]);

                DB::table('telegram_updates')
                    ->where('id', $update->id)
                    ->update([
                        'status' => 'failed',
                        'error_message' => $e->getMessage(),
                        'updated_at' => now(),
                    ]);

                $inboundMessage->update([
                    'status' => 'failed',
                    'error_message' => $e->getMessage(),
                ]);

                Log::error('Telegram AI delivery failed.', [
                    'connection_id' => $this->channelConnectionId,
                    'update_id' => $this->updateId,
                    'exception' => get_class($e),
                    'message' => $e->getMessage(),
                ]);

                // A definite failure is recorded for manual review.
                return;
            }

            /*
             * Telegram confirmed success.
             */
            DB::transaction(function () use (
                $outbound,
                $inboundMessage,
                $update,
                $reply,
                $telegramResult
            ) {
                $telegramMessageId = (string) $telegramResult['message_id'];

                $outbound->update([
                    'status' => 'sent',
                    'telegram_message_id' => $telegramMessageId,
                    'sent_at' => now(),
                    'last_error' => null,
                ]);

                AiMessage::create([
                    'conversation_id' => $this->conversationId,
                    'direction' => 'outbound',
                    'sender_type' => 'ai',
                    'message_type' => 'text',
                    'content' => $reply,
                    'external_message_id' =>
                    $this->chatId . ':' . $telegramMessageId,
                    'status' => 'sent',
                    'metadata' => [
                        'telegram_update_id' => $this->updateId,
                        'telegram_message_id' => $telegramMessageId,
                        'outbound_message_id' => $outbound->id,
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
                'outbound_id' => $outbound->id,
            ]);
        });
    }

    private function markPaused(
        int $updateRowId,
        AiMessage $inboundMessage
    ): void {
        DB::transaction(function () use (
            $updateRowId,
            $inboundMessage
        ) {
            DB::table('telegram_updates')
                ->where('id', $updateRowId)
                ->update([
                    'status' => 'paused',
                    'error_message' => null,
                    'updated_at' => now(),
                ]);

            $inboundMessage->update([
                'status' => 'paused',
                'error_message' => null,
            ]);
        });

        Log::info('Telegram inbound message preserved while AI paused.', [
            'conversation_id' => $this->conversationId,
            'inbound_message_id' => $this->inboundMessageId,
            'update_id' => $this->updateId,
        ]);
    }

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
            ->whereNotIn('status', [
                'processed',
                'skipped',
                'paused',
                'unknown',
                'sent',
            ])
            ->update([
                'status' => 'failed',
                'error_message' => $errorMessage,
                'updated_at' => now(),
            ]);

        $inboundMessage = AiMessage::find(
            $this->inboundMessageId
        );

        if (
            $inboundMessage &&
            !in_array($inboundMessage->status, [
                'processed',
                'paused',
                'unknown',
                'sent',
            ], true)
        ) {
            $inboundMessage->update([
                'status' => 'failed',
                'error_message' => $errorMessage,
            ]);
        }
    }
}
