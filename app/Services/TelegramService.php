<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TelegramService
{
    private string $apiUrl = 'https://api.telegram.org/bot';

    public function sendMessage(string $text, ?string $parseMode = 'Markdown'): bool
    {
        $token  = config('services.telegram.bot_token');
        $chatId = config('services.telegram.chat_id');

        if (! $token || ! $chatId) {
            return false;
        }

        try {
            $response = Http::timeout(10)->post("{$this->apiUrl}{$token}/sendMessage", [
                'chat_id'    => $chatId,
                'text'       => $text,
                'parse_mode' => $parseMode,
            ]);

            if (! $response->successful()) {
                Log::warning('Telegram API error: ' . $response->body());

                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('Telegram send failed: ' . $e->getMessage());

            return false;
        }
    }
}
