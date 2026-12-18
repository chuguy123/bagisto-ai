<?php

use App\Services\Ai\Analysis\CopyDuplication;

it('scores copy that only differs by the product name as not unique', function () {
    // The template case: one skeleton, a different name substituted each time.
    // Asking a model would not catch this — it sees one product at a time.
    $catalogue = [
        1 => [
            'name' => 'Galaxy S24',
            'short_description' => 'High-quality Galaxy S24. Perfect for every occasion.',
            'description' => 'Galaxy S24 — premium quality product from our collection. Built to last.',
        ],
        2 => [
            'name' => 'iPhone 15',
            'short_description' => 'High-quality iPhone 15. Perfect for every occasion.',
            'description' => 'iPhone 15 — premium quality product from our collection. Built to last.',
        ],
    ];

    $duplication = new CopyDuplication($catalogue);

    expect($duplication->uniquenessScore(1))->toBe(0)
        ->and($duplication->sharedRatio(1))->toBe(1.0)
        ->and($duplication->exactDuplicatesOf(1))->toBe([2]);
});

it('scores genuinely different copy as unique', function () {
    $catalogue = [
        1 => [
            'name' => 'Oak desk',
            'short_description' => 'Solid oak, 140 by 70 centimetres, oiled finish.',
            'description' => 'Cable channel along the rear edge. Holds up to eighty kilograms.',
        ],
        2 => [
            'name' => 'Wool throw',
            'short_description' => 'Lambswool, 130 by 180 centimetres, machine washable at thirty.',
            'description' => 'Woven in Yorkshire. Fringed on the short edges.',
        ],
    ];

    $duplication = new CopyDuplication($catalogue);

    expect($duplication->uniquenessScore(1))->toBe(5)
        ->and($duplication->exactDuplicatesOf(1))->toBe([]);
});

it('does not call an empty description unique', function () {
    // Nothing to be unique about — scoring it 5 would put products with no copy
    // at the top of the catalogue.
    $duplication = new CopyDuplication([
        1 => ['name' => 'Thing', 'short_description' => null, 'description' => null],
        2 => ['name' => 'Other', 'short_description' => 'Some real text here about lambswool.', 'description' => null],
    ]);

    expect($duplication->uniquenessScore(1))->toBe(0);
});

it('is not fooled by a description that repeats itself', function () {
    // Counting shingles per occurrence rather than per product would make this
    // look like it matched the whole catalogue.
    $repeated = str_repeat('the same sentence over and over again. ', 10);

    $duplication = new CopyDuplication([
        1 => ['name' => 'Oak desk', 'short_description' => $repeated, 'description' => ''],
        2 => ['name' => 'Wool throw', 'short_description' => 'Entirely different wording about oak desks and drawers.', 'description' => ''],
    ]);

    expect($duplication->uniquenessScore(1))->toBe(5);
});

it('reports partial overlap between the extremes', function () {
    $shared = 'Ships within two working days from our warehouse in Leeds. ';

    $duplication = new CopyDuplication([
        1 => ['name' => 'Oak desk', 'short_description' => $shared.'Solid oak desk with a cable channel.', 'description' => ''],
        2 => ['name' => 'Wool throw', 'short_description' => $shared.'Lambswool throw woven in Yorkshire.', 'description' => ''],
    ]);

    expect($duplication->sharedRatio(1))->toBeGreaterThan(0.0)
        ->and($duplication->sharedRatio(1))->toBeLessThan(1.0);
});
