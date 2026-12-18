<?php

namespace App\Exceptions\Ai;

use RuntimeException;

/**
 * A budgeted run asked for a model with no entry in the pricing table.
 *
 * Refusing is the only safe answer: the cost of every call would be unknown, so
 * the budget could never be enforced and the run would spend without limit.
 */
class UnpricedModel extends RuntimeException
{
    public static function for(string $model): self
    {
        return new self(
            "Model '{$model}' has no entry in config/ai.php pricing, so its spend cannot be "
            .'capped. Add its input/output rates, or run without a budget deliberately.'
        );
    }
}
