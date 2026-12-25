<?php

namespace App\Shared\Chatbot;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use UnexpectedValueException;

/**
 * Small, local document retriever. Documents stay on disk; only matching chunks
 * are sent to the chatbot provider. No embeddings or database extensions needed.
 */
final class KnowledgeRetriever
{
    private string $directory;

    /** @var list<array<string, mixed>>|null */
    private ?array $chunks = null;

    private const MAX_FILE_BYTES = 524288;

    private const MAX_FILES = 200;

    private const MAX_CHUNKS = 2000;

    private const CHUNK_CHARACTERS = 1600;

    /**
     * Review status a document declares with a `Status:` line. Anything other than
     * "approved" is shown to users so a sample or summary is never mistaken for
     * an HR-approved company rule.
     */
    public const STATUS_LABELS = [
        'approved' => '',
        'guide' => '',
        'sample' => 'Sample policy, not yet HR-approved',
        'draft' => 'Draft, not yet HR-approved',
        'reference' => 'Legal reference summary, not legal advice',
    ];

    /**
     * Employees ask in English, Tagalog and Taglish with different words for the
     * same thing. Matching phrases add the canonical search terms to the query.
     */
    private const QUERY_EXPANSIONS = [
        '/\\b(rest ?days?|day ?offs?|off ?days?|pahinga|walang pasok|restday)\\b/u' => 'rest day off',
        '/\\b(liban|lumiban|absent|absences|hindi pumasok|di pumasok|absen)\\b/u' => 'absence absent attendance',
        '/\\b(late|tardy|tardiness|nahuli|huli|lates|undertime)\\b/u' => 'tardiness late attendance grace',
        '/\\b(ot|overtime|obertaym|sobra sa oras)\\b/u' => 'overtime premium pay',
        '/\\b(sahod|sweldo|suweldo|pasahod|payroll|pay ?slip|payslip)\\b/u' => 'pay salary payroll',
        '/\\b(bakasyon|vacation|vl|leave credits?)\\b/u' => 'leave vacation',
        '/\\b(sakit|may sakit|sick|sl|nagkasakit)\\b/u' => 'sick leave',
        '/\\b(holiday|pista opisyal|pista|regular holiday|special day|walang pasok na holiday)\\b/u' => 'holiday pay',
        '/\\b(13th month|thirteenth month|ika-13|13th)\\b/u' => 'thirteenth month pay',
        '/\\b(night ?diff|night shift|gabi|panggabi|night differential)\\b/u' => 'night shift differential',
        '/\\b(manganganak|nanganak|buntis|maternity|panganganak)\\b/u' => 'maternity leave',
        '/\\b(paternity|tatay|asawa nanganak)\\b/u' => 'paternity leave',
        '/\\b(solo parent|single parent|nag-iisang magulang)\\b/u' => 'solo parent leave',
        '/\\b(resibo|receipt|gastos|reimburse|reimbursement|refund|pamasahe|expense)\\b/u' => 'claim reimbursement receipt expense',
        '/\\b(iskedyul|schedule|sched|pasok|shift)\\b/u' => 'schedule shift',
        '/\\b(service charge|tip|tips|sc)\\b/u' => 'service charge distribution',
        '/\\b(harass|harassment|bastos|binastos|bullying|bully|abuse|discrimination|reklamo|complaint|grievance)\\b/u' => 'harassment complaint grievance confidential report',
        '/\\b(privacy|personal data|data privacy|groq|ai provider|ipinapadala|data mo)\\b/u' => 'privacy data chatbot provider',
        '/\\b(trabaho|job openings?|hiring|bakante|vacancy|vacancies|careers?|applicants?)\\b/u' => 'careers apply job application',
        '/\\b(resign|mag-?resign|resignation|aalis na|quit|clearance)\\b/u' => 'resignation clearance separation',
        '/\\b(benepisyo|benefits?|hmo|insurance)\\b/u' => 'benefits enrollment',
        '/\\b(kurso|courses?|lms|seminar|certificates?)\\b/u' => 'courses learning training',
        '/\\b(coe|certificate of employment|2316|itr|cert|katibayan)\\b/u' => 'document request coe certificate employment',
        '/\\b(ob|official business|field work|lakad)\\b/u' => 'official business',
        '/\\b(half ?day|kalahating araw|halfday)\\b/u' => 'half-day leave',
        '/\\b(13th|thirteenth|ika-13|bonus)\\b/u' => '13th-month pay',
        '/\\b(memo|announcement|anunsyo|policy|patakaran)\\b/u' => 'announcements policies',
        '/\\b(room|function hall|projector|van|book|reserve|reservation|kwarto)\\b/u' => 'facilities booking reservation',
        '/\\b(visitor|bisita|guest pass|supplier visit|delivery)\\b/u' => 'visitors front desk',
        '/\\b(permit|license|contract|kontrata|case|kaso)\\b/u' => 'legal contracts permits cases',
        '/\\b(records?|archive|archived|dokumento|rekord|retention)\\b/u' => 'documents records register',
    ];

    public function __construct(string $directory)
    {
        $this->directory = rtrim($directory, DIRECTORY_SEPARATOR);
    }

    /** @return list<array<string, mixed>> id, title, content, source and status */
    public function search(string $query, int $limit = 4): array
    {
        $query = substr($query, 0, 8000);
        $queryTerms = array_keys(array_count_values($this->tokenize($query.' '.$this->expand($query))));
        if (! $queryTerms || $limit < 1) {
            return [];
        }

        $chunks = $this->loadChunks();
        if (! $chunks) {
            return [];
        }

        $documentFrequency = [];
        $totalLength = 0;
        foreach ($chunks as $chunk) {
            $totalLength += $chunk['length'];
            foreach ($queryTerms as $term) {
                if (isset($chunk['terms'][$term])) {
                    $documentFrequency[$term] = ($documentFrequency[$term] ?? 0) + 1;
                }
            }
        }

        $count = count($chunks);
        $averageLength = max(1, $totalLength / $count);
        $ranked = [];
        foreach ($chunks as $chunk) {
            $score = 0.0;
            foreach ($queryTerms as $term) {
                $frequency = $chunk['terms'][$term] ?? 0;
                if (! $frequency) {
                    continue;
                }
                $documentCount = $documentFrequency[$term];
                $inverseFrequency = log(1 + ($count - $documentCount + 0.5) / ($documentCount + 0.5));
                $normalizer = $frequency + 1.2 * (0.25 + 0.75 * $chunk['length'] / $averageLength);
                $score += $inverseFrequency * ($frequency * 2.2 / $normalizer);
                if (isset($chunk['title_terms'][$term])) {
                    $score += $inverseFrequency * 0.75;
                }
            }
            if ($score > 0) {
                $ranked[] = ['score' => $score, 'chunk' => $chunk];
            }
        }

        usort($ranked, static function (array $left, array $right): int {
            return ($right['score'] <=> $left['score']) ?: strcmp($left['chunk']['id'], $right['chunk']['id']);
        });

        $results = [];
        foreach (array_slice($ranked, 0, min($limit, 8)) as $item) {
            $chunk = $item['chunk'];
            $results[] = array_intersect_key($chunk, array_flip(['id', 'title', 'content', 'source', 'status']));
        }

        return $results;
    }

    /** @return list<array<string, mixed>> */
    private function loadChunks(): array
    {
        if ($this->chunks !== null) {
            return $this->chunks;
        }
        $this->chunks = [];
        $root = realpath($this->directory);
        if ($root === false || ! is_dir($root) || ! is_readable($root)) {
            return [];
        }

        $files = [];
        try {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                $path = $file->getPathname();
                $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($path, strlen($root) + 1));
                if (! $file->isFile() || $file->isLink() || preg_match('~(^|/)\.|(^|/)readme(?:\.|$)~i', $relative)) {
                    continue;
                }
                if (! preg_match('/\.(md|txt)$/i', $relative) || $file->getSize() > self::MAX_FILE_BYTES) {
                    continue;
                }
                $realPath = $file->getRealPath();
                if ($realPath === false || strpos($realPath, $root.DIRECTORY_SEPARATOR) !== 0) {
                    continue;
                }
                $files[$relative] = $realPath;
                if (count($files) >= self::MAX_FILES) {
                    break;
                }
            }
        } catch (UnexpectedValueException $exception) {
            // A missing/unreadable knowledge folder must not break live data tools.
            return [];
        }
        ksort($files);

        foreach ($files as $relative => $path) {
            $text = @file_get_contents($path, false, null, 0, self::MAX_FILE_BYTES);
            if ($text === false || trim($text) === '') {
                continue;
            }
            $text = str_replace(["\r\n", "\r"], "\n", $text);
            $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;
            $title = ucwords(str_replace(['-', '_'], ' ', pathinfo($relative, PATHINFO_FILENAME)));
            if (preg_match('/^#\s+(.+)$/m', $text, $match)) {
                $title = trim($match[1]);
            }
            $source = 'resources/chatbot/knowledge/'.$relative;
            if (preg_match('/^Source:\s*(\S+)\s*$/mi', $text, $match)) {
                $candidate = $match[1];
                // Citations must remain internal; documents cannot introduce URLs
                // with schemes, traversal, query strings or executable link text.
                if (preg_match('~^/?[a-zA-Z0-9][a-zA-Z0-9_./-]*(?:#[a-zA-Z0-9_-]+)?$~D', $candidate)
                    && strpos($candidate, '..') === false && strpos($candidate, '//') === false) {
                    $source = $candidate;
                }
                $text = preg_replace('/^Source:\s*\S+\s*\n?/mi', '', $text) ?? $text;
            }
            $status = 'guide';
            if (preg_match('/^Status:\s*([a-z]+)\b.*$/mi', $text, $match)) {
                $declared = strtolower($match[1]);
                // Unknown values fall back to "draft" so they are never presented as approved.
                $status = array_key_exists($declared, self::STATUS_LABELS) ? $declared : 'draft';
                $text = preg_replace('/^Status:.*\n?/mi', '', $text, 1) ?? $text;
            }

            foreach ($this->splitDocument($text) as $index => $section) {
                $chunkTitle = $title.($section['heading'] !== '' && $section['heading'] !== $title ? ' — '.$section['heading'] : '');
                $terms = array_count_values($this->tokenize($chunkTitle.' '.$section['content']));
                if (! $terms) {
                    continue;
                }
                $this->chunks[] = [
                    'id' => substr(hash('sha256', $relative.':'.$index.':'.$section['content']), 0, 16),
                    'title' => $chunkTitle,
                    'content' => $section['content'],
                    'source' => $source,
                    'status' => $status,
                    'terms' => $terms,
                    'title_terms' => array_count_values($this->tokenize($chunkTitle)),
                    'length' => array_sum($terms),
                ];
                if (count($this->chunks) >= self::MAX_CHUNKS) {
                    return $this->chunks;
                }
            }
        }

        return $this->chunks;
    }

    /**
     * Split on headings and paragraphs so a citation contains useful context.
     *
     * @return list<array<string, string>>
     */
    private function splitDocument(string $text): array
    {
        $chunks = [];
        $heading = '';
        $buffer = '';
        foreach (preg_split('/\n\s*\n/', trim($text)) ?: [] as $paragraph) {
            // Handle adjacent Markdown headings even when a document omits blank lines.
            foreach (preg_split('/\n(?=#{1,6}\s)/', $paragraph) ?: [] as $block) {
                if (preg_match('/^#{1,6}\s+([^\n]+)(?:\n(.*))?$/s', trim($block), $match)) {
                    if ($buffer !== '') {
                        $chunks[] = ['heading' => $heading, 'content' => $buffer];
                        $buffer = '';
                    }
                    $heading = trim($match[1]);
                    $block = trim($match[2] ?? '');
                }
                if ($block === '') {
                    continue;
                }
                // Word wrapping also bounds a very large paragraph or list.
                foreach (explode("\n", wordwrap(trim($block), self::CHUNK_CHARACTERS, "\n", true)) as $line) {
                    if ($buffer !== '' && strlen($buffer) + strlen($line) + 1 > self::CHUNK_CHARACTERS) {
                        $chunks[] = ['heading' => $heading, 'content' => $buffer];
                        $buffer = '';
                    }
                    $buffer .= ($buffer === '' ? '' : "\n").$line;
                }
            }
        }
        if ($buffer !== '') {
            $chunks[] = ['heading' => $heading, 'content' => $buffer];
        }

        return $chunks;
    }

    /** Canonical terms for synonyms and Tagalog phrases found in the question. */
    private function expand(string $query): string
    {
        $lower = function_exists('mb_strtolower') ? mb_strtolower($query, 'UTF-8') : strtolower($query);
        $terms = [];
        foreach (self::QUERY_EXPANSIONS as $pattern => $expansion) {
            if (preg_match($pattern, $lower)) {
                $terms[] = $expansion;
            }
        }

        return implode(' ', $terms);
    }

    /** @return list<string> */
    private function tokenize(string $text): array
    {
        $text = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
        $words = preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        static $stopWords = null;
        if ($stopWords === null) {
            $stopWords = array_flip(explode(' ', 'a an and are as at be been but by can could do does for from had has have how i if in into is it its me my of on or our please so that the their them there these they this to us was we were what when where which who will with would you your about tell show find get ako ang mga ng ko paano sa'));
        }
        $aliases = ['reimbursement' => 'claim', 'reimbursements' => 'claim', 'claims' => 'claim', 'vacation' => 'leave', 'schedules' => 'schedule', 'scheduling' => 'schedule', 'clocking' => 'clock'];
        $tokens = [];
        foreach ($words as $word) {
            if (isset($stopWords[$word]) || strlen($word) < 2) {
                continue;
            }
            if (isset($aliases[$word])) {
                $word = $aliases[$word];
            } elseif (strlen($word) > 4 && substr($word, -3) === 'ies') {
                $word = substr($word, 0, -3).'y';
            } elseif (strlen($word) > 4 && substr($word, -1) === 's' && substr($word, -2) !== 'ss' && substr($word, -2) !== 'us') {
                $word = substr($word, 0, -1);
            }
            $tokens[] = $word;
        }

        return $tokens;
    }
}
