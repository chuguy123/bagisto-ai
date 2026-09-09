<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Credentials
    |--------------------------------------------------------------------------
    |
    | Deliberately a separate namespace from `config/openai.php`. Bagisto's
    | Webkul\MagicAI overwrites config('openai.api_key') at runtime with whatever
    | is set in the admin panel — empty by default. Reading our key from there
    | would mean a MagicAI call in the same request silently unsets it.
    |
    */
    'api_key' => env('OPENAI_API_KEY'),
    'organization' => env('OPENAI_ORGANIZATION'),
    'project' => env('OPENAI_PROJECT'),
    'request_timeout' => (int) env('OPENAI_REQUEST_TIMEOUT', 30),

    /*
    |--------------------------------------------------------------------------
    | Models
    |--------------------------------------------------------------------------
    |
    | Per-product analysis runs on the cheap model — it is graded against a
    | rubric, not asked to be clever. The expensive one is reserved for the
    | summary, which runs once per report rather than once per product.
    |
    */
    'model' => env('AI_MODEL', 'gpt-4o-mini'),
    'summary_model' => env('AI_SUMMARY_MODEL', 'gpt-4o'),

    /*
    |--------------------------------------------------------------------------
    | Spending
    |--------------------------------------------------------------------------
    |
    | Hard stop per run. The run aborts and records how many products it left
    | unprocessed rather than silently truncating.
    |
    */
    'run_budget_usd' => (float) env('AI_RUN_BUDGET_USD', 1.0),

    /*
    | USD per 1M tokens. These are OUR copy of the provider's price list and go
    | stale when pricing changes — check them against
    | https://openai.com/api/pricing/ before trusting a cost report.
    |
    | A model absent from this table is priced as null, not as zero: an unknown
    | price must read as "unknown", never as "free".
    */
    'pricing' => [
        'gpt-4o-mini' => ['input' => 0.15, 'output' => 0.60],
        'gpt-4o' => ['input' => 2.50, 'output' => 10.00],
    ],
];
