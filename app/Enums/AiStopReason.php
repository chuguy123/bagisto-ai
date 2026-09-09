<?php

namespace App\Enums;

/**
 * Why a run stopped before processing everything.
 *
 * Recorded so a partial run is visibly partial. A run that quietly analysed
 * 200 of 1000 products reads as "the catalogue is fine" — which is a lie.
 */
enum AiStopReason: string
{
    case BudgetExhausted = 'budget_exhausted';
    case LimitReached = 'limit_reached';
    case Error = 'error';
}
