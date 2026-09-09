<?php

namespace App\Services\Ai\Analysis;

/**
 * How much of a product's copy is shared with the rest of the catalogue.
 *
 * This is the "uniqueness" criterion from the plan, and it is computed here
 * rather than asked of the model: the model sees one product at a time and has
 * no way to know whether the other 999 descriptions say the same thing. Asking
 * it anyway would produce a confident number with nothing behind it.
 *
 * Cost is linear in total text. We count, for each product, the share of its
 * word-shingles that also occur in some other product — no pairwise comparison,
 * so a catalogue ten times larger costs ten times more, not a hundred.
 */
class CopyDuplication
{
    /** Words per shingle. Five is long enough that ordinary phrases collide rarely. */
    private const SHINGLE_SIZE = 5;

    /** @var array<int, float> product_id => share of shingles seen elsewhere, 0..1 */
    private array $sharedRatio = [];

    /** @var array<int, list<int>> product_id => other products with identical copy */
    private array $exactDuplicates = [];

    /**
     * @param  array<int, array{name: ?string, short_description: ?string, description: ?string}>  $catalogue
     */
    public function __construct(array $catalogue)
    {
        $this->index($catalogue);
    }

    /**
     * 0..5, where 5 means the copy is unlike anything else in the catalogue.
     */
    public function uniquenessScore(int $productId): int
    {
        $shared = $this->sharedRatio[$productId] ?? 0.0;

        return (int) round((1 - $shared) * 5);
    }

    public function sharedRatio(int $productId): float
    {
        return round($this->sharedRatio[$productId] ?? 0.0, 3);
    }

    /**
     * @return list<int>
     */
    public function exactDuplicatesOf(int $productId): array
    {
        return $this->exactDuplicates[$productId] ?? [];
    }

    /**
     * @param  array<int, array{name: ?string, short_description: ?string, description: ?string}>  $catalogue
     */
    private function index(array $catalogue): void
    {
        /** @var array<string, int> $documentFrequency shingle => how many products contain it */
        $documentFrequency = [];
        /** @var array<int, list<string>> $shinglesOf */
        $shinglesOf = [];
        /** @var array<string, list<int>> $byExactText */
        $byExactText = [];

        foreach ($catalogue as $productId => $copy) {
            $text = $this->normalise($copy);

            if ($text !== '') {
                $byExactText[hash('sha256', $text)][] = $productId;
            }

            $shingles = $this->shingles($text);
            $shinglesOf[$productId] = $shingles;

            // Count each shingle once per product, or a description that repeats
            // itself would look like it matched the whole catalogue.
            foreach (array_unique($shingles) as $shingle) {
                $documentFrequency[$shingle] = ($documentFrequency[$shingle] ?? 0) + 1;
            }
        }

        foreach ($shinglesOf as $productId => $shingles) {
            $unique = array_unique($shingles);

            if ($unique === []) {
                // No text at all. Not "unique" — there is nothing to be unique.
                $this->sharedRatio[$productId] = 1.0;

                continue;
            }

            $shared = 0;
            foreach ($unique as $shingle) {
                if (($documentFrequency[$shingle] ?? 0) > 1) {
                    $shared++;
                }
            }

            $this->sharedRatio[$productId] = $shared / count($unique);
        }

        foreach ($byExactText as $productIds) {
            if (count($productIds) < 2) {
                continue;
            }

            foreach ($productIds as $productId) {
                $this->exactDuplicates[$productId] = array_values(
                    array_diff($productIds, [$productId])
                );
            }
        }
    }

    /**
     * The product's own name is stripped out before comparing.
     *
     * Otherwise a template filled in with a different name each time would look
     * unique, when a template is exactly what we are trying to find.
     *
     * @param  array{name: ?string, short_description: ?string, description: ?string}  $copy
     */
    private function normalise(array $copy): string
    {
        $text = strip_tags((string) ($copy['short_description'] ?? '').' '.($copy['description'] ?? ''));
        $text = mb_strtolower(html_entity_decode($text));

        // Word boundaries, and only for names long enough to be worth removing.
        // A plain str_replace of a short name ("A", "Air") strips those letters
        // out of the middle of unrelated words and shreds the text being compared.
        $name = mb_strtolower(trim((string) ($copy['name'] ?? '')));
        if (mb_strlen($name) >= 3) {
            $text = preg_replace('/\b'.preg_quote($name, '/').'\b/u', ' ', $text) ?? $text;
        }

        $text = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text) ?? '';

        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    /**
     * @return list<string>
     */
    private function shingles(string $text): array
    {
        $words = $text === '' ? [] : explode(' ', $text);

        if (count($words) < self::SHINGLE_SIZE) {
            // Too short to shingle, but still comparable as a whole.
            return $words === [] ? [] : [implode(' ', $words)];
        }

        $shingles = [];
        for ($i = 0; $i + self::SHINGLE_SIZE <= count($words); $i++) {
            $shingles[] = implode(' ', array_slice($words, $i, self::SHINGLE_SIZE));
        }

        return $shingles;
    }
}
