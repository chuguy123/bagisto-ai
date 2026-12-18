<?php

namespace Database\Factories;

use App\Enums\AiAnalysisType;
use App\Models\AiAnalysisRun;
use App\Models\AiReport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiReport>
 */
class AiReportFactory extends Factory
{
    protected $model = AiReport::class;

    public function definition(): array
    {
        return [
            'run_id' => AiAnalysisRun::factory(),
            'type' => AiAnalysisType::Summary,
            'title' => 'Catalogue quality report',
            'body_markdown' => "# Catalogue quality\n\nNothing alarming.",
            'data' => ['products_analysed' => 10],
        ];
    }
}
