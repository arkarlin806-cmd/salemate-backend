<?php

namespace App\Jobs;

use App\Exceptions\TelegramDeliveryUnknownException;
use App\Models\ActivityLog;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\TelegramOutboundMessage;
use App\Services\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendHumanTelegramReply implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    public bool $failOnTimeout = true;

    public array $backoff = [10, 30, 60];

    public function __construct(
        public int $outboundMessageId
    ) {
        $this->onQueue('telegram');
    }

    public function handle(TelegramService $telegramService): void
    {
        $initial = TelegramOutboundMessage::find(
            $this->outboundMessageId
        );

        if (!$initial) {
            return;
        }

        $conversationId = (int) $initial->conversation_id;

        Cache::lock(
            "telegram-conversation:{$conversationId}",
            35
        )->block(5, function () use ($telegramService) {

            $outbound = TelegramOutboundMessage::query()
                ->lockForUpdate()
                ->find($this->outboundMessageId);

            if (!$outbound) {
                return;
            }

            // Never send an already completed or uncertain message again.
            if (in_array($outbound->status, [
                'sent',
                'sending',
                'unknown',
                'failed',
            ], true)) {
                return;
            }

            if ($outbound->status !== 'pending') {
                return;
            }

            $conversation = AiConversation::with('channelConnection')
                ->find($outbound->conversation_id);

            if (!$conversation) {
                $this->markFailed(
                    $outbound,
                    'Conversation not found.'
                );

                return;
            }

            // Human reply is only allowed while AI handover is active.
            if (!$conversation->isAiPaused()) {
                $this->markFailed(
                    $outbound,
                    'AI must be paused before sending a human reply.'
                );

                return;
            }

            $channelConnection = $conversation->channelConnection;

            if (
                !$channelConnection ||
                $channelConnection->channel !== 'telegram'
            ) {
                $this->markFailed(
                    $outbound,
                    'Telegram channel connection is unavailable.'
                );

                return;
            }

            // Persist sending state BEFORE contacting Telegram.
            $outbound->update([
                'status' => 'sending',
                'attempts' => $outbound->attempts + 1,
                'sending_started_at' => now(),
                'last_error' => null,
            ]);

            try {
                $telegramResult = $telegramService->sendMessage(
                    $channelConnection,
                    $outbound->chat_id,
                    $outbound->content
                );
            } catch (TelegramDeliveryUnknownException $e) {
                $this->markUnknown($outbound, $e->getMessage());

                return;
            } catch (Throwable $e) {
                $this->markFailed($outbound, $e->getMessage());

                return;
            }

            $telegramMessageId = (string) (
                $telegramResult['message_id'] ?? ''
            );

            if ($telegramMessageId === '') {
                $this->markUnknown(
                    $outbound,
                    'Telegram response did not contain a message ID.'
                );

                return;
            }

            // Record successful delivery and chat history atomically.
            DB::transaction(function () use (
                $outbound,
                $telegramMessageId
            ) {
                $lockedOutbound = TelegramOutboundMessage::query()
                    ->lockForUpdate()
                    ->findOrFail($outbound->id);

                if ($lockedOutbound->status !== 'sending') {
                    return;
                }

                $lockedOutbound->update([
                    'status' => 'sent',
                    'telegram_message_id' => $telegramMessageId,
                    'sent_at' => now(),
                    'last_error' => null,
                ]);

                AiMessage::create([
                    'conversation_id' => $lockedOutbound->conversation_id,
                    'direction' => 'outbound',
                    'sender_type' => 'human',
                    'message_type' => 'text',
                    'content' => $lockedOutbound->content,
                    'external_message_id' => $telegramMessageId,
                    'status' => 'sent',
                    'metadata' => [
                        'outbound_message_id' => $lockedOutbound->id,
                        'created_by_user_id' => $lockedOutbound->created_by_user_id,
                        'channel' => 'telegram',
                    ],
                    'processed_at' => now(),
                ]);

                ActivityLog::create([
                    'user_id' => $lockedOutbound->created_by_user_id,
                    'event' => 'conversation.human_reply_sent',
                    'subject_type' => TelegramOutboundMessage::class,
                    'subject_id' => $lockedOutbound->id,
                    'description' => "Human reply sent for conversation #{$lockedOutbound->conversation_id}.",
                    'properties' => [
                        'conversation_id' => $lockedOutbound->conversation_id,
                        'telegram_message_id' => $telegramMessageId,
                    ],
                ]);
            });
        });
    }

    private function markUnknown(
        TelegramOutboundMessage $outbound,
        string $reason
    ): void {
        DB::transaction(function () use ($outbound, $reason) {
            $locked = TelegramOutboundMessage::lockForUpdate()
                ->find($outbound->id);

            if (!$locked || $locked->status !== 'sending') {
                return;
            }

            $locked->update([
                'status' => 'unknown',
                'last_error' => mb_substr($reason, 0, 5000),
            ]);

            ActivityLog::create([
                'user_id' => $locked->created_by_user_id,
                'event' => 'conversation.human_reply_unknown',
                'subject_type' => TelegramOutboundMessage::class,
                'subject_id' => $locked->id,
                'description' => 'Telegram human reply delivery is unknown.',
                'properties' => [
                    'conversation_id' => $locked->conversation_id,
                    'reason' => $reason,
                ],
            ]);
        });

        Log::critical('Human Telegram reply delivery is unknown.', [
            'outbound_message_id' => $outbound->id,
            'conversation_id' => $outbound->conversation_id,
            'reason' => $reason,
        ]);
    }

    private function markFailed(
        TelegramOutboundMessage $outbound,
        string $reason
    ): void {
        DB::transaction(function () use ($outbound, $reason) {
            $locked = TelegramOutboundMessage::lockForUpdate()
                ->find($outbound->id);

            if (!$locked || in_array($locked->status, [
                'sent',
                'unknown',
                'failed',
            ], true)) {
                return;
            }

            $locked->update([
                'status' => 'failed',
                'last_error' => mb_substr($reason, 0, 5000),
            ]);

            ActivityLog::create([
                'user_id' => $locked->created_by_user_id,
                'event' => 'conversation.human_reply_failed',
                'subject_type' => TelegramOutboundMessage::class,
                'subject_id' => $locked->id,
                'description' => 'Human Telegram reply failed.',
                'properties' => [
                    'conversation_id' => $locked->conversation_id,
                    'reason' => $reason,
                ],
            ]);
        });

        Log::error('Human Telegram reply failed.', [
            'outbound_message_id' => $outbound->id,
            'reason' => $reason,
        ]);
    }

    /**
     * Called when Laravel exhausts retries or the job times out.
     */
    public function failed(?Throwable $exception): void
    {
        $outbound = TelegramOutboundMessage::find(
            $this->outboundMessageId
        );

        if (!$outbound) {
            return;
        }

        if ($outbound->status === 'sending') {
            $this->markUnknown(
                $outbound,
                $exception?->getMessage()
                    ?? 'Worker stopped while Telegram delivery was in progress.'
            );

            return;
        }

        if ($outbound->status === 'pending') {
            $this->markFailed(
                $outbound,
                $exception?->getMessage()
                    ?? 'Human reply queue job failed.'
            );
        }
    }
}
