<?php

namespace App\Services;

use App\Exceptions\TelegramDeliveryUnknownException;
use App\Models\ChannelConnection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class TelegramService
{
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

        try {
            $response = Http::acceptJson()
                ->connectTimeout(5)
                ->timeout(20)
                ->post($url, [
                    'chat_id' => $chatId,
                    'text' => $message,
                ]);
        } catch (ConnectionException $e) {
            throw new TelegramDeliveryUnknownException(
                'Telegram delivery outcome is unknown.',
                previous: $e
            );
        }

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

        $telegramMessage = $result['result'] ?? null;

        if (
            !is_array($telegramMessage) ||
            !isset($telegramMessage['message_id'])
        ) {
            throw new TelegramDeliveryUnknownException(
                'Telegram response did not contain a message ID.'
            );
        }

        return $telegramMessage;
    }
}
