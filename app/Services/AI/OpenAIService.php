<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class OpenAIService
{
    public function chat(
        string $systemPrompt,
        string $userMessage
    ): string {
        $apiKey = config('services.groq.api_key');

        if (empty($apiKey)) {
            throw new RuntimeException(
                'Groq API key is not configured.'
            );
        }

        $response = Http::withToken($apiKey)
            ->acceptJson()
            ->timeout((int) config('services.groq.timeout', 60))
            ->post(
                rtrim(config('services.groq.base_url'), '/') . '/chat/completions',
                [
                    'model' => config(
                        'services.groq.model',
                        'openai/gpt-oss-120b'
                    ),
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => $systemPrompt,
                        ],
                        [
                            'role' => 'user',
                            'content' => $userMessage,
                        ],
                    ],
                    'temperature' => 0.4,
                    'max_tokens' => 1000,
                ]
            );

        if ($response->failed()) {
            $error = $response->json('error.message')
                ?? 'Groq API request failed.';

            throw new RuntimeException($error);
        }

        $content = $response->json(
            'choices.0.message.content'
        );

        if (! is_string($content) || trim($content) === '') {
            throw new RuntimeException(
                'Groq returned an empty response.'
            );
        }

        return trim($content);
    }
}
