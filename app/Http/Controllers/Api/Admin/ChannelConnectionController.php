<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiAgent;
use App\Models\ChannelConnection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class ChannelConnectionController extends Controller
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
     * List Telegram connections.
     */
    public function index(Request $request)
    {
        $this->authorizeAdmin($request);

        $connections = ChannelConnection::query()
            ->with('agent:id,name,slug')
            ->where('channel', 'telegram')
            ->latest()
            ->paginate(15);

        // Never expose bot token or webhook secret.
        $connections->getCollection()->each(function ($connection) {
            $connection->makeHidden([
                'access_token',
                'webhook_secret',
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Telegram connections retrieved successfully.',
            'data' => $connections,
        ]);
    }

    /**
     * Verify Telegram bot and create connection.
     */
    public function store(Request $request)
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'ai_agent_id' => [
                'required',
                'integer',
                'exists:ai_agents,id',
            ],
            'name' => [
                'required',
                'string',
                'max:150',
            ],
            'bot_token' => [
                'required',
                'string',
                'max:500',
            ],
        ]);

        $agent = AiAgent::findOrFail($validated['ai_agent_id']);

        if (!$agent->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Please activate the AI Agent before connecting a bot.',
            ], 422);
        }

        try {
            // Verify the token directly with Telegram.
            $telegramResponse = Http::timeout(15)
                ->get(
                    'https://api.telegram.org/bot' .
                        $validated['bot_token'] .
                        '/getMe'
                );

            if (
                !$telegramResponse->successful() ||
                !$telegramResponse->json('ok')
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Telegram Bot Token is invalid or Telegram API is unavailable.',
                ], 422);
            }

            $bot = $telegramResponse->json('result');

            if (
                empty($bot['id']) ||
                empty($bot['username'])
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Telegram did not return valid bot information.',
                ], 422);
            }

            $botId = (string) $bot['id'];

            // A Telegram bot should not be connected to multiple agents.
            $existing = ChannelConnection::withTrashed()
                ->where('channel', 'telegram')
                ->where('external_account_id', $botId)
                ->first();

            if ($existing && $existing->ai_agent_id != $agent->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'This Telegram bot is already connected to another AI Agent.',
                ], 422);
            }

            $connection = $existing ?? new ChannelConnection();

            if ($connection->trashed()) {
                $connection->restore();
            }

            $connection->fill([
                'ai_agent_id' => $agent->id,
                'channel' => 'telegram',
                'name' => $validated['name'],
                'external_account_id' => $botId,
                'bot_username' => $bot['username'],
                'access_token' => $validated['bot_token'],
                'webhook_secret' => Str::random(64),
                'is_active' => true,
                'connected_at' => now(),
                'connected_by' => $request->user()->id,
            ]);

            $connection->save();

            return response()->json([
                'success' => true,
                'message' => 'Telegram bot connected successfully.',
                'data' => $connection->fresh()
                    ->load('agent:id,name,slug')
                    ->makeHidden([
                        'access_token',
                        'webhook_secret',
                    ]),
            ], 201);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Unable to connect to Telegram. Please try again.',
            ], 500);
        }
    }

    /**
     * Show one connection.
     */
    public function show(Request $request, ChannelConnection $channelConnection)
    {
        $this->authorizeAdmin($request);

        abort_unless(
            $channelConnection->channel === 'telegram',
            404
        );

        return response()->json([
            'success' => true,
            'data' => $channelConnection
                ->load('agent:id,name,slug')
                ->makeHidden([
                    'access_token',
                    'webhook_secret',
                ]),
        ]);
    }

    /**
     * Enable or disable a connection.
     */
    public function toggleStatus(
        Request $request,
        ChannelConnection $channelConnection
    ) {
        $this->authorizeAdmin($request);

        abort_unless(
            $channelConnection->channel === 'telegram',
            404
        );

        $channelConnection->update([
            'is_active' => !$channelConnection->is_active,
        ]);

        return response()->json([
            'success' => true,
            'message' => $channelConnection->is_active
                ? 'Telegram connection activated.'
                : 'Telegram connection deactivated.',
            'data' => $channelConnection->fresh()
                ->makeHidden([
                    'access_token',
                    'webhook_secret',
                ]),
        ]);
    }

    /**
     * Disconnect Telegram bot.
     */
    public function destroy(
        Request $request,
        ChannelConnection $channelConnection
    ) {
        $this->authorizeAdmin($request);

        abort_unless(
            $channelConnection->channel === 'telegram',
            404
        );

        $channelConnection->delete();

        return response()->json([
            'success' => true,
            'message' => 'Telegram bot disconnected successfully.',
        ]);
    }
}
