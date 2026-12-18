<?php

namespace App\Services\Ai;

use OpenAI;
use OpenAI\Client;
use RuntimeException;

/**
 * Builds the OpenAI client from our own config namespace.
 *
 * Not the openai-php facade: that reads config('openai.api_key'), which
 * Webkul\MagicAI rewrites at runtime from the Bagisto admin settings. Passing
 * the key explicitly keeps our calls independent of whatever else ran first.
 */
class OpenAiClientFactory
{
    public function make(): Client
    {
        $apiKey = config('ai.api_key');

        if (blank($apiKey)) {
            throw new RuntimeException(
                'No OpenAI API key configured. Set OPENAI_API_KEY in .env '
                .'(the Magic AI field in the Bagisto admin panel is a different feature).'
            );
        }

        return OpenAI::factory()
            ->withApiKey($apiKey)
            ->withOrganization(config('ai.organization') ?: null)
            ->withProject(config('ai.project') ?: null)
            ->withHttpClient(new \GuzzleHttp\Client(['timeout' => config('ai.request_timeout', 30)]))
            ->make();
    }
}
