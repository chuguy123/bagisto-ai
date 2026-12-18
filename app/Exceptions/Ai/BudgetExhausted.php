<?php

namespace App\Exceptions\Ai;

use RuntimeException;

/**
 * Thrown instead of making a call the run can no longer afford.
 *
 * The caller catches this, records how many items were left untouched and
 * closes the run as partial — it is a normal outcome, not a crash.
 */
class BudgetExhausted extends RuntimeException
{
    public static function for(float $spent, float $budget): self
    {
        return new self(sprintf(
            'Run budget exhausted: spent $%s of $%s.',
            number_format($spent, 6),
            number_format($budget, 6)
        ));
    }
}
