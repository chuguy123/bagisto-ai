<?php

namespace App\Services\Ai;

/**
 * Turns token counts into dollars using our copy of the provider's price list.
 */
class UsageCost
{
    /**
     * Cost in USD, or null when the model is not in the price table.
     *
     * Null rather than 0.0 on purpose: an unpriced model must not quietly
     * report as free, or the budget guard would let it run forever.
     */
    public static function forTokens(string $model, int $promptTokens, int $completionTokens): ?float
    {
        $pricing = config('ai.pricing.'.$model);

        if (! is_array($pricing)) {
            return null;
        }

        $perMillion = fn (float $rate, int $tokens) => $rate * $tokens / 1_000_000;

        return round(
            $perMillion((float) $pricing['input'], $promptTokens)
            + $perMillion((float) $pricing['output'], $completionTokens),
            6
        );
    }

    /**
     * Human-readable cost. Very small amounts round to $0.000000, which reads as
     * free — say "under a hundredth of a cent" instead.
     */
    public static function format(?float $usd): string
    {
        if ($usd === null) {
            return 'unknown (model not in config/ai.php pricing table)';
        }

        if ($usd > 0 && $usd < 0.0001) {
            return '<$0.0001';
        }

        return '$'.number_format($usd, 6);
    }
}
