<?php

namespace App\Services;

use App\Models\ChannelConnection;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class TelegramService
{
    /**
     * Send a text message to a Telegram chat.
     */
    public function sendMessage(
        ChannelConnection $channelConnection,
        string $chatId,
        string $message
    ): array {
        $botToken = $channelConnection->access_token;

        if (empty($botToken)) {
            throw new RuntimeException(
                'Telegram bot token is not configured.'
            );
        }

        if (trim($message) === '') {
            throw new RuntimeException(
                'Telegram message cannot be empty.'
            );
        }

        if (mb_strlen($message) > 4096) {
            throw new RuntimeException(
                'Telegram message exceeds 4096 characters.'
            );
        }

        $url = 'https://api.telegram.org/bot'
            . $botToken
            . '/sendMessage';

        $response = Http::acceptJson()
            ->timeout(20)
            ->post($url, [
                'chat_id' => $chatId,
                'text' => $message,
            ]);

        $result = $response->json();

        if (
            !$response->successful() ||
            !($result['ok'] ?? false)
        ) {
            throw new RuntimeException(
                $result['description']
                    ?? 'Telegram message delivery failed.'
            );
        }

        return $result['result'] ?? [];
    }
}
