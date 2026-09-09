<?php

namespace App\Enums;

enum AiAnalysisType: string
{
    /** Judges product copy — the only type that actually needs a language model. */
    case ProductQuality = 'product_quality';

    /** Prices against the distribution of their category. Pure statistics. */
    case PriceAnomaly = 'price_anomaly';

    /** Bestsellers, frequency, trends. Pure SQL. */
    case SalesTrends = 'sales_trends';

    /** Turns the findings of the other three into a readable report. */
    case Summary = 'summary';

    /**
     * Whether a run of this type spends money on the API.
     *
     * Statistical types are free, so the budget guard must not block them and
     * the cost columns stay at zero for their runs.
     */
    public function usesModel(): bool
    {
        return match ($this) {
            self::ProductQuality, self::Summary => true,
            self::PriceAnomaly, self::SalesTrends => false,
        };
    }
}
