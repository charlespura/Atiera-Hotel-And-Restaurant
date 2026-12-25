<?php

namespace App\Log1\Logistics;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Files\UploadStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * LOG1 Logistics documents: one register of every logistics document, the purchasing chain from purchase
 * request to payment voucher, and file attachments (optionally filed in ADM Documents and records).
 * forDepartment() limits what is seen to one department (null: every department).
 */
final class DocumentService
{
    public const TYPES = [
        'purchase_requests' => 'Purchase request', 'purchase_orders' => 'Purchase order', 'receiving_reports' => 'Receiving report',
        'fin_bills' => 'Supplier bill', 'stock_requests' => 'Issue slip', 'maintenance_orders' => 'Work order',
    ];

    private ?string $departmentId = null;

    public function __construct(private UploadStore $uploads, private AuditTrail $audit) {}

    /** The same service limited to one department's documents (null: every department). */
    public function forDepartment(?string $departmentId): self
    {
        $scoped = clone $this;
        $scoped->departmentId = $departmentId;

        return $scoped;
    }

    /** All logistics documents as one list (type, id, number, date, department, party/description, amount, status). */
    public static function union(): string
    {
        return "SELECT 'purchase_requests' AS doc_type, pr.pr_id AS doc_id, pr.pr_no AS doc_no, pr.created_at AS doc_date, pr.department_id, pr.purpose AS about, pr.estimated_total AS amount, pr.status
                  FROM purchase_requests pr
                UNION ALL SELECT 'purchase_orders', po.po_id, po.po_no, po.created_at, po.department_id, s.name, po.total, po.status
                  FROM purchase_orders po JOIN suppliers s ON s.supplier_id = po.supplier_id
                UNION ALL SELECT 'receiving_reports', rr.rr_id, rr.rr_no, rr.created_at, po.department_id, CONCAT(s.name, ' · ', po.po_no), rr.total_value, IF(rr.bill_id IS NULL, 'Not invoiced', 'Invoiced')
                  FROM receiving_reports rr JOIN purchase_orders po ON po.po_id = rr.po_id JOIN suppliers s ON s.supplier_id = po.supplier_id
                UNION ALL SELECT 'fin_bills', b.bill_id, b.bill_no, b.created_at, b.department_id, CONCAT(s.name, ' · invoice ', b.supplier_invoice_no), b.gross_amount, IF(b.status = 'Open', 'Unpaid', b.status)
                  FROM fin_bills b JOIN suppliers s ON s.supplier_id = b.supplier_id
                UNION ALL SELECT 'stock_requests', r.request_id, r.request_no, r.created_at, r.department_id, r.purpose, NULL, r.status FROM stock_requests r
                UNION ALL SELECT 'maintenance_orders', w.wo_id, w.wo_no, w.created_at, w.department_id, w.issue, w.parts_cost, w.status FROM maintenance_orders w";
    }

    /**
     * The WHERE condition and parameters for the documents this user may see.
     *
     * @return array{string, list<string>}
     */
    private function scope(): array
    {
        return $this->departmentId === null ? ['1 = 1', []] : ['d.department_id = ?', [$this->departmentId]];
    }

    /**
     * One document, if the user's scope allows it.
     *
     * @return array<string, mixed>|null
     */
    public function find(string $type, string $id): ?array
    {
        if (! isset(self::TYPES[$type])) {
            return null;
        }
        [$where, $params] = $this->scope();

        return Db::one('SELECT * FROM ('.self::union().") d WHERE d.doc_type = ? AND d.doc_id = ? AND $where", [$type, $id, ...$params]);
    }

    /**
     * A document by its exact number (links from PR and PO pages).
     *
     * @return array<string, mixed>|null
     */
    public function findByNo(string $no): ?array
    {
        [$where, $params] = $this->scope();

        return Db::one('SELECT * FROM ('.self::union().") d WHERE d.doc_no = ? AND $where", [$no, ...$params]);
    }

    /**
     * The purchasing chain around a document: PR, PO(s), receiving reports, bills, vouchers.
     *
     * @param array<string, mixed> $doc
     * @return list<array<string, mixed>>
     */
    public function chain(array $doc): array
    {
        $poIds = [];
        $prId = null;
        switch ($doc['doc_type']) {
            case 'purchase_requests':
                $prId = $doc['doc_id'];
                $poIds = array_column(Db::all('SELECT po_id FROM purchase_orders WHERE pr_id = ?', [$prId]), 'po_id');
                break;
            case 'purchase_orders':
                $poIds = [$doc['doc_id']];
                break;
            case 'receiving_reports':
                $poIds = [Db::val('SELECT po_id FROM receiving_reports WHERE rr_id = ?', [$doc['doc_id']])];
                break;
            case 'fin_bills':
                $po = Db::val('SELECT po_id FROM fin_bills WHERE bill_id = ?', [$doc['doc_id']]);
                $poIds = $po ? [$po] : [];
                break;
            default:
                return [];
        }
        $poIds = array_values(array_filter($poIds));
        if (! $prId && $poIds) {
            $prId = Db::val('SELECT pr_id FROM purchase_orders WHERE po_id = ?', [$poIds[0]]);
        }
        $chain = [];
        if ($prId) {
            $chain = array_merge($chain, Db::all("SELECT 'purchase_requests' t, pr_id id, pr_no no, created_at at, status, estimated_total amount FROM purchase_requests WHERE pr_id = ?", [$prId]));
        }
        if ($poIds) {
            $in = implode(', ', array_fill(0, count($poIds), '?'));
            $chain = array_merge(
                $chain,
                Db::all("SELECT 'purchase_orders' t, po_id id, po_no no, created_at at, status, total amount FROM purchase_orders WHERE po_id IN ($in)", $poIds),
                Db::all("SELECT 'receiving_reports' t, rr_id id, rr_no no, created_at at, IF(bill_id IS NULL, 'Not invoiced', 'Invoiced') status, total_value amount FROM receiving_reports WHERE po_id IN ($in)", $poIds),
                Db::all("SELECT 'fin_bills' t, bill_id id, bill_no no, created_at at, IF(status = 'Open', 'Unpaid', status) status, gross_amount amount FROM fin_bills WHERE po_id IN ($in)", $poIds),
                Db::all("SELECT 'fin_vouchers' t, v.voucher_id id, v.voucher_no no, v.created_at at, v.status, v.net_amount amount FROM fin_vouchers v JOIN fin_bills b ON b.bill_id = v.source_id
                          WHERE v.source_type = 'fin_bills' AND b.po_id IN ($in)", $poIds),
            );
        } elseif ($doc['doc_type'] === 'fin_bills') {
            $chain = array_merge(
                [['t' => 'fin_bills', 'id' => $doc['doc_id'], 'no' => $doc['doc_no'], 'at' => $doc['doc_date'], 'status' => $doc['status'], 'amount' => $doc['amount']]],
                Db::all("SELECT 'fin_vouchers' t, voucher_id id, voucher_no no, created_at at, status, net_amount amount FROM fin_vouchers WHERE source_type = 'fin_bills' AND source_id = ?", [$doc['doc_id']]),
            );
        }
        usort($chain, static fn ($a, $b) => strcmp((string) $a['at'], (string) $b['at']));

        return $chain;
    }

    /**
     * log_attachments(): the files on one document.
     *
     * @return list<array<string, mixed>>
     */
    public static function attachments(string $refType, string $refId): array
    {
        return Db::all('SELECT * FROM log_attachments WHERE ref_type = ? AND ref_id = ? ORDER BY created_at', [$refType, $refId]);
    }

    /**
     * An attachment the user may open with its absolute path, or null. Logs the download.
     *
     * @return array<string, mixed>|null
     */
    public function download(string $attachmentId): ?array
    {
        $file = Db::one('SELECT * FROM log_attachments WHERE attachment_id = ?', [$attachmentId]);
        if (! $file || ! $this->find($file['ref_type'], $file['ref_id'])) {
            return null;
        }
        $path = $this->uploads->resolve($file['file_path']);
        $this->audit->log('log1.document.download', ['attachment_id' => $file['attachment_id'], 'title' => $file['title']]);

        return $file + ['path' => $path];
    }

    /**
     * Stores an uploaded file on the document, optionally filing it in ADM records; returns true when filed there.
     *
     * @param array<string, mixed> $doc
     * @param array<string, string|null> $me
     */
    public function attach(array $doc, string $title, ?UploadedFile $upload, bool $fileInRecords, array $me): bool
    {
        if (! $upload) {
            throw new RuleViolation(__('Choose a file to upload.'));
        }
        $title = mb_substr($title, 0, 200) ?: self::TYPES[$doc['doc_type']].' '.$doc['doc_no'];
        $path = $this->uploads->store($upload, 'logistics', ['pdf', 'jpg', 'jpeg', 'png', 'docx'], 10485760);
        $original = mb_substr($upload->getClientOriginalName() ?: 'file', 0, 255);
        $size = (int) $upload->getSize();
        try {
            $recordId = Db::tx(static function () use ($doc, $title, $fileInRecords, $path, $original, $size, $me): ?string {
                $recordId = null;
                if ($fileInRecords) {
                    $recordId = (string) Str::uuid();
                    Db::exec(
                        "INSERT INTO records_documents (document_id, title, category, description, department_id, access, retention_years, created_by)
                             VALUES (?, ?, 'Form', ?, ?, 'Department', 10, ?)",
                        [$recordId, mb_substr($doc['doc_no'].' · '.$title, 0, 200), 'Filed from LOG1 '.self::TYPES[$doc['doc_type']], $doc['department_id'], $me['user_id']],
                    );
                    Db::exec(
                        'INSERT INTO records_versions (version_id, document_id, version_no, file_path, original_name, file_size, note, uploaded_by, uploaded_by_name) VALUES (?, ?, 1, ?, ?, ?, ?, ?, ?)',
                        [(string) Str::uuid(), $recordId, $path, $original, $size, 'From Logistics documents', $me['user_id'], $me['name']],
                    );
                }
                Db::exec(
                    'INSERT INTO log_attachments (attachment_id, ref_type, ref_id, title, file_path, original_name, file_size, record_document_id, uploaded_by, uploaded_by_name) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [(string) Str::uuid(), $doc['doc_type'], $doc['doc_id'], $title, $path, $original, $size, $recordId, $me['user_id'], $me['name']],
                );

                return $recordId;
            });
        } catch (Throwable $failure) {
            Storage::disk('private_files')->delete($path);
            throw $failure;
        }
        $this->audit->log('log1.document.attach', ['doc_no' => $doc['doc_no'], 'title' => $title, 'filed_in_records' => (bool) $recordId]);

        return (bool) $recordId;
    }

    /**
     * The register, filtered by type ('' all) and search text, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function list(string $type, string $q): array
    {
        [$where, $params] = $this->scope();
        $filters = [$where];
        $filterParams = $params;
        if ($type !== '') {
            $filters[] = 'd.doc_type = ?';
            $filterParams[] = $type;
        }
        if ($q !== '') {
            $filters[] = '(d.doc_no LIKE ? OR d.about LIKE ?)';
            array_push($filterParams, "%$q%", "%$q%");
        }

        return Db::all('SELECT d.*, dep.name AS department_name, (SELECT COUNT(*) FROM log_attachments a WHERE a.ref_type = d.doc_type AND a.ref_id = d.doc_id) AS files
                          FROM ('.self::union().') d LEFT JOIN departments dep ON dep.department_id = d.department_id
                         WHERE '.implode(' AND ', $filters).' ORDER BY d.doc_date DESC', $filterParams);
    }
}
