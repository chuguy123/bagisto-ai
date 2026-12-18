<?php

namespace App\Services\Ai;

/**
 * What we ask the model, including the shape the answer must take.
 */
class AiRequest
{
    /**
     * @param  array<string, mixed>|null  $jsonSchema  JSON Schema the reply must satisfy.
     *                                                 Null asks for free text, which we only
     *                                                 use for the human-readable summary.
     */
    public function __construct(
        public readonly string $systemPrompt,
        public readonly string $userPrompt,
        public readonly ?array $jsonSchema = null,
        public readonly string $schemaName = 'analysis',
        public readonly ?string $model = null,
        public readonly int $maxOutputTokens = 800,
        // Zero by default: a re-run on unchanged input should give the same
        // answer, otherwise an improved prompt is indistinguishable from luck.
        public readonly float $temperature = 0.0,
    ) {}

    public function resolveModel(): string
    {
        return $this->model ?? config('ai.model');
    }
}
