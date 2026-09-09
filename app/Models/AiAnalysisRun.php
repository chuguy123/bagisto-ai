<?php

namespace App\Models;

use App\Enums\AiAnalysisType;
use App\Enums\AiRunStatus;
use App\Enums\AiStopReason;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One execution of an analysis, and the ledger of what it cost.
 */
class AiAnalysisRun extends Model
{
    use HasFactory;

    protected $table = 'ai_analysis_runs';

    protected $fillable = [
        'type',
        'status',
        'scope',
        'model',
        'prompt_tokens',
        'completion_tokens',
        'cost_usd',
        'budget_usd',
        'items_total',
        'items_processed',
        'items_from_cache',
        'stop_reason',
        'error',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'type' => AiAnalysisType::class,
        'status' => AiRunStatus::class,
        'stop_reason' => AiStopReason::class,
        'scope' => 'array',
        'cost_usd' => 'decimal:6',
        'budget_usd' => 'decimal:6',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function insights(): HasMany
    {
        return $this->hasMany(AiProductInsight::class, 'run_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(AiReport::class, 'run_id');
    }

    public static function start(
        AiAnalysisType $type,
        ?array $scope = null,
        ?float $budgetUsd = null,
        int $itemsTotal = 0,
    ): self {
        return self::create([
            'type' => $type,
            'status' => AiRunStatus::Running,
            'scope' => $scope,
            'budget_usd' => $budgetUsd,
            'items_total' => $itemsTotal,
            'started_at' => now(),
        ]);
    }

    /**
     * Add one API call's usage to the running total.
     */
    public function recordUsage(int $promptTokens, int $completionTokens, float $costUsd): void
    {
        $this->increment('prompt_tokens', $promptTokens);
        $this->increment('completion_tokens', $completionTokens);
        $this->increment('cost_usd', $costUsd);
    }

    /**
     * True once the run has spent its allowance. A run without a budget is
     * unbounded, which is why the caller has to opt into that explicitly.
     */
    public function budgetExhausted(): bool
    {
        if ($this->budget_usd === null) {
            return false;
        }

        return (float) $this->cost_usd >= (float) $this->budget_usd;
    }

    /**
     * How many items the run never got to. Non-zero means the result is partial
     * and must not be presented as a complete picture of the catalogue.
     */
    public function itemsSkipped(): int
    {
        return max(0, $this->items_total - $this->items_processed - $this->items_from_cache);
    }

    public function finish(?AiStopReason $stopReason = null): void
    {
        $this->update([
            'status' => AiRunStatus::Done,
            'stop_reason' => $stopReason,
            'finished_at' => now(),
        ]);
    }

    public function fail(string $error): void
    {
        $this->update([
            'status' => AiRunStatus::Failed,
            'stop_reason' => AiStopReason::Error,
            'error' => $error,
            'finished_at' => now(),
        ]);
    }
}
