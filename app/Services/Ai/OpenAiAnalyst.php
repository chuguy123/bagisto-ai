<?php

namespace App\Services\Ai;

use App\Services\Contracts\AiAnalystInterface;
use JsonException;
use OpenAI\Client;
use RuntimeException;

/**
 * The real thing: one chat completion, answer constrained by JSON Schema.
 *
 * Structured outputs rather than parsing prose — a rubric score dug out of free
 * text with a regex breaks the first time the model rephrases itself.
 */
class OpenAiAnalyst implements AiAnalystInterface
{
    private ?Client $client = null;

    public function __construct(private readonly OpenAiClientFactory $factory) {}

    public function complete(AiRequest $request): AiResult
    {
        $model = $request->resolveModel();

        $payload = [
            'model' => $model,
            'temperature' => $request->temperature,
            'max_completion_tokens' => $request->maxOutputTokens,
            'messages' => [
                ['role' => 'system', 'content' => $request->systemPrompt],
                ['role' => 'user', 'content' => $request->userPrompt],
            ],
        ];

        if ($request->jsonSchema !== null) {
            $payload['response_format'] = [
                'type' => 'json_schema',
                'json_schema' => [
                    'name' => $request->schemaName,
                    // strict makes the provider enforce the schema instead of
                    // us hoping the model followed it.
                    'strict' => true,
                    'schema' => $request->jsonSchema,
                ],
            ];
        }

        $response = $this->client()->chat()->create($payload);

        $content = $response->choices[0]->message->content ?? '';
        $finishReason = $response->choices[0]->finishReason ?? null;

        // A reply cut off by the token limit is truncated JSON. Decoding it
        // would fail confusingly; say what actually happened.
        if ($finishReason === 'length') {
            throw new RuntimeException(
                "Model '{$model}' hit max_completion_tokens ({$request->maxOutputTokens}) "
                .'and returned a truncated answer. Raise the limit or shorten the input.'
            );
        }

        return new AiResult(
            model: $model,
            promptTokens: $response->usage->promptTokens,
            completionTokens: $response->usage->completionTokens ?? 0,
            costUsd: UsageCost::forTokens(
                $model,
                $response->usage->promptTokens,
                $response->usage->completionTokens ?? 0
            ),
            data: $request->jsonSchema !== null ? $this->decode($content, $model) : null,
            text: $request->jsonSchema === null ? $content : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(string $content, string $model): array
    {
        try {
            return json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException(
                "Model '{$model}' returned unparseable JSON despite a strict schema: ".$e->getMessage()
            );
        }
    }

    private function client(): Client
    {
        return $this->client ??= $this->factory->make();
    }
}
