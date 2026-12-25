<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\AiConversation;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Jobs\ProcessTelegramUpdate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Contracts\Cache\LockTimeoutException;
use App\Jobs\SendHumanTelegramReply;
use App\Models\TelegramOutboundMessage;
use Illuminate\Support\Str;

class AdminConversationController extends Controller
{
    private function authorizeAdmin(Request $request): void
    {
        abort_unless(
            $request->user()?->hasRole('admin'),
            403,
            'Admin access only.'
        );
    }

    /**
     * Conversation list with search and filters.
     */
    public function index(Request $request)
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'channel' => [
                'nullable',
                Rule::in(['telegram', 'viber', 'website']),
            ],
            'status' => [
                'nullable',
                Rule::in(['open', 'pending', 'resolved']),
            ],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = AiConversation::query()
            ->select([
                'id',
                'ai_agent_id',
                'channel_connection_id',
                'customer_id',
                'external_chat_id',
                'external_user_id',
                'customer_name',
                'customer_username',
                'status',
                'last_message_at',
                'order_id',
                'created_at',
                'updated_at',
            ])
            ->with([
                'agent:id,name',
                'channelConnection:id,channel,name',
            ])
            ->withCount('messages')
            ->with([
                'messages' => function ($query) {
                    $query->latest('id')
                        ->limit(1)
                        ->select([
                            'id',
                            'conversation_id',
                            'direction',
                            'sender_type',
                            'content',
                            'status',
                            'created_at',
                        ]);
                },
            ]);

        if (!empty($validated['search'])) {
            $search = trim($validated['search']);

            $query->where(function ($q) use ($search) {
                $q->where('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_username', 'like', "%{$search}%")
                    ->orWhere('external_chat_id', 'like', "%{$search}%")
                    ->orWhere('external_user_id', 'like', "%{$search}%")
                    ->orWhereHas('messages', function ($messageQuery) use ($search) {
                        $messageQuery->where(
                            'content',
                            'like',
                            "%{$search}%"
                        );
                    });
            });
        }

        if (!empty($validated['channel'])) {
            $channel = $validated['channel'];

            $query->whereHas('channelConnection', function ($q) use ($channel) {
                $q->where('channel', $channel);
            });
        }

        if (!empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        $conversations = $query
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate($validated['per_page'] ?? 15);

        return response()->json([
            'success' => true,
            'data' => $conversations,
        ]);
    }

    /**
     * Conversation detail and chat history.
     */
    public function show(Request $request, AiConversation $conversation)
    {
        $this->authorizeAdmin($request);

        $conversation->load([
            'agent:id,name',
            'channelConnection:id,channel,name',
            'order:id,order_number,status,total_amount,payment_status',
        ]);

        $messages = $conversation->messages()
            ->orderBy('id')
            ->paginate(50);

        return response()->json([
            'success' => true,
            'data' => [
                'conversation' => $conversation,
                'messages' => $messages,
            ],
        ]);
    }

    /**
     * Update conversation status.
     */
    public function updateStatus(
        Request $request,
        AiConversation $conversation
    ) {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'status' => [
                'required',
                Rule::in(['open', 'pending', 'resolved']),
            ],
        ]);

        $oldStatus = $conversation->status;
        $newStatus = $validated['status'];

        if ($oldStatus === $newStatus) {
            return response()->json([
                'success' => true,
                'message' => 'Conversation status is unchanged.',
                'data' => $conversation,
            ]);
        }

        $conversation->update([
            'status' => $newStatus,
        ]);

        ActivityLog::create([
            'user_id' => $request->user()->id,
            'event' => 'conversation.status_updated',
            'subject_type' => AiConversation::class,
            'subject_id' => $conversation->id,
            'description' => "Conversation #{$conversation->id} status changed from {$oldStatus} to {$newStatus}.",
            'properties' => [
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Conversation status updated successfully.',
            'data' => $conversation->fresh(),
        ]);
    }
    /**
     * Pause AI for a conversation.
     */
    public function pauseAi(Request $request, AiConversation $conversation)
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $result = Cache::lock(
                "telegram-conversation:{$conversation->id}",
                35
            )->block(5, function () use (
                $request,
                $conversation,
                $validated
            ) {
                return DB::transaction(function () use (
                    $request,
                    $conversation,
                    $validated
                ) {
                    $lockedConversation = AiConversation::query()
                        ->lockForUpdate()
                        ->findOrFail($conversation->id);

                    if ($lockedConversation->isAiPaused()) {
                        return [
                            'changed' => false,
                            'conversation' => $lockedConversation,
                        ];
                    }

                    $lockedConversation->update([
                        'ai_paused_at' => now(),
                        'ai_paused_by' => $request->user()->id,
                        'ai_pause_reason' => $validated['reason'] ?? null,
                    ]);

                    ActivityLog::create([
                        'user_id' => $request->user()->id,
                        'event' => 'conversation.ai_paused',
                        'subject_type' => AiConversation::class,
                        'subject_id' => $lockedConversation->id,
                        'description' => "AI paused for conversation #{$lockedConversation->id}.",
                        'properties' => [
                            'reason' => $validated['reason'] ?? null,
                        ],
                        'ip_address' => $request->ip(),
                        'user_agent' => $request->userAgent(),
                    ]);

                    return [
                        'changed' => true,
                        'conversation' => $lockedConversation->fresh(),
                    ];
                });
            });
        } catch (LockTimeoutException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Conversation is busy. Please try again.',
            ], 409);
        }

        return response()->json([
            'success' => true,
            'message' => $result['changed']
                ? 'AI paused successfully.'
                : 'AI is already paused.',
            'data' => $result['conversation'],
        ]);
    }

    /**
     * Resume AI and re-dispatch messages received while paused.
     */
    public function resumeAi(Request $request, AiConversation $conversation)
    {
        $this->authorizeAdmin($request);

        try {
            $result = Cache::lock(
                "telegram-conversation:{$conversation->id}",
                35
            )->block(5, function () use ($request, $conversation) {
                return DB::transaction(function () use (
                    $request,
                    $conversation
                ) {
                    $lockedConversation = AiConversation::query()
                        ->lockForUpdate()
                        ->findOrFail($conversation->id);

                    if (!$lockedConversation->isAiPaused()) {
                        return [
                            'changed' => false,
                            'updates' => collect(),
                        ];
                    }

                    $lockedConversation->update([
                        'ai_paused_at' => null,
                        'ai_paused_by' => null,
                        'ai_pause_reason' => null,
                    ]);

                    ActivityLog::create([
                        'user_id' => $request->user()->id,
                        'event' => 'conversation.ai_resumed',
                        'subject_type' => AiConversation::class,
                        'subject_id' => $lockedConversation->id,
                        'description' => "AI resumed for conversation #{$lockedConversation->id}.",
                        'properties' => [],
                        'ip_address' => $request->ip(),
                        'user_agent' => $request->userAgent(),
                    ]);

                    // Find inbound updates that arrived while AI was paused.
                    $updates = DB::table('telegram_updates as tu')
                        ->join(
                            'ai_messages as am',
                            'am.id',
                            '=',
                            'tu.inbound_message_id'
                        )
                        ->where(
                            'am.conversation_id',
                            $lockedConversation->id
                        )
                        ->where('tu.status', 'paused')
                        ->whereNotNull('tu.inbound_message_id')
                        ->select([
                            'tu.id',
                            'tu.channel_connection_id',
                            'tu.update_id',
                            'tu.inbound_message_id',
                        ])
                        ->orderBy('tu.id')
                        ->get();

                    // Change status before dispatching to avoid duplicate resume dispatch.
                    foreach ($updates as $update) {
                        DB::table('telegram_updates')
                            ->where('id', $update->id)
                            ->where('status', 'paused')
                            ->update([
                                'status' => 'stored',
                                'updated_at' => now(),
                            ]);
                    }

                    return [
                        'changed' => true,
                        'updates' => $updates,
                    ];
                });
            });
        } catch (LockTimeoutException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Conversation is busy. Please try again.',
            ], 409);
        }

        if (!$result['changed']) {
            return response()->json([
                'success' => true,
                'message' => 'AI is already active.',
                'data' => [
                    'dispatched' => 0,
                ],
            ]);
        }

        $dispatched = 0;
        $failed = 0;

        // Dispatch only after releasing the conversation lock.
        foreach ($result['updates'] as $update) {
            try {
                ProcessTelegramUpdate::dispatch(
                    (int) $update->channel_connection_id,
                    (int) $update->update_id,
                    (int) $conversation->id,
                    (int) $update->inbound_message_id,
                    (string) $conversation->external_chat_id
                )->onQueue('telegram');

                $dispatched++;
            } catch (\Throwable $e) {
                DB::table('telegram_updates')
                    ->where('id', $update->id)
                    ->update([
                        'status' => 'failed',
                        'error_message' => 'Queue dispatch failed: ' . $e->getMessage(),
                        'updated_at' => now(),
                    ]);

                Log::error('Failed to resume paused Telegram update.', [
                    'telegram_update_id' => $update->update_id,
                    'conversation_id' => $conversation->id,
                    'error' => $e->getMessage(),
                ]);

                $failed++;
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'AI resumed successfully.',
            'data' => [
                'dispatched' => $dispatched,
                'failed' => $failed,
            ],
        ]);
    }

    /**
     * Send a human reply to a Telegram customer.
     * AI is automatically paused before the reply is queued.
     */
    public function reply(Request $request, AiConversation $conversation)
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'message' => [
                'required',
                'string',
                'max:4096',
                'not_regex:/^\s*$/u',
            ],
            'idempotency_key' => [
                'required',
                'string',
                'min:16',
                'max:100',
            ],
        ]);

        try {
            $result = Cache::lock(
                "telegram-conversation:{$conversation->id}",
                35
            )->block(5, function () use (
                $request,
                $conversation,
                $validated
            ) {
                return DB::transaction(function () use (
                    $request,
                    $conversation,
                    $validated
                ) {
                    $lockedConversation = AiConversation::with(
                        'channelConnection'
                    )
                        ->lockForUpdate()
                        ->findOrFail($conversation->id);

                    $connection = $lockedConversation->channelConnection;

                    if (
                        !$connection ||
                        $connection->channel !== 'telegram'
                    ) {
                        return [
                            'error' => 'This conversation is not connected to Telegram.',
                            'status' => 422,
                        ];
                    }

                    $key = $validated['idempotency_key'];

                    // An idempotency key must always refer to the same request.
                    $existing = TelegramOutboundMessage::where(
                        'idempotency_key',
                        $key
                    )->first();

                    if ($existing) {
                        if (
                            (int) $existing->conversation_id !==
                            (int) $lockedConversation->id ||
                            $existing->content !== $validated['message']
                        ) {
                            return [
                                'error' => 'Idempotency key was already used for a different message.',
                                'status' => 409,
                            ];
                        }

                        return [
                            'outbound' => $existing,
                            'created' => false,
                        ];
                    }

                    // Automatically hand over the conversation to a human.
                    if (!$lockedConversation->isAiPaused()) {
                        $lockedConversation->update([
                            'ai_paused_at' => now(),
                            'ai_paused_by' => $request->user()->id,
                            'ai_pause_reason' => 'Human agent is replying.',
                        ]);

                        ActivityLog::create([
                            'user_id' => $request->user()->id,
                            'event' => 'conversation.ai_paused',
                            'subject_type' => AiConversation::class,
                            'subject_id' => $lockedConversation->id,
                            'description' => "AI automatically paused for human reply in conversation #{$lockedConversation->id}.",
                            'properties' => [
                                'reason' => 'Human agent is replying.',
                            ],
                            'ip_address' => $request->ip(),
                            'user_agent' => $request->userAgent(),
                        ]);
                    }

                    $outbound = TelegramOutboundMessage::create([
                        'channel_connection_id' => $connection->id,
                        'telegram_update_id' => null,
                        'conversation_id' => $lockedConversation->id,
                        'inbound_message_id' => null,
                        'chat_id' => $lockedConversation->external_chat_id,
                        'content' => $validated['message'],
                        'status' => 'pending',
                        'attempts' => 0,
                        'created_by_user_id' => $request->user()->id,
                        'idempotency_key' => $key,
                    ]);

                    ActivityLog::create([
                        'user_id' => $request->user()->id,
                        'event' => 'conversation.human_reply_queued',
                        'subject_type' => TelegramOutboundMessage::class,
                        'subject_id' => $outbound->id,
                        'description' => "Human reply queued for conversation #{$lockedConversation->id}.",
                        'properties' => [
                            'conversation_id' => $lockedConversation->id,
                            'outbound_message_id' => $outbound->id,
                        ],
                        'ip_address' => $request->ip(),
                        'user_agent' => $request->userAgent(),
                    ]);

                    return [
                        'outbound' => $outbound,
                        'created' => true,
                    ];
                });
            });
        } catch (LockTimeoutException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Conversation is busy. Please try again.',
            ], 409);
        }

        if (isset($result['error'])) {
            return response()->json([
                'success' => false,
                'message' => $result['error'],
            ], $result['status']);
        }

        $outbound = $result['outbound'];

        // Do not enqueue terminal or already-running deliveries.
        if ($outbound->status === 'pending') {
            try {
                SendHumanTelegramReply::dispatch($outbound->id)
                    ->onQueue('telegram');
            } catch (\Throwable $e) {
                TelegramOutboundMessage::whereKey($outbound->id)
                    ->where('status', 'pending')
                    ->update([
                        'status' => 'failed',
                        'last_error' => mb_substr($e->getMessage(), 0, 5000),
                        'updated_at' => now(),
                    ]);

                Log::error('Failed to queue human Telegram reply.', [
                    'outbound_message_id' => $outbound->id,
                    'error' => $e->getMessage(),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Reply could not be queued.',
                ], 503);
            }
        }

        return response()->json([
            'success' => true,
            'message' => $result['created']
                ? 'Human reply queued successfully.'
                : 'This idempotent request already exists.',
            'data' => [
                'outbound_message_id' => $outbound->id,
                'conversation_id' => $outbound->conversation_id,
                'status' => $outbound->status,
                'ai_paused' => true,
                'idempotency_key' => $outbound->idempotency_key,
            ],
        ], 202);
    }
}
