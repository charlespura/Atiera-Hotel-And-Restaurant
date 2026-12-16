<?php

namespace App\Console\Commands;

use App\Support\PrivateFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use SplFileInfo;

/**
 * Moves the files an older install still keeps under legacy/ (never in git) to where Laravel reads them now:
 *   legacy/storage/**              → the data folder (config atiera.data_root, storage/ by default):
 *                                    backups, private files, reports, chatbot data, the scheduled jobs' logs
 *   legacy/public/**\/uploads/**   → public/ at the same path (old receipts, leave attachments, clock-in photos;
 *                                    Hr3Files finds them there by name; claims go to private staging instead)
 *
 * Without --apply it only lists what it would move. Each file is copied, checked (size and SHA-256) and then removed
 * from legacy/. A file whose target already exists is left where it is and reported, never overwritten.
 */
final class MoveLegacyFilesCommand extends Command
{
    protected $signature = 'atiera:move-legacy-files
        {--apply : Move the files (without it, only list them)}
        {--from= : The old legacy/ folder (default: legacy/ in this project)}';

    protected $description = 'Move backups, private files and uploads from legacy/ into storage/ and public/';

    /** Placeholder files that only kept empty folders in git. */
    private const PLACEHOLDERS = ['.gitkeep', '.gitignore'];

    public function handle(): int
    {
        $legacy = rtrim((string) ($this->option('from') ?: base_path('legacy')), '/\\');
        $apply = (bool) $this->option('apply');
        if (! is_dir($legacy)) {
            $this->info("Nothing to move: $legacy does not exist.");

            return self::SUCCESS;
        }

        $moves = [
            ...$this->plan($legacy.'/storage', rtrim((string) config('atiera.data_root'), '/\\'), static fn (): bool => true),
            ...$this->plan($legacy.'/public', public_path(), static fn (string $relative): bool => (bool) preg_match('~(^|/)uploads/~', $relative)
                && ! preg_match('~^(?:hr3/)?claims/uploads/~i', $relative)),
            ...$this->plan($legacy.'/public/hr3/claims/uploads', PrivateFile::path('legacy-claims'), static fn (): bool => true),
            ...$this->plan($legacy.'/public/claims/uploads', PrivateFile::path('legacy-claims'), static fn (): bool => true),
        ];
        if ($moves === []) {
            $this->info('Nothing to move: legacy/ has no backups, private files or uploads.');

            return self::SUCCESS;
        }

        $moved = $skipped = $failed = 0;
        foreach ($moves as [$from, $to]) {
            $shown = $this->relative($from).' → '.$this->relative($to);
            if (file_exists($to)) {
                $skipped++;
                $this->warn("exists, left in place: $shown");

                continue;
            }
            if (! $apply) {
                $this->line("would move: $shown");

                continue;
            }
            if ($this->move($from, $to)) {
                $moved++;
                $this->line("moved: $shown");
            } else {
                $failed++;
                $this->error("could not move: $shown");
            }
        }

        $count = count($moves);
        if (! $apply) {
            $this->info(($count - $skipped)." file(s) to move, $skipped already there. Run again with --apply to move them.");

            return self::SUCCESS;
        }
        $this->info("$moved moved, $skipped already there, $failed failed.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  callable(string): bool  $wanted
     * @return list<array{0: string, 1: string}> [from, to]
     */
    private function plan(string $source, string $target, callable $wanted): array
    {
        if (! is_dir($source) || is_link($source)) {
            return [];
        }
        $moves = [];
        foreach (File::allFiles($source, true) as $file) {
            /** @var SplFileInfo $file */
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($source) + 1));
            if (in_array($file->getFilename(), self::PLACEHOLDERS, true) || $this->throughLink($source, $relative) || ! $wanted($relative)) {
                continue;
            }
            $moves[] = [$file->getPathname(), $target.'/'.$relative];
        }
        sort($moves);

        return $moves;
    }

    /** A path inside a symlinked folder (legacy/public/assets → public/assets) is already in its new place. */
    private function throughLink(string $source, string $relative): bool
    {
        $path = $source;
        foreach (explode('/', $relative) as $part) {
            $path .= '/'.$part;
            if (is_link($path)) {
                return true;
            }
        }

        return false;
    }

    private function move(string $from, string $to): bool
    {
        $directory = dirname($to);
        if (! is_dir($directory) && ! @mkdir($directory, 0775, true) && ! is_dir($directory)) {
            return false;
        }
        if (! @copy($from, $to)) {
            return false;
        }
        if (filesize($from) !== filesize($to) || hash_file('sha256', $from) !== hash_file('sha256', $to)) {
            @unlink($to);

            return false;
        }
        @chmod($to, fileperms($from) & 0777);

        return @unlink($from);
    }

    private function relative(string $path): string
    {
        $base = base_path().DIRECTORY_SEPARATOR;

        return str_starts_with($path, $base) ? substr($path, strlen($base)) : $path;
    }
}
