<?php

namespace Atiera\Shared\User;

/**
 * Export protection: per report, whether exported PDF / Excel / CSV files get a one-time password, and the
 * password of a recent export. Rules: app/Support/system/export.php and docs/report-exports.md.
 */
final class ExportProtectionService
{
    public function __construct()
    {
        require_once APP_ROOT . '/app/Support/system/export.php';
    }

    /** Report key => [label, module, default level, pages]. */
    public function reports(): array
    {
        return hr_export_reports();
    }

    /**
     * Saves the chosen level of each report (report key => level; unknown reports and levels are skipped) and
     * records the changes in the audit trail. Returns label => [from, to] for what changed.
     */
    public function save(array $levels, string $userId): array
    {
        $reports = $this->reports();
        $changed = [];
        foreach ($levels as $key => $level) {
            if (!isset($reports[$key]) || !isset(HR_EXPORT_LEVELS[$level])) {
                continue;
            }
            $before = hr_export_level($key);
            if ($before === $level) {
                continue;
            }
            hr_export_sql('INSERT INTO report_export_settings (report_key, protection, updated_by) VALUES (?, ?, ?)
                           ON DUPLICATE KEY UPDATE protection = VALUES(protection), updated_by = VALUES(updated_by)', [$key, $level, $userId]);
            $changed[$reports[$key][0]] = ['from' => HR_EXPORT_LEVELS[$before], 'to' => HR_EXPORT_LEVELS[$level]];
        }
        if ($changed) {
            hr_audit(
                'export.settings.update',
                ['changes' => $changed],
                null,
                ['description' => 'Changed export protection for ' . implode(', ', array_keys($changed))]
            );
        }

        return $changed;
    }

    /** The password of one export (the look-up is in the audit trail), or null if it has none. */
    public function reveal(string $exportId): ?array
    {
        $rows = hr_export_sql('SELECT export_id, report_label, exported_by_name, password_encrypted FROM report_exports WHERE export_id = ?', [$exportId]);
        if (!$rows || !$rows[0]['password_encrypted']) {
            return null;
        }
        $revealed = ['id' => $rows[0]['export_id'], 'label' => $rows[0]['report_label'], 'by' => $rows[0]['exported_by_name'],
            'password' => hr_decrypt($rows[0]['password_encrypted'])];
        hr_audit(
            'export.password.view',
            ['export_id' => $rows[0]['export_id']],
            null,
            ['description' => 'Looked up the password of ' . $rows[0]['export_id'] . ' (' . $rows[0]['report_label'] . ', exported by ' . $rows[0]['exported_by_name'] . ')']
        );

        return $revealed;
    }

    /** Report key => saved level (reports without a row use their default). */
    public function levels(): array
    {
        $levels = [];
        foreach (hr_export_sql('SELECT report_key, protection FROM report_export_settings') as $row) {
            $levels[$row['report_key']] = $row['protection'];
        }

        return $levels;
    }

    /** Exports matching the search (number, report or person), newest first. */
    public function recent(string $search): array
    {
        return hr_export_sql("SELECT export_id, report_label, format, protection, row_count, exported_by_name, created_at, download_count,
                                     password_encrypted IS NOT NULL AS has_password, file_path IS NOT NULL AND expires_at > NOW() AS available
                                FROM report_exports
                               WHERE (? = '' OR export_id LIKE ? OR report_label LIKE ? OR exported_by_name LIKE ?)
                               ORDER BY created_at DESC", [$search, "%$search%", "%$search%", "%$search%"]);
    }
}
