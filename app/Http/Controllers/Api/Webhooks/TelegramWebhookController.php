<?php

namespace App\Http\Controllers\Api\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\ChannelConnection;
use App\Services\TelegramService;
use App\Services\AI\TelegramAiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class TelegramWebhookController extends Controller
{
    public function handle(
        Request $request,
        ChannelConnection $channelConnection,
        TelegramAiService $aiService,
        TelegramService $telegramService
    ) {
        // 1. Verify active Telegram connection.
        if (
            $channelConnection->channel !== 'telegram' ||
            !$channelConnection->is_active
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Inactive Telegram connection.',
            ], 404);
        }

        // 2. Verify Telegram webhook secret.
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

        // 3. Validate Telegram update.
        $validated = $request->validate([
            'update_id' => ['required', 'integer'],
            'message' => ['nullable', 'array'],
        ]);

        $telegramMessage = $validated['message'] ?? null;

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

        if (
            !$chatId ||
            !$userId ||
            !is_string($content) ||
            trim($content) === ''
        ) {
            return response()->json(['success' => true]);
        }

        try {
            // 4. Store incoming message and prevent duplicate updates.
            $stored = DB::transaction(function () use (
                $channelConnection,
                $validated,
                $telegramMessage,
                $chat,
                $from,
                $chatId,
                $userId,
                $content
            ) {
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
                    return null;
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

                $conversation->update([
                    'external_user_id' => (string) $userId,
                    'customer_name' => trim(
                        ($from['first_name'] ?? '') . ' ' .
                            ($from['last_name'] ?? '')
                    ),
                    'customer_username' => $from['username'] ?? null,
                    'last_message_at' => now(),
                ]);

                $inboundMessage = AiMessage::create([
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
                        'telegram_message_id' =>
                        $telegramMessage['message_id'] ?? null,
                        'telegram_user_id' => $userId,
                    ],
                ]);

                DB::table('telegram_updates')
                    ->where('channel_connection_id', $channelConnection->id)
                    ->where('update_id', $validated['update_id'])
                    ->update([
                        'status' => 'stored',
                        'updated_at' => now(),
                    ]);

                return [
                    'conversation_id' => $conversation->id,
                    'message_id' => $inboundMessage->id,
                ];
            });

            // Duplicate update: do not generate another AI reply.
            if ($stored === null) {
                return response()->json([
                    'success' => true,
                    'message' => 'Duplicate update ignored.',
                ]);
            }

            $channelConnection->update([
                'last_webhook_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::error('Telegram webhook storage failed.', [
                'connection_id' => $channelConnection->id,
                'update_id' => $validated['update_id'],
                'exception' => get_class($e),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to store Telegram update.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        // 5. Load conversation and AI agent.
        $conversation = AiConversation::with('agent')
            ->findOrFail($stored['conversation_id']);

        $agent = $conversation->agent;

        if (
            !$agent ||
            !$agent->is_active ||
            !$agent->auto_reply_enabled
        ) {
            DB::table('telegram_updates')
                ->where('channel_connection_id', $channelConnection->id)
                ->where('update_id', $validated['update_id'])
                ->update([
                    'status' => 'skipped',
                    'processed_at' => now(),
                    'updated_at' => now(),
                ]);

            return response()->json([
                'success' => true,
                'message' => 'AI auto reply is disabled.',
            ]);
        }

        // 6. Generate AI reply and send it to Telegram.
        try {
            DB::table('telegram_updates')
                ->where('channel_connection_id', $channelConnection->id)
                ->where('update_id', $validated['update_id'])
                ->update([
                    'status' => 'processing',
                    'updated_at' => now(),
                ]);

            $inboundMessage = AiMessage::findOrFail(
                $stored['message_id']
            );

            $reply = $aiService->generateReply(
                $agent,
                $inboundMessage->content,
                $conversation->customer_name
            );

            $telegramResult = $telegramService->sendMessage(
                $channelConnection,
                (string) $chatId,
                $reply
            );

            // 7. Store outgoing AI message.
            AiMessage::create([
                'conversation_id' => $conversation->id,
                'direction' => 'outbound',
                'sender_type' => 'ai',
                'message_type' => 'text',
                'content' => $reply,
                'external_message_id' =>
                $chatId . ':' . ($telegramResult['message_id'] ?? ''),
                'status' => 'sent',
                'metadata' => [
                    'telegram_update_id' => $validated['update_id'],
                    'telegram_message_id' =>
                    $telegramResult['message_id'] ?? null,
                ],
                'processed_at' => now(),
            ]);

            $inboundMessage->update([
                'status' => 'processed',
                'processed_at' => now(),
            ]);

            DB::table('telegram_updates')
                ->where('channel_connection_id', $channelConnection->id)
                ->where('update_id', $validated['update_id'])
                ->update([
                    'status' => 'processed',
                    'processed_at' => now(),
                    'updated_at' => now(),
                ]);

            return response()->json([
                'success' => true,
                'message' => 'AI reply sent successfully.',
            ]);
        } catch (Throwable $e) {
            $inboundMessage = AiMessage::find(
                $stored['message_id']
            );

            if ($inboundMessage) {
                $inboundMessage->update([
                    'status' => 'failed',
                    'error_message' => 'AI reply processing failed.',
                ]);
            }

            DB::table('telegram_updates')
                ->where('channel_connection_id', $channelConnection->id)
                ->where('update_id', $validated['update_id'])
                ->update([
                    'status' => 'failed',
                    'error_message' => 'AI reply processing failed.',
                    'processed_at' => now(),
                    'updated_at' => now(),
                ]);

            Log::error('Telegram AI reply failed.', [
                'connection_id' => $channelConnection->id,
                'update_id' => $validated['update_id'],
                'exception' => get_class($e),
            ]);
            // Return success to Telegram because the update was already stored.
            // Failed updates can be retried through an internal retry workflow.
            return response()->json([
                'success' => false,
                'message' => 'Message stored, but AI reply failed.',
            ]);
        }
    }
}
