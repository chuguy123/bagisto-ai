<?php

use App\Services\Ai\OpenAiClientFactory;
use App\Services\Ai\UsageCost;

beforeEach(function () {
    config(['ai.pricing' => [
        'test-model' => ['input' => 1.00, 'output' => 10.00],  // $ per 1M tokens
    ]]);
});

it('prices tokens against the per-million rates', function () {
    // 1M input at $1 + 1M output at $10
    expect(UsageCost::forTokens('test-model', 1_000_000, 1_000_000))->toBe(11.0);

    // A realistic single call: 1000 in, 200 out
    expect(UsageCost::forTokens('test-model', 1_000, 200))->toBe(0.003);
});

it('charges nothing for a call that used no tokens', function () {
    expect(UsageCost::forTokens('test-model', 0, 0))->toBe(0.0);
});

it('returns null for a model it has no price for', function () {
    // The distinction that matters: an unpriced model must not read as free,
    // or the budget guard would happily let it run forever.
    expect(UsageCost::forTokens('model-we-never-heard-of', 1_000_000, 1_000_000))->toBeNull();
});

it('does not print a tiny cost as zero', function () {
    expect(UsageCost::format(0.00001))->toBe('<$0.0001')
        ->and(UsageCost::format(0.0))->toBe('$0.000000')
        ->and(UsageCost::format(1.5))->toBe('$1.500000')
        ->and(UsageCost::format(null))->toContain('unknown');
});

it('refuses to build a client without a key, and says where to put one', function () {
    config(['ai.api_key' => null]);

    expect(fn () => (new OpenAiClientFactory())->make())
        ->toThrow(RuntimeException::class, 'OPENAI_API_KEY');
});

it('builds a client when a key is configured', function () {
    config(['ai.api_key' => 'sk-test-not-a-real-key']);

    expect((new OpenAiClientFactory())->make())->toBeInstanceOf(OpenAI\Client::class);
});

it('keeps our key separate from the one Bagisto MagicAI overwrites', function () {
    // MagicAI rewrites config('openai.api_key') from the admin panel, which is
    // empty by default. Our key must survive that.
    config(['ai.api_key' => 'sk-ours', 'openai.api_key' => '']);

    expect(config('ai.api_key'))->toBe('sk-ours')
        ->and(fn () => (new OpenAiClientFactory())->make())->not->toThrow(RuntimeException::class);
});
