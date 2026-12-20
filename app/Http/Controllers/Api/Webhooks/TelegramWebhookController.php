<?php

namespace App\Http\Controllers\Api\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\ChannelConnection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class TelegramWebhookController extends Controller
{
    public function handle(
        Request $request,
        ChannelConnection $channelConnection
    ) {
        // Only active Telegram connections are allowed.
        if (
            $channelConnection->channel !== 'telegram' ||
            !$channelConnection->is_active
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Inactive Telegram connection.',
            ], 404);
        }

        // Verify Telegram webhook secret.
        $providedSecret = (string) $request->header(
            'X-Telegram-Bot-Api-Secret-Token',
            ''
        );

        $expectedSecret = (string) $channelConnection->webhook_secret;

        if (
            $expectedSecret === '' ||
            $providedSecret === '' ||
            !hash_equals($expectedSecret, $providedSecret)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid webhook secret.',
            ], 403);
        }

        $validated = $request->validate([
            'update_id' => ['required', 'integer'],
            'message' => ['nullable', 'array'],
        ]);

        $telegramMessage = $validated['message'] ?? null;

        // This first version handles normal text messages only.
        if (!$telegramMessage) {
            return response()->json(['success' => true]);
        }

        $chat = $telegramMessage['chat'] ?? [];
        $from = $telegramMessage['from'] ?? [];

        $chatId = $chat['id'] ?? null;
        $userId = $from['id'] ?? null;

        $content = $telegramMessage['text']
            ?? $telegramMessage['caption']
            ?? null;

        if (!$chatId || !$userId || !is_string($content) || trim($content) === '') {
            return response()->json(['success' => true]);
        }

        try {
            DB::transaction(function () use (
                $channelConnection,
                $validated,
                $telegramMessage,
                $chat,
                $from,
                $chatId,
                $userId,
                $content
            ) {
                // Insert once only. Telegram may retry the same update.
                $inserted = DB::table('telegram_updates')->insertOrIgnore([
                    'channel_connection_id' => $channelConnection->id,
                    'update_id' => $validated['update_id'],
                    'status' => 'received',
                    'payload' => json_encode(
                        $validated,
                        JSON_UNESCAPED_UNICODE
                    ),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                if ($inserted === 0) {
                    return;
                }

                $conversation = AiConversation::firstOrCreate(
                    [
                        'channel_connection_id' => $channelConnection->id,
                        'external_chat_id' => (string) $chatId,
                    ],
                    [
                        'ai_agent_id' => $channelConnection->ai_agent_id,
                        'external_user_id' => (string) $userId,
                        'customer_name' => trim(
                            ($from['first_name'] ?? '') . ' ' .
                                ($from['last_name'] ?? '')
                        ),
                        'customer_username' => $from['username'] ?? null,
                        'status' => 'open',
                        'metadata' => [
                            'chat_type' => $chat['type'] ?? null,
                            'telegram_user_id' => $userId,
                        ],
                    ]
                );

                // Refresh customer details on every incoming message.
                $conversation->update([
                    'external_user_id' => (string) $userId,
                    'customer_name' => trim(
                        ($from['first_name'] ?? '') . ' ' .
                            ($from['last_name'] ?? '')
                    ),
                    'customer_username' => $from['username'] ?? null,
                    'last_message_at' => now(),
                ]);

                AiMessage::create([
                    'conversation_id' => $conversation->id,
                    'direction' => 'inbound',
                    'sender_type' => 'customer',
                    'message_type' => 'text',
                    'content' => $content,
                    'external_message_id' =>
                    $chatId . ':' . ($telegramMessage['message_id'] ?? ''),
                    'status' => 'received',
                    'metadata' => [
                        'telegram_update_id' => $validated['update_id'],
                        'telegram_message_id' => $telegramMessage['message_id'] ?? null,
                        'telegram_user_id' => $userId,
                    ],
                ]);

                DB::table('telegram_updates')
                    ->where('channel_connection_id', $channelConnection->id)
                    ->where('update_id', $validated['update_id'])
                    ->update([
                        'status' => 'stored',
                        'processed_at' => now(),
                        'updated_at' => now(),
                    ]);
            });

            $channelConnection->update([
                'last_webhook_at' => now(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Telegram update received.',
            ]);
        } catch (Throwable $e) {
            Log::error('Telegram webhook processing failed.', [
                'connection_id' => $channelConnection->id,
                'update_id' => $validated['update_id'],
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to process Telegram update.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
