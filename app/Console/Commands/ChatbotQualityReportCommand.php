<?php

namespace App\Console\Commands;

use App\Services\Chatbot\ChatbotTelemetry;
use Illuminate\Console\Command;

/** ATIERAbot quality report (legacy tools/chatbot-quality-report.php): the live answer telemetry of the last 1 to 30 days, as JSON. */
final class ChatbotQualityReportCommand extends Command
{
    protected $signature = 'chatbot:quality-report {--days=7 : Days to cover, 1 to 30}';

    protected $description = 'Print the ATIERAbot answer telemetry of the last days as JSON';

    public function handle(): int
    {
        $days = (string) $this->option('days');
        if (! preg_match('/^([1-9]|[12][0-9]|30)$/D', $days)) {
            $this->error('Usage: php artisan chatbot:quality-report [--days=1..30]');

            return self::FAILURE;
        }
        $this->line((string) json_encode((new ChatbotTelemetry)->report((int) $days), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }
}
