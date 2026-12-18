<?php

namespace App\Services\Contracts;

use App\Services\Ai\AiRequest;
use App\Services\Ai\AiResult;

/**
 * One structured call to a language model.
 *
 * An interface so tests never reach the network and a run can be rehearsed
 * without spending anything — see App\Services\Ai\FakeAiAnalyst.
 */
interface AiAnalystInterface
{
    public function complete(AiRequest $request): AiResult;
}
