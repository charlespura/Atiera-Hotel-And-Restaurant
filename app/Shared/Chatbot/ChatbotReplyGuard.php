<?php

namespace App\Shared\Chatbot;

/** Enforces server-owned links and current-clock text after AI generation. */
final class ChatbotReplyGuard
{
    private ChatbotNavigation $navigation;

    private string $scope;

    public function __construct(ChatbotNavigation $navigation, string $scope)
    {
        $this->navigation = $navigation;
        $this->scope = $scope;
    }

    /**
     * @param array<string, int|string>|null $clock
     * @param array<mixed> $links
     * @return array<string, mixed>
     */
    public function filter(string $reply, array $links = [], ?array $clock = null): array
    {
        $verified = [];
        foreach ($links as $link) {
            if (is_array($link) && is_string($link['url'] ?? null) && $this->navigation->allows($link['url'], $this->scope)) {
                $verified[$link['url']] = $link;
            }
        }
        $catalog = $this->navigation->links($this->scope);
        $reply = preg_replace_callback('~https?://[^\s<>"\x27]+|(?<![\w:/])/(?!/)[A-Za-z0-9_][^\s<>"\x27]*~iu', function (array $match) use (&$verified, $catalog): string {
            $raw = $match[0];
            $candidate = rtrim($raw, ').,;!?*]`');
            $suffix = substr($raw, strlen($candidate));
            $parts = parse_url($candidate);
            if (! is_array($parts)) {
                return '(unavailable link)';
            }
            // Any accepted absolute URL is rewritten to a verified local path;
            // a generated hostname is never used as a navigation destination.
            $path = $parts['path'] ?? '';
            if (isset($parts['query'])) {
                $path .= '?'.$parts['query'];
            }
            if (isset($parts['fragment'])) {
                $path .= '#'.$parts['fragment'];
            }
            if (! $this->navigation->allows($path, $this->scope)) {
                return '(unavailable link)'.$suffix;
            }
            foreach ($catalog as $page => $entry) {
                if (($parts['path'] ?? '') === $entry['url']) {
                    $verified[$path] = ['page' => $page, 'title' => $entry['title'], 'url' => $path];
                    break;
                }
            }

            return $path.$suffix;
        }, $reply) ?? $reply;
        // Placeholder instructions never belong in an end-user answer.
        $reply = preg_replace('~\s*\(\s*replace\s+(?:with\s+)?(?:your\s+)?internal\s+URL[^)]*\)~iu', '', $reply) ?? $reply;
        // Drop a line that holds only a rejected link, whatever markup or line ending the model put around it.
        $reply = preg_replace('~^\h*(?:[-*]\h+)?(?:\**link\**\h*:\**\h*)?[<(\[`*]*\(unavailable link\)[>)\]`*.]*\h*\r?$~miu', '', $reply) ?? $reply;

        if ($clock !== null) {
            $reply = $this->removeCurrentClockClaims($reply);
            $reply = 'Date & time: '.$clock['display'].($reply === '' ? '' : "\n\n".$reply);
        }

        return ['reply' => trim($reply), 'links' => array_values($verified)];
    }

    private function removeCurrentClockClaims(string $reply): string
    {
        $kept = [];
        foreach (preg_split('/\R/u', $reply) ?: [] as $line) {
            $plain = trim(str_replace(['**', '__', '`'], '', $line));
            $hasTime = preg_match('/\b\d{1,2}:\d{2}(?::\d{2})?(?:\s*[ap]\.?m\.?)?\b/iu', $plain);
            $clockClaim = preg_match('~^(?:date(?:\s*(?:&|and)\s*time)?|time(?:\s*(?:&|and)\s*date)?|current\s+(?:date|time)|today[\x{2019}\x{27}]?s?\s+(?:date|time))\s*(?:\([^)]*\))?\s*[:\-]~iu', $plain)
                || ($hasTime && preg_match('~\b(?:current\s+(?:date|time)|local\s+time|as\s+of|it\s+is|it[\x{2019}\x{27}]s|today\s+is|date\s*(?:&|and)\s*time)\b~iu', $plain))
                || preg_match('~^(?:\d{4}-\d{2}-\d{2}\s+)?\d{1,2}:\d{2}(?::\d{2})?(?:\s*[ap]\.?m\.?)?(?:\s*\([^)]*\))?\s*$~iu', $plain);
            if (! $clockClaim) {
                $kept[] = $line;
            }
        }

        return trim(implode("\n", $kept));
    }
}
