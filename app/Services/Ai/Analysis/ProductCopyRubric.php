<?php

namespace App\Services\Ai\Analysis;

use App\Services\Ai\AiRequest;

/**
 * What we ask the model about one product's copy, and the shape of the answer.
 *
 * The rubric covers only what is judgeable from a single product in isolation.
 * Uniqueness is deliberately absent: see CopyDuplication for why it is measured
 * instead of asked.
 */
class ProductCopyRubric
{
    private const SYSTEM_PROMPT = <<<'TXT'
        You review e-commerce product copy for a store owner who wants to know
        what to fix. Grade strictly: a description that could describe any
        product in the category is poor, however polished it reads.

        Score each dimension 0-5:
        - informativeness: how many concrete, checkable facts it states
          (materials, dimensions, capacity, compatibility, what is included).
          Marketing adjectives are not facts.
        - completeness: whether a buyer could decide without leaving the page.
        - clarity: readable, ordered, free of filler and repetition.

        In "issues", name specific defects in this text, each actionable. Do not
        pad the list — an excellent description has no issues. Never invent facts
        about the product: if a detail is missing, say it is missing rather than
        supplying one.

        In "suggestion", rewrite the short description using ONLY information
        present in the input. Where a fact is missing, mark it as [specify:
        material] rather than inventing a plausible value.
        TXT;

    /**
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'informativeness' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 5],
                'completeness' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 5],
                'clarity' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 5],
                'issues' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                ],
                'suggestion' => ['type' => 'string'],
            ],
            'required' => ['informativeness', 'completeness', 'clarity', 'issues', 'suggestion'],
            'additionalProperties' => false,
        ];
    }

    /**
     * @param  array{name: ?string, short_description: ?string, description: ?string, category: ?string}  $product
     */
    public static function requestFor(array $product): AiRequest
    {
        $userPrompt = implode("\n", [
            'Category: '.($product['category'] ?? 'unknown'),
            'Name: '.($product['name'] ?? ''),
            'Short description: '.trim(strip_tags((string) ($product['short_description'] ?? ''))),
            'Description: '.trim(strip_tags((string) ($product['description'] ?? ''))),
        ]);

        return new AiRequest(
            systemPrompt: self::SYSTEM_PROMPT,
            userPrompt: $userPrompt,
            jsonSchema: self::schema(),
            schemaName: 'product_copy_review',
            maxOutputTokens: 600,
        );
    }
}
