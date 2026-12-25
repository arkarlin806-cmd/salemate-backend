<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\AiConversation;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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
}
