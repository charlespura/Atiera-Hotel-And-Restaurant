<?php

namespace App\Shared\User;

use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Exports\ProtectedExport;
use App\Support\FieldCrypto;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB as Query;
use Throwable;

/**
 * Export protection (legacy app/Shared/User/ExportProtectionService.php): per report, whether exported PDF / Excel /
 * CSV files get a one-time password, and the password of a recent export.
 */
final class ExportProtectionService
{
    public function __construct(private ProtectedExport $exports, private AuditTrail $audit, private FieldCrypto $crypto) {}

    /**
     * Saves the chosen level of each report (report key => level; unknown reports and levels are skipped) and records
     * the changes in the audit trail. Returns label => [from, to] for what changed.
     *
     * @param array<mixed> $levels
     * @return array<string, array<string, string>>
     */
    public function save(array $levels, string $userId): array
    {
        $changed = [];
        foreach ($levels as $key => $level) {
            if (! isset(ProtectedExport::REPORTS[$key]) || ! is_string($level) || ! isset(ProtectedExport::LEVELS[$level])) {
                continue;
            }
            $before = $this->exports->level((string) $key);
            if ($before === $level) {
                continue;
            }
            Query::table('report_export_settings')->updateOrInsert(['report_key' => $key], ['protection' => $level, 'updated_by' => $userId]);
            $changed[ProtectedExport::REPORTS[$key][0]] = ['from' => ProtectedExport::LEVELS[$before], 'to' => ProtectedExport::LEVELS[$level]];
        }
        if ($changed) {
            $this->audit->log('export.settings.update', ['changes' => $changed], ['description' => 'Changed export protection for '.implode(', ', array_keys($changed))]);
        }

        return $changed;
    }

    /**
     * The password of one export (the look-up is in the audit trail), or null if it has none.
     *
     * @return array<string, mixed>|null
     */
    public function reveal(string $exportId): ?array
    {
        $row = $exportId === '' ? null : Db::one('SELECT export_id, report_label, exported_by_name, password_encrypted FROM report_exports WHERE export_id = ?', [$exportId]);
        if (! $row || ! $row['password_encrypted']) {
            return null;
        }
        try {
            $password = $this->crypto->decrypt($row['password_encrypted']);
        } catch (Throwable) {
            $password = null;
        }
        $this->audit->log('export.password.view', ['export_id' => $row['export_id']], [
            'description' => 'Looked up the password of '.$row['export_id'].' ('.$row['report_label'].', exported by '.$row['exported_by_name'].')',
        ]);

        return ['id' => $row['export_id'], 'label' => $row['report_label'], 'by' => $row['exported_by_name'], 'password' => $password];
    }

    /**
     * Report key => saved level (reports without a row use their default).
     *
     * @return array<mixed>
     */
    public function levels(): array
    {
        return array_column(Db::all('SELECT report_key, protection FROM report_export_settings'), 'protection', 'report_key');
    }

    /**
     * Exports matching the search (number, report or person), newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function recent(string $search): array
    {
        $now = CarbonImmutable::now()->format('Y-m-d H:i:s');

        return array_map(static fn (array $r): array => ['has_password' => (bool) $r['has_password'], 'available' => (bool) $r['available'], 'download_count' => (int) $r['download_count']] + $r,
            Db::all("SELECT export_id, report_label, format, protection, row_count, exported_by_name, created_at, download_count,
                            CASE WHEN password_encrypted IS NOT NULL THEN 1 ELSE 0 END AS has_password,
                            CASE WHEN file_path IS NOT NULL AND expires_at > ? THEN 1 ELSE 0 END AS available
                       FROM report_exports
                      WHERE (? = '' OR export_id LIKE ? OR report_label LIKE ? OR exported_by_name LIKE ?)
                      ORDER BY created_at DESC LIMIT 100", [$now, $search, "%$search%", "%$search%", "%$search%"]));
    }
}
