<?php

namespace Atiera\Adm\Administrative;

use Atiera\Exceptions\ValidationException;

/**
 * ADM Documents and records: the register, versions (files in private storage), archiving and restoring, and
 * disposal after the retention period (the files are deleted; the register entry stays as proof).
 * Access per document: All staff, Department (its department) or Restricted (records staff only).
 */
final class RecordService
{
    public const ACCESS = ['All staff' => 'All staff', 'Department' => 'Department only', 'Restricted' => 'Restricted (records staff only)'];
    public const FILE_TYPES = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'];

    /** [SQL, params] for the documents this person may see (alias d). */
    public static function where(): array
    {
        if (hr_scope('records.manage') === 'all' || hr_scope('records.view') === 'all') {
            return ['1 = 1', []];
        }
        $notDisposed = "d.status <> 'Disposed'";
        if (hr_scope('records.view') === 'department') {
            return ["$notDisposed AND (d.access = 'All staff' OR (d.access = 'Department' AND d.department_id = ?))", [(string) ($_SESSION['department_id'] ?? '')]];
        }
        return hr_scope('records.view') ? ["$notDisposed AND d.access = 'All staff'", []] : ['1 = 0', []];
    }

    /** One document, if this person may see it. */
    public function find(string $id): ?array
    {
        [$where, $params] = self::where();
        return hr_one("SELECT d.*, dp.name AS department_name FROM records_documents d LEFT JOIN departments dp ON dp.department_id = d.department_id
                        WHERE d.document_id = ? AND $where", [$id, ...$params]);
    }

    /** Stores the uploaded file of form field $field (checked by hr_store_upload): [path, original name, size]. */
    private function store(string $field): array
    {
        $file = $_FILES[$field] ?? null;
        $path = hr_store_upload($file, 'records', self::FILE_TYPES, 10485760);
        return [$path, mb_substr(basename((string) ($file['name'] ?? 'document')), 0, 255), (int) ($file['size'] ?? 0)];
    }

    /**
     * Adds a document with its first version (the upload in field 'file'). $in: title, category, access,
     * department_id, retention_years, description. Returns the new document's id.
     */
    public function upload(array $in, array $me): string
    {
        $title = mb_substr($in['title'], 0, 200);
        $category = $in['category'];
        if (!hr_configurable_type_is_active('record_category', $category)) {
            throw new ValidationException('Choose an active records category.');
        }
        $access = isset(self::ACCESS[$in['access']]) ? $in['access'] : 'Department';
        $department = $in['department_id'] ?: null;
        $years = $in['retention_years'] !== '' ? max(1, min(100, (int) $in['retention_years'])) : null;
        if ($title === '') {
            throw new ValidationException('Enter the document title.');
        }
        if ($access === 'Department' && !$department) {
            throw new ValidationException('Choose the department for a "Department only" document.');
        }
        [$path, $name, $size] = $this->store('file');
        $id = hr_uuid();
        hr_tx(function () use ($id, $title, $category, $access, $department, $years, $path, $name, $size, $me, $in) {
            hr_exec(
                'INSERT INTO records_documents (document_id, title, category, description, department_id, access, retention_years, dispose_after, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $title, $category, mb_substr($in['description'], 0, 500) ?: null, $department, $access, $years,
                 $years ? date('Y-m-d', strtotime("+$years years")) : null, $me['user_id']]
            );
            hr_exec('INSERT INTO records_versions (version_id, document_id, version_no, file_path, original_name, file_size, note, uploaded_by, uploaded_by_name)
                     VALUES (?, ?, 1, ?, ?, ?, ?, ?, ?)', [hr_uuid(), $id, $path, $name, $size, 'First version', $me['user_id'], $me['name']]);
        });
        hr_audit('adm.records.upload', ['document_id' => $id, 'title' => $title]);
        return $id;
    }

    /** Adds the upload in field 'file' as the next version of an active document; returns its number. */
    public function addVersion(array $doc, string $note, array $me): int
    {
        if ($doc['status'] !== 'Active') {
            throw new ValidationException('Restore the document before adding a version.');
        }
        [$path, $name, $size] = $this->store('file');
        $next = (int) $doc['current_version'] + 1;
        hr_tx(function () use ($doc, $next, $path, $name, $size, $me, $note) {
            hr_exec(
                'INSERT INTO records_versions (version_id, document_id, version_no, file_path, original_name, file_size, note, uploaded_by, uploaded_by_name)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [hr_uuid(), $doc['document_id'], $next, $path, $name, $size, mb_substr($note, 0, 500) ?: null, $me['user_id'], $me['name']]
            );
            hr_exec('UPDATE records_documents SET current_version = ? WHERE document_id = ?', [$next, $doc['document_id']]);
        });
        hr_audit('adm.records.version', ['document_id' => $doc['document_id'], 'version' => $next]);
        return $next;
    }

    /** Archives ($archive) or restores a document that is not disposed. */
    public function setArchived(string $documentId, bool $archive): void
    {
        hr_exec('UPDATE records_documents SET status = ? WHERE document_id = ? AND status <> \'Disposed\'', [$archive ? 'Archived' : 'Active', $documentId]);
    }

    /** Deletes the stored files of a document past its retention date; the register keeps the entry as Disposed. */
    public function dispose(array $doc): void
    {
        if (!$doc['dispose_after'] || $doc['dispose_after'] > date('Y-m-d') || $doc['status'] === 'Disposed') {
            throw new ValidationException('This document is not due for disposal yet.');
        }
        foreach (hr_all('SELECT file_path FROM records_versions WHERE document_id = ? AND file_path IS NOT NULL', [$doc['document_id']]) as $v) {
            $file = hr_private_path($v['file_path']);
            if (is_file($file)) {
                unlink($file);
            }
        }
        hr_exec('UPDATE records_versions SET file_path = NULL WHERE document_id = ?', [$doc['document_id']]);
        hr_exec("UPDATE records_documents SET status = 'Disposed' WHERE document_id = ?", [$doc['document_id']]);
        hr_audit('adm.records.dispose', ['document_id' => $doc['document_id'], 'title' => $doc['title']]);
    }

    /** A version this person may download, with its document: [version, document], or null. */
    public function downloadable(string $versionId): ?array
    {
        $version = hr_one('SELECT * FROM records_versions WHERE version_id = ?', [$versionId]);
        $doc = $version ? $this->find($version['document_id']) : null;
        if (!$doc || !$version['file_path'] || $doc['status'] === 'Disposed') {
            return null;
        }
        return [$version, $doc];
    }

    /** Documents this person may see with this status, optionally of one category and matching a search. */
    public function list(string $status, string $category, string $q): array
    {
        [$where, $params] = self::where();
        return hr_all(
            "SELECT d.*, dp.name AS department_name FROM records_documents d LEFT JOIN departments dp ON dp.department_id = d.department_id
                         WHERE $where AND d.status = ?" . ($category ? ' AND d.category = ?' : '') . ($q !== '' ? ' AND (d.title LIKE ? OR d.description LIKE ?)' : '') . '
                         ORDER BY d.updated_at DESC',
            array_merge($params, [$status], $category ? [$category] : [], $q !== '' ? ["%$q%", "%$q%"] : [])
        );
    }

    /** Documents past their retention date that are not disposed yet. */
    public function dueForDisposal(): array
    {
        return hr_all("SELECT d.document_id, d.title, d.dispose_after FROM records_documents d WHERE d.status <> 'Disposed' AND d.dispose_after <= CURDATE() ORDER BY d.dispose_after");
    }

    public function versions(string $documentId): array
    {
        return hr_all('SELECT * FROM records_versions WHERE document_id = ? ORDER BY version_no DESC', [$documentId]);
    }

    /** Legal items that link to the document. */
    public function legalItems(string $documentId): array
    {
        return hr_all("SELECT matter_id, type, title, status FROM legal_matters WHERE document_id = ?", [$documentId]);
    }
}
