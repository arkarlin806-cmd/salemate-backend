<?php

// namespace App\Http\Controllers\Api\Webhooks;

// use App\Http\Controllers\Controller;
// use App\Jobs\ProcessTelegramUpdate;
// use App\Models\AiConversation;
// use App\Models\AiMessage;
// use App\Models\ChannelConnection;
// use Illuminate\Http\Request;
// use Illuminate\Support\Facades\DB;
// use Illuminate\Support\Facades\Log;
// use Symfony\Component\HttpFoundation\Response;
// use Throwable;

// class TelegramWebhookController extends Controller
// {
//     public function handle(
//         Request $request,
//         ChannelConnection $channelConnection
//     ) {
//         // 1. Verify active Telegram connection.
//         if (
//             $channelConnection->channel !== 'telegram' ||
//             !$channelConnection->is_active
//         ) {
//             return response()->json([
//                 'success' => false,
//                 'message' => 'Inactive Telegram connection.',
//             ], Response::HTTP_NOT_FOUND);
//         }

//         // 2. Verify Telegram webhook secret.
//         $providedSecret = (string) $request->header(
//             'X-Telegram-Bot-Api-Secret-Token',
//             ''
//         );

//         $expectedSecret = (string) $channelConnection->webhook_secret;

//         if (
//             $expectedSecret === '' ||
//             $providedSecret === '' ||
//             !hash_equals($expectedSecret, $providedSecret)
//         ) {
//             return response()->json([
//                 'success' => false,
//                 'message' => 'Invalid webhook secret.',
//             ], Response::HTTP_FORBIDDEN);
//         }

//         // 3. Validate Telegram update.
//         $validated = $request->validate([
//             'update_id' => ['required', 'integer'],
//             'message' => ['nullable', 'array'],
//         ]);

//         $telegramMessage = $validated['message'] ?? null;

//         // Ignore unsupported update types.
//         if (!$telegramMessage) {
//             return response()->json([
//                 'success' => true,
//                 'message' => 'Unsupported update ignored.',
//             ]);
//         }

//         $chat = $telegramMessage['chat'] ?? [];
//         $from = $telegramMessage['from'] ?? [];

//         $chatId = $chat['id'] ?? null;
//         $userId = $from['id'] ?? null;

//         $content = $telegramMessage['text']
//             ?? $telegramMessage['caption']
//             ?? null;

//         if (
//             !$chatId ||
//             !$userId ||
//             !is_string($content) ||
//             trim($content) === ''
//         ) {
//             return response()->json([
//                 'success' => true,
//                 'message' => 'Message ignored.',
//             ]);
//         }

//         // 4. Store update and inbound message atomically.
//         try {
//             $stored = DB::transaction(function () use (
//                 $channelConnection,
//                 $validated,
//                 $telegramMessage,
//                 $chat,
//                 $from,
//                 $chatId,
//                 $userId,
//                 $content
//             ) {
//                 $inserted = DB::table('telegram_updates')
//                     ->insertOrIgnore([
//                         'channel_connection_id' => $channelConnection->id,
//                         'update_id' => $validated['update_id'],
//                         'status' => 'received',
//                         'payload' => json_encode(
//                             $validated,
//                             JSON_UNESCAPED_UNICODE
//                         ),
//                         'created_at' => now(),
//                         'updated_at' => now(),
//                     ]);

//                 // Telegram may send the same update more than once.
//                 if ($inserted === 0) {
//                     return null;
//                 }

//                 $conversation = AiConversation::firstOrCreate(
//                     [
//                         'channel_connection_id' => $channelConnection->id,
//                         'external_chat_id' => (string) $chatId,
//                     ],
//                     [
//                         'ai_agent_id' => $channelConnection->ai_agent_id,
//                         'external_user_id' => (string) $userId,
//                         'customer_name' => trim(
//                             ($from['first_name'] ?? '') . ' ' .
//                                 ($from['last_name'] ?? '')
//                         ),
//                         'customer_username' => $from['username'] ?? null,
//                         'status' => 'open',
//                         'metadata' => [
//                             'chat_type' => $chat['type'] ?? null,
//                             'telegram_user_id' => $userId,
//                         ],
//                     ]
//                 );

//                 // Refresh customer information.
//                 $conversation->update([
//                     'external_user_id' => (string) $userId,
//                     'customer_name' => trim(
//                         ($from['first_name'] ?? '') . ' ' .
//                             ($from['last_name'] ?? '')
//                     ),
//                     'customer_username' => $from['username'] ?? null,
//                     'last_message_at' => now(),
//                 ]);

//                 $inboundMessage = AiMessage::create([
//                     'conversation_id' => $conversation->id,
//                     'direction' => 'inbound',
//                     'sender_type' => 'customer',
//                     'message_type' => 'text',
//                     'content' => trim($content),
//                     'external_message_id' =>
//                     $chatId . ':' .
//                         ($telegramMessage['message_id'] ?? ''),
//                     'status' => 'received',
//                     'metadata' => [
//                         'telegram_update_id' => $validated['update_id'],
//                         'telegram_message_id' =>
//                         $telegramMessage['message_id'] ?? null,
//                         'telegram_user_id' => $userId,
//                     ],
//                 ]);

//                 DB::table('telegram_updates')
//                     ->where(
//                         'channel_connection_id',
//                         $channelConnection->id
//                     )
//                     ->where('update_id', $validated['update_id'])
//                     ->update([
//                         'status' => 'stored',
//                         'updated_at' => now(),
//                     ]);

//                 return [
//                     'conversation_id' => $conversation->id,
//                     'message_id' => $inboundMessage->id,
//                 ];
//             });

//             // 5. Ignore duplicate updates.
//             if ($stored === null) {
//                 return response()->json([
//                     'success' => true,
//                     'message' => 'Duplicate update ignored.',
//                 ]);
//             }

//             $channelConnection->update([
//                 'last_webhook_at' => now(),
//             ]);
//         } catch (Throwable $e) {
//             Log::error('Telegram webhook storage failed.', [
//                 'connection_id' => $channelConnection->id,
//                 'update_id' => $validated['update_id'],
//                 'exception' => get_class($e),
//                 'message' => $e->getMessage(),
//             ]);

//             return response()->json([
//                 'success' => false,
//                 'message' => 'Unable to store Telegram update.',
//             ], Response::HTTP_INTERNAL_SERVER_ERROR);
//         }

//         // 6. Dispatch the stored message to the queue.
//         try {
//             ProcessTelegramUpdate::dispatch(
//                 (int) $channelConnection->id,
//                 (int) $validated['update_id'],
//                 (int) $stored['conversation_id'],
//                 (int) $stored['message_id'],
//                 (string) $chatId
//             );

//             Log::info('Telegram update queued successfully.', [
//                 'connection_id' => $channelConnection->id,
//                 'update_id' => $validated['update_id'],
//                 'conversation_id' => $stored['conversation_id'],
//                 'message_id' => $stored['message_id'],
//             ]);

//             return response()->json([
//                 'success' => true,
//                 'message' => 'Telegram update queued successfully.',
//             ]);
//         } catch (Throwable $e) {
//             // The message is stored, but queue dispatch failed.
//             DB::table('telegram_updates')
//                 ->where(
//                     'channel_connection_id',
//                     $channelConnection->id
//                 )
//                 ->where('update_id', $validated['update_id'])
//                 ->update([
//                     'status' => 'failed',
//                     'error_message' => 'Telegram queue dispatch failed.',
//                     'updated_at' => now(),
//                 ]);

//             AiMessage::whereKey($stored['message_id'])
//                 ->update([
//                     'status' => 'failed',
//                     'error_message' => 'Telegram queue dispatch failed.',
//                 ]);

//             Log::error('Telegram queue dispatch failed.', [
//                 'connection_id' => $channelConnection->id,
//                 'update_id' => $validated['update_id'],
//                 'exception' => get_class($e),
//                 'message' => $e->getMessage(),
//             ]);

//             return response()->json([
//                 'success' => false,
//                 'message' => 'Telegram update stored but queue dispatch failed.',
//             ], Response::HTTP_INTERNAL_SERVER_ERROR);
//         }
//     }
// }


namespace App\Http\Controllers\Api\Webhooks;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessTelegramUpdate;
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
        // 1. Verify active Telegram connection.
        if (
            $channelConnection->channel !== 'telegram' ||
            !$channelConnection->is_active
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Inactive Telegram connection.',
            ], Response::HTTP_NOT_FOUND);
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
            ], Response::HTTP_FORBIDDEN);
        }

        // 3. Validate incoming update.
        $validated = $request->validate([
            'update_id' => ['required', 'integer'],
            'message' => ['nullable', 'array'],
        ]);

        $telegramMessage = $validated['message'] ?? null;

        if (!$telegramMessage) {
            return response()->json([
                'success' => true,
                'message' => 'Unsupported update ignored.',
            ]);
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
            return response()->json([
                'success' => true,
                'message' => 'Message ignored.',
            ]);
        }

        // 4. Store update and inbound message atomically.
        try {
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
                $inserted = DB::table('telegram_updates')
                    ->insertOrIgnore([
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

                // Prevent duplicate Telegram updates.
                if ($inserted === 0) {
                    return null;
                }

                $customerName = trim(
                    ($from['first_name'] ?? '') . ' ' .
                        ($from['last_name'] ?? '')
                );

                $conversation = AiConversation::firstOrCreate(
                    [
                        'channel_connection_id' => $channelConnection->id,
                        'external_chat_id' => (string) $chatId,
                    ],
                    [
                        'ai_agent_id' => $channelConnection->ai_agent_id,
                        'external_user_id' => (string) $userId,
                        'customer_name' => $customerName,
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
                    'customer_name' => $customerName,
                    'customer_username' => $from['username'] ?? null,
                    'last_message_at' => now(),
                ]);

                // Create inbound message.
                $inboundMessage = AiMessage::create([
                    'conversation_id' => $conversation->id,
                    'direction' => 'inbound',
                    'sender_type' => 'customer',
                    'message_type' => 'text',
                    'content' => trim($content),
                    'external_message_id' =>
                    $chatId . ':' .
                        ($telegramMessage['message_id'] ?? ''),
                    'status' => 'received',
                    'metadata' => [
                        'telegram_update_id' => $validated['update_id'],
                        'telegram_message_id' =>
                        $telegramMessage['message_id'] ?? null,
                        'telegram_user_id' => $userId,
                    ],
                ]);

                // Link Telegram update to its inbound message.
                DB::table('telegram_updates')
                    ->where(
                        'channel_connection_id',
                        $channelConnection->id
                    )
                    ->where('update_id', $validated['update_id'])
                    ->update([
                        'inbound_message_id' => $inboundMessage->id,
                        'status' => 'stored',
                        'updated_at' => now(),
                    ]);

                return [
                    'conversation_id' => $conversation->id,
                    'message_id' => $inboundMessage->id,
                ];
            });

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
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to store Telegram update.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        // 5. Dispatch stored message.
        try {
            ProcessTelegramUpdate::dispatch(
                (int) $channelConnection->id,
                (int) $validated['update_id'],
                (int) $stored['conversation_id'],
                (int) $stored['message_id'],
                (string) $chatId
            );

            Log::info('Telegram update queued successfully.', [
                'connection_id' => $channelConnection->id,
                'update_id' => $validated['update_id'],
                'conversation_id' => $stored['conversation_id'],
                'message_id' => $stored['message_id'],
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Telegram update queued successfully.',
            ]);
        } catch (Throwable $e) {
            DB::table('telegram_updates')
                ->where(
                    'channel_connection_id',
                    $channelConnection->id
                )
                ->where('update_id', $validated['update_id'])
                ->update([
                    'status' => 'failed',
                    'error_message' => 'Telegram queue dispatch failed.',
                    'updated_at' => now(),
                ]);

            AiMessage::whereKey($stored['message_id'])
                ->update([
                    'status' => 'failed',
                    'error_message' => 'Telegram queue dispatch failed.',
                ]);

            Log::error('Telegram queue dispatch failed.', [
                'connection_id' => $channelConnection->id,
                'update_id' => $validated['update_id'],
                'exception' => get_class($e),
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Telegram update stored but queue dispatch failed.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
