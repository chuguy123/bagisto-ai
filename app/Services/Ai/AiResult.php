<?php

namespace App\Services\Ai;

/**
 * One model reply plus what it cost.
 */
class AiResult
{
    /**
     * @param  array<string, mixed>|null  $data  Parsed reply when a schema was requested.
     * @param  float|null  $costUsd  Null when the model is missing from the pricing
     *                               table — unknown, which is not the same as free.
     */
    public function __construct(
        public readonly string $model,
        public readonly int $promptTokens,
        public readonly int $completionTokens,
        public readonly ?float $costUsd,
        public readonly ?array $data = null,
        public readonly ?string $text = null,
    ) {}
}
