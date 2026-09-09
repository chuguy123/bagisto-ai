<?php

namespace App\Models;

use App\Enums\AiAnalysisType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiReport extends Model
{
    use HasFactory;

    protected $table = 'ai_reports';

    protected $fillable = [
        'run_id',
        'type',
        'title',
        'body_markdown',
        'data',
    ];

    protected $casts = [
        'type' => AiAnalysisType::class,
        'data' => 'array',
    ];

    public function run(): BelongsTo
    {
        return $this->belongsTo(AiAnalysisRun::class, 'run_id');
    }
}
