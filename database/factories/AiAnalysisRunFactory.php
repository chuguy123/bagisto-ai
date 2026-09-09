<?php

namespace Database\Factories;

use App\Enums\AiAnalysisType;
use App\Enums\AiRunStatus;
use App\Models\AiAnalysisRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiAnalysisRun>
 */
class AiAnalysisRunFactory extends Factory
{
    protected $model = AiAnalysisRun::class;

    public function definition(): array
    {
        return [
            'type' => AiAnalysisType::ProductQuality,
            'status' => AiRunStatus::Done,
            'model' => 'gpt-test',
            'items_total' => 10,
            'items_processed' => 10,
            'started_at' => now()->subMinute(),
            'finished_at' => now(),
        ];
    }

    public function running(): static
    {
        return $this->state(fn () => [
            'status' => AiRunStatus::Running,
            'finished_at' => null,
        ]);
    }

    public function withBudget(float $usd): static
    {
        return $this->state(fn () => ['budget_usd' => $usd]);
    }
}
