<?php

namespace App\Console\Commands;

use App\Hr3\TimeCheck\FaceService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Asked every few seconds by python/face_service/watch.sh (was legacy tools/face-service-switch.php): prints "on" or "off",
 * the switch on System Health, and records that the helper is alive. Prints "unknown" and exits 1 when the database
 * cannot be reached; the helper then leaves the service as it is.
 */
final class FaceSwitchCommand extends Command
{
    protected $signature = 'face:switch';

    protected $description = 'Print the face recognition switch (on/off) for the background helper';

    public function handle(FaceService $face): int
    {
        try {
            $face->helperCheckIn();
            $this->line($face->enabled() ? 'on' : 'off');

            return self::SUCCESS;
        } catch (Throwable $error) {
            $this->getOutput()->getErrorStyle()->writeln('face_switch: '.$error->getMessage());
            $this->line('unknown');

            return self::FAILURE;
        }
    }
}
