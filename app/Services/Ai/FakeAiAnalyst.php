<?php

namespace App\Services\Ai;

use App\Services\Contracts\AiAnalystInterface;

/**
 * Canned replies, no network, no spend.
 *
 * Used by the test suite and by `--fake` runs, so a pipeline can be rehearsed
 * end to end before any real money is involved.
 */
class FakeAiAnalyst implements AiAnalystInterface
{
    /** @var list<AiRequest> */
    public array $requests = [];

    /**
     * @param  list<AiResult>  $replies  Consumed in order; the last one repeats
     *                                   once exhausted, so a caller looping over
     *                                   many products needs only one reply.
     */
    public function __construct(private array $replies = []) {}

    public static function returning(array $data, float $costUsd = 0.001): self
    {
        return new self([new AiResult(
            model: 'fake-model',
            promptTokens: 100,
            completionTokens: 50,
            costUsd: $costUsd,
            data: $data,
        )]);
    }

    public function complete(AiRequest $request): AiResult
    {
        $this->requests[] = $request;

        if ($this->replies === []) {
            return new AiResult('fake-model', 0, 0, 0.0, data: []);
        }

        return count($this->replies) > 1
            ? array_shift($this->replies)
            : $this->replies[0];
    }
}
