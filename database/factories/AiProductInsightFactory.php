<?php

namespace Database\Factories;

use App\Models\AiAnalysisRun;
use App\Models\AiProductInsight;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiProductInsight>
 */
class AiProductInsightFactory extends Factory
{
    protected $model = AiProductInsight::class;

    public function definition(): array
    {
        return [
            'run_id' => AiAnalysisRun::factory(),
            'content_hash' => hash('sha256', $this->faker->unique()->sentence()),
            'scores' => ['uniqueness' => 3, 'informativeness' => 4, 'completeness' => 2],
            'issues' => ['Description repeats the product name'],
            'suggestion' => 'A rewritten description.',
            'model' => 'gpt-test',
            'prompt_tokens' => 120,
            'completion_tokens' => 80,
            'cost_usd' => 0.0004,
        ];
    }
}
