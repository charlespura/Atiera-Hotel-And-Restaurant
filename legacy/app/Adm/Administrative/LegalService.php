<?php

namespace Atiera\Adm\Administrative;

use Atiera\Exceptions\ValidationException;

/**
 * ADM Legal: contracts, permits and licenses, and cases, with notes, closing and reopening. Who sees what follows
 * legal.view (department or all); end dates drive the "Expires in N days" and "Expired" warnings.
 */
final class LegalService
{
    /** [SQL, params] for the legal items this person may see (alias m). */
    public static function where(): array
    {
        if (hr_scope('legal.view') === 'all' || hr_scope('legal.manage') === 'all') {
            return ['1 = 1', []];
        }
        return hr_scope('legal.view') === 'department' ? ['m.department_id = ?', [(string) ($_SESSION['department_id'] ?? '')]] : ['1 = 0', []];
    }

    /** One legal item, if this person may see it. */
    public function find(string $id): ?array
    {
        [$where, $params] = self::where();
        return hr_one("SELECT m.*, d.name AS department_name, r.title AS document_title FROM legal_matters m
                         LEFT JOIN departments d ON d.department_id = m.department_id LEFT JOIN records_documents r ON r.document_id = m.document_id
                        WHERE m.matter_id = ? AND $where", [$id, ...$params]);
    }

    /** ['Expired', 'danger'] / ['Expires in 12 days', 'warning'] / ['Active', ''] for an open item. */
    public static function expiry(array $m): array
    {
        $isCase = hr_configurable_type_behavior('legal_type', $m['type']) === 'case';
        if ($m['status'] === 'Closed') {
            return ['Closed', ''];
        }
        if (!$m['end_date']) {
            return [$isCase ? 'Open' : 'Active', ''];
        }
        $days = (int) floor((strtotime($m['end_date']) - strtotime(date('Y-m-d'))) / 86400);
        $word = $isCase ? 'Deadline' : 'Expires';
        if ($days < 0) {
            return [$isCase ? 'Deadline passed' : 'Expired', 'danger'];
        }
        if ($days <= 30) {
            return [$days === 0 ? "$word today" : "$word in $days day" . ($days > 1 ? 's' : ''), 'warning'];
        }
        return [$isCase ? 'Open' : 'Active', ''];
    }

    /**
     * Adds ($id '') or updates a legal item. $in: type, title, counterparty, reference_no, department_id, start_date,
     * end_date, amount, next_action, next_action_date, document_id, supplier_id; $note is the first case note of a new
     * item. A contract or permit linked to a LOG1 supplier takes its name as the counterparty when none is given.
     * Returns [id, message].
     */
    public function save(string $id, array $in, string $note, array $me): array
    {
        $existing = $id !== '' ? $this->find($id) : null;
        $type = $in['type'];
        if (!hr_configurable_type_is_active('legal_type', $type) && (!$existing || $existing['type'] !== $type)) {
            throw new ValidationException('Choose an active legal item type.');
        }
        $title = mb_substr($in['title'], 0, 200);
        if ($title === '') {
            throw new ValidationException('Enter the title.');
        }
        $isCase = hr_configurable_type_behavior('legal_type', $type) === 'case';
        $supplier = !$isCase && $in['supplier_id'] !== '' ? hr_one('SELECT supplier_id, name FROM suppliers WHERE supplier_id = ?', [$in['supplier_id']]) : null;
        $values = [$type, $title, $in['counterparty'] ?: ($supplier['name'] ?? null), $in['reference_no'] ?: null, $in['department_id'] ?: null,
            $in['start_date'], $in['end_date'], $in['amount'] !== '' ? round((float) $in['amount'], 2) : null,
            mb_substr($in['next_action'], 0, 255) ?: null, $in['next_action_date'], $in['document_id'] ?: null, $supplier['supplier_id'] ?? null];
        if ($existing) {
            hr_exec('UPDATE legal_matters SET type = ?, title = ?, counterparty = ?, reference_no = ?, department_id = ?, start_date = ?, end_date = ?, amount = ?,
                            next_action = ?, next_action_date = ?, document_id = ?, supplier_id = ? WHERE matter_id = ?', [...$values, $id]);
            hr_audit('adm.legal.update', ['matter_id' => $id, 'title' => $title]);
            return [$id, 'Saved.'];
        }
        $id = hr_uuid();
        hr_exec('INSERT INTO legal_matters (type, title, counterparty, reference_no, department_id, start_date, end_date, amount, next_action, next_action_date, document_id,
                                           supplier_id, matter_id, owner_name, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$values, $id, $me['name'], $me['user_id']]);
        if ($note !== '') {
            $this->addNote($id, $note, $me['name']);
        }
        hr_audit('adm.legal.create', ['matter_id' => $id, 'type' => $type, 'title' => $title]);
        return [$id, $isCase ? 'Case added.' : 'Added.'];
    }

    public function addNote(string $matterId, string $note, string $byName): void
    {
        hr_exec('INSERT INTO legal_notes (note_id, matter_id, note, created_by_name) VALUES (?, ?, ?, ?)', [hr_uuid(), $matterId, mb_substr($note, 0, 5000), $byName]);
    }

    /** Closes ($close) or reopens an item, with a note saying so. */
    public function setClosed(string $matterId, bool $close, string $byName): void
    {
        hr_exec('UPDATE legal_matters SET status = ? WHERE matter_id = ?', [$close ? 'Closed' : 'Open', $matterId]);
        hr_exec(
            'INSERT INTO legal_notes (note_id, matter_id, note, created_by_name) VALUES (?, ?, ?, ?)',
            [hr_uuid(), $matterId, $close ? 'Closed.' : 'Reopened.', $byName]
        );
        hr_audit('adm.legal.' . ($close ? 'close' : 'reopen'), ['matter_id' => $matterId]);
    }

    /** The items this person may see, of one type ('' for all), open ones only unless $showClosed. */
    public function list(string $type, bool $showClosed): array
    {
        [$where, $params] = self::where();
        return hr_all("SELECT m.*, d.name AS department_name FROM legal_matters m LEFT JOIN departments d ON d.department_id = m.department_id
                        WHERE $where" . ($type ? ' AND m.type = ?' : '') . ($showClosed ? '' : " AND m.status = 'Open'") . '
                        ORDER BY m.status, m.end_date IS NULL, m.end_date, m.title', array_merge($params, $type ? [$type] : []));
    }

    public function notes(string $matterId): array
    {
        return hr_all('SELECT * FROM legal_notes WHERE matter_id = ? ORDER BY created_at DESC', [$matterId]);
    }

    /** Active records documents a legal item can link to: [document_id => "Category: title"]. */
    public function documents(): array
    {
        return array_column(hr_all("SELECT document_id, CONCAT(category, ': ', title) AS label FROM records_documents
                                     WHERE status = 'Active' AND category IN ('Contract', 'Permit', 'Other') ORDER BY title"), 'label', 'document_id');
    }
}
