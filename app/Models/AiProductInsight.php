<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Webkul\Product\Models\Product;

/**
 * What the model said about one product's copy, keyed by the copy it saw.
 */
class AiProductInsight extends Model
{
    use HasFactory;

    protected $table = 'ai_product_insights';

    protected $fillable = [
        'run_id',
        'product_id',
        'content_hash',
        'scores',
        'issues',
        'suggestion',
        'model',
        'prompt_tokens',
        'completion_tokens',
        'cost_usd',
    ];

    protected $casts = [
        'scores' => 'array',
        'issues' => 'array',
        'cost_usd' => 'decimal:6',
    ];

    public function run(): BelongsTo
    {
        return $this->belongsTo(AiAnalysisRun::class, 'run_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /**
     * Fingerprint of the copy an analysis applies to.
     *
     * Must be computed the same way when storing and when looking up, so it
     * lives here rather than at each call site. Nulls are normalised to empty
     * strings: a product whose description goes from NULL to '' has not changed
     * in any way the model would notice.
     */
    public static function hashContent(?string $name, ?string $shortDescription, ?string $description): string
    {
        return hash('sha256', implode("\0", [
            trim((string) $name),
            trim((string) $shortDescription),
            trim((string) $description),
        ]));
    }

    /**
     * A previous analysis of this exact copy, if we already paid for one.
     */
    public static function cachedFor(int $productId, string $contentHash): ?self
    {
        return self::where('product_id', $productId)
            ->where('content_hash', $contentHash)
            ->first();
    }
}
