<?php

namespace App\Services;

use App\Services\Contracts\TelegramServiceInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class TelegramService implements TelegramServiceInterface
{
    private const API_URL = 'https://api.telegram.org/bot';

    private readonly string $token;

    private readonly string $chatId;

    public function __construct()
    {
        $this->token = config('services.telegram.bot_token', '');
        $this->chatId = config('services.telegram.chat_id', '');
    }

    public function isConfigured(): bool
    {
        return $this->token !== '' && $this->chatId !== '';
    }

    /**
     * Send an HTML-formatted message to the configured chat.
     *
     * Uses HTML parse mode — safer than MarkdownV2 (no need to escape special chars).
     *
     * @throws RuntimeException|ConnectionException when the Telegram API returns an error
     */
    public function send(string $text): void
    {
        if (! $this->isConfigured()) {
            Log::debug('Telegram not configured, skipping message.');

            return;
        }

        $response = Http::timeout(10)->post(self::API_URL.$this->token.'/sendMessage', [
            'chat_id' => $this->chatId,
            'text' => $text,
            'parse_mode' => 'HTML',
        ]);

        if (! $response->successful()) {
            $error = $response->json('description', $response->body());
            Log::warning("Telegram API error: {$error}");
            throw new RuntimeException("Telegram API error: {$error}");
        }
    }
}
