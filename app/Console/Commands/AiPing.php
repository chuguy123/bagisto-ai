<?php

namespace App\Console\Commands;

use App\Services\Ai\OpenAiClientFactory;
use App\Services\Ai\UsageCost;
use Illuminate\Console\Command;
use OpenAI\Exceptions\ErrorException;
use OpenAI\Exceptions\TransporterException;
use RuntimeException;

/**
 * Smallest possible round trip to the API.
 *
 * Deliberately a real completion rather than a free endpoint like models.list:
 * a key can be valid and still fail on the first paid call because the account
 * has no prepaid balance. That is the failure worth catching before an analysis
 * run depends on it.
 */
class AiPing extends Command
{
    protected $signature = 'ai:ping {--model= : Override the configured model}';

    protected $description = 'Check that the OpenAI key works, and report what one call costs';

    public function handle(OpenAiClientFactory $factory): int
    {
        $model = $this->option('model') ?: config('ai.model');

        $this->line("Model:   <fg=cyan>{$model}</>");
        $this->line('Budget:  $'.number_format((float) config('ai.run_budget_usd'), 2).' per run');
        $this->newLine();

        try {
            $client = $factory->make();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $startedAt = microtime(true);

        try {
            $response = $client->chat()->create([
                'model' => $model,
                'temperature' => 0,
                'max_completion_tokens' => 5,
                'messages' => [
                    ['role' => 'user', 'content' => 'Reply with the single word: pong'],
                ],
            ]);
        } catch (ErrorException $e) {
            return $this->explainApiError($e);
        } catch (TransporterException $e) {
            $this->error('Could not reach the API: '.$e->getMessage());
            $this->line('Check network access from this container.');

            return self::FAILURE;
        }

        $elapsedMs = round((microtime(true) - $startedAt) * 1000);

        $promptTokens = $response->usage->promptTokens;
        $completionTokens = $response->usage->completionTokens ?? 0;
        $cost = UsageCost::forTokens($model, $promptTokens, $completionTokens);

        $this->info('OK — the key works and the account can be billed.');
        $this->newLine();
        $this->table(['', ''], [
            ['reply', trim($response->choices[0]->message->content ?? '')],
            ['latency', $elapsedMs.' ms'],
            ['tokens', "{$promptTokens} in / {$completionTokens} out"],
            ['cost of this call', UsageCost::format($cost)],
        ]);

        if ($cost === null) {
            $this->warn(
                "Model '{$model}' is missing from the pricing table in config/ai.php, "
                .'so its runs cannot be costed or budget-capped. Add it before running an analysis.'
            );
        }

        return self::SUCCESS;
    }

    /**
     * Map the API's error codes onto what actually needs doing about them.
     */
    private function explainApiError(ErrorException $e): int
    {
        $this->error('API rejected the call: '.$e->getErrorMessage());
        $this->newLine();

        $hint = match (true) {
            $e->getStatusCode() === 401 => 'The key is invalid or revoked. Create a new one at '
                .'https://platform.openai.com/api-keys and update OPENAI_API_KEY in .env.',

            $e->getErrorType() === 'insufficient_quota' => 'The key is valid but the account has no '
                .'credit. Top up at Settings -> Billing. A ChatGPT Plus subscription does not pay '
                .'for API calls — they are billed separately.',

            $e->getStatusCode() === 429 => 'Rate limited. Wait and retry; if it persists, the '
                .'account may be out of credit.',

            $e->getStatusCode() === 404 => 'That model is not available to this account. Try '
                .'`php artisan ai:ping --model=gpt-4o-mini`, or pick one your account can see.',

            default => 'Status '.$e->getStatusCode().', type '.($e->getErrorType() ?? 'unknown').'.',
        };

        $this->line($hint);

        return self::FAILURE;
    }
}
