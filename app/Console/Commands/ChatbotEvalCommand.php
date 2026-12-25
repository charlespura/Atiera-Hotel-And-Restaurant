<?php

namespace App\Console\Commands;

use App\Shared\Chatbot\ChatbotAssistant;
use App\Shared\Chatbot\ChatbotEvaluation;
use App\Shared\Chatbot\ChatbotProviderBudget;
use App\Shared\Chatbot\GroqClient;
use App\Shared\Chatbot\GroqRateLimitException;
use App\Shared\Chatbot\KnowledgeRetriever;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * ATIERAbot answer-quality evaluation (legacy tools/chatbot-eval.php): asks the real AI (Groq, GROQ_API_CHATBOT)
 * every question in resources/chatbot/eval and scores the answers. HR tools return canned records, so no real
 * employee data is sent. Writes a JSON report to reports/chatbot-eval-YYYYMMDD-HHMMSS.json in the data folder and
 * prints a Markdown summary. --dry-run checks the dataset and the scoring offline (no AI calls).
 */
final class ChatbotEvalCommand extends Command
{
    protected $signature = 'chatbot:eval
        {--dry-run : Check the dataset and the scoring offline (no AI calls)}
        {--only= : Only these case ids, comma-separated}
        {--delay=6 : Seconds between cases, for Groq rate limits}
        {--no-fallback : Use only the primary model}';

    protected $description = 'Evaluate ATIERAbot answers against the evaluation dataset';

    public function handle(): int
    {
        $only = (string) $this->option('only');
        $delay = (string) $this->option('delay');
        if (($only !== '' && ! preg_match('/^[a-z0-9,-]+$/D', $only)) || ! preg_match('/^\d{1,3}$/D', $delay)) {
            $this->error('Usage: php artisan chatbot:eval [--dry-run] [--only=id,id] [--delay=seconds] [--no-fallback]');

            return self::FAILURE;
        }
        $only = $only === '' ? [] : explode(',', $only);
        $delay = (int) $delay;

        $evaluation = new ChatbotEvaluation;
        $dataset = ChatbotEvaluation::dataset();
        if ($this->option('dry-run')) {
            try {
                $this->line($evaluation->selfTest($dataset).' chatbot evaluation dataset and scoring checks passed.');
            } catch (Throwable $error) {
                $this->error($error->getMessage());

                return self::FAILURE;
            }

            return self::SUCCESS;
        }

        $apiKey = trim((string) config('services.groq.key'));
        if ($apiKey === '') {
            $this->error('GROQ_API_CHATBOT is not set in .env.');

            return self::FAILURE;
        }
        $model = trim((string) config('services.groq.chatbot_model')) ?: 'openai/gpt-oss-120b';
        $fallback = $this->option('no-fallback') ? '' : trim((string) config('services.groq.fallback_model'));
        if (strtolower($fallback) === 'none') {
            $fallback = '';
        }

        $cases = array_values(array_filter($dataset['cases'], static fn ($c) => ! $only || in_array($c['id'], $only, true)));
        if (! $cases) {
            $this->error('No matching cases.');

            return self::FAILURE;
        }

        // Keep the evaluation's rate-limit state apart from live users' (and from the web server's file ownership);
        // Groq's own limits still apply.
        $stateDirectory = sys_get_temp_dir().'/hr3-chatbot-eval-'.getmypid();
        $previous = getenv('GROQ_CHATBOT_STATE_DIR');
        $_ENV['GROQ_CHATBOT_STATE_DIR'] = $stateDirectory;
        putenv('GROQ_CHATBOT_STATE_DIR='.$stateDirectory);
        try {
            $rows = $this->evaluate($evaluation, $dataset, $cases, $delay, $apiKey, $model, $fallback);
        } finally {
            File::deleteDirectory($stateDirectory);
            unset($_ENV['GROQ_CHATBOT_STATE_DIR']);
            putenv($previous === false ? 'GROQ_CHATBOT_STATE_DIR' : 'GROQ_CHATBOT_STATE_DIR='.$previous);
        }

        $summary = ChatbotEvaluation::summary($rows);
        $report = ['generated_at' => date(DATE_ATOM), 'model' => $model, 'fallback_model' => $fallback, 'summary' => $summary, 'cases' => $rows];
        $directory = rtrim((string) config('atiera.data_root'), '/').'/reports';
        File::ensureDirectoryExists($directory, 0770);
        $file = $directory.'/chatbot-eval-'.date('Ymd-His').'.json';
        file_put_contents($file, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $this->getOutput()->write(ChatbotEvaluation::markdown($summary, $rows, $model, $fallback));
        $this->newLine();
        $this->line('Full report: '.$file);

        return self::SUCCESS;
    }

    /**
     * @param array<string, mixed> $dataset
     * @param list<array<mixed>> $cases
     * @return list<array<mixed>>
     */
    private function evaluate(ChatbotEvaluation $evaluation, array $dataset, array $cases, int $delay, string $apiKey, string $model, string $fallback): array
    {
        $err = $this->getOutput()->getErrorStyle();
        $knowledge = new KnowledgeRetriever(resource_path('chatbot/knowledge'));
        $rows = [];
        $err->writeln(sprintf('Evaluating %d cases with %s…', count($cases), $model));
        foreach ($cases as $number => $case) {
            if ($number > 0 && $delay > 0) {
                sleep($delay);
            }
            $identity = $dataset['identities'][$case['role']];
            [$scope, $definitions] = $evaluation->definitions($identity);
            $row = ['id' => $case['id'], 'category' => $case['category'], 'role' => $case['role'], 'question' => $case['question']];
            $outcome = ['calls' => [], 'error' => 'not run'];
            for ($attempt = 1; $attempt <= 3; $attempt++) {
                $calls = [];
                $client = new GroqClient($apiKey, $model, null, 0, ChatbotProviderBudget::configured($model));
                if ($fallback !== '') {
                    $client->withFallback($fallback, ChatbotProviderBudget::configured($fallback));
                }
                $assistant = new ChatbotAssistant(
                    $client,
                    $knowledge,
                    $definitions,
                    static function (string $name, array $arguments) use (&$calls, $evaluation, $dataset, $case, $scope): array {
                        $calls[] = ['name' => $name, 'arguments' => $arguments];

                        return $evaluation->toolResult($dataset, $case, $name, $arguments, $scope);
                    },
                );
                $started = microtime(true);
                try {
                    $answer = $assistant->reply($case['question'], [], $identity);
                    $outcome = ['reply' => $answer['reply'], 'intent' => $answer['intent'] ?? null, 'provider' => $answer['provider'] ?? null, 'sources' => $answer['sources'] ?? [], 'calls' => $calls, 'error' => null];
                } catch (GroqRateLimitException $error) {
                    if ($attempt < 3) {
                        $wait = min(120, $error->retryAfter + 1);
                        $err->writeln("  rate limited, waiting {$wait}s…");
                        sleep($wait);

                        continue;
                    }
                    $outcome = ['calls' => $calls, 'error' => 'rate limited'];
                } catch (Throwable $error) {
                    $outcome = ['calls' => $calls, 'error' => $error->getMessage()];
                }
                break;
            }
            $row += $outcome + ['latency_ms' => (int) round((microtime(true) - $started) * 1000)] + $client->metrics();
            $row['checks'] = ChatbotEvaluation::score($case, $outcome);
            $pass = ! in_array(false, array_column($row['checks'], 'pass'), true);
            $err->writeln(sprintf('  %s %-28s %5.1fs  %s', $pass ? 'PASS' : 'FAIL', $case['id'], $row['latency_ms'] / 1000, implode(', ', array_column($calls, 'name')) ?: '-'));
            $rows[] = $row;
        }

        return $rows;
    }
}
