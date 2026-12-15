<?php

namespace App\Services\Chatbot;

/**
 * "How do I...?" answered from the System Help guides (resources/data/help-guides.php), with no AI request.
 *
 * A guide is shown only when its topic words and its action (add, edit, remove) fit the question and the user holds one
 * of the guide's permissions. The steps, links and permissions come from the guide itself; the alias file
 * (resources/data/chatbot-guide-aliases.php) only decides which guide a wording points to. When a question clearly
 * asks how to do something and no verified guide covers it, the reply says so and links the right page instead of
 * inventing steps. Live records ("what is the status of my claim") and changes ("create a claim for me") never come here.
 *
 * @phpstan-type Guide array{title: string, who: string, steps: list<string>, notes: list<string>, permissions: list<string>, page: string, action: string, topics: list<string>}
 * @phpstan-type Answer array{reply: string, links: list<array<string, mixed>>, kind: string, language: string}
 */
final class ChatbotGuides
{
    /** The whole question must ask for instructions, not for a record or a policy. */
    private const HOW_TO = '~(?<![\p{L}\p{N}])(?:paano|pano|paanong|panong|how (?:do|can|could|should|would|to)|saan|where (?:do|can|could|should|to)|steps? (?:to|for|sa|para)|guide (?:to|for|sa|para)|tutorial|turuan|ituro|hakbang|ano ang (?:steps?|proseso))(?![\p{L}\p{N}])~u';

    /** Questions about rules, amounts or reasons belong to the policy search, not to a guide. */
    private const CONCEPT = '~(?<![\p{L}\p{N}])(?:compute|calculate|computation|formula|policy|patakaran|bakit|why)(?![\p{L}\p{N}])~u';

    private const PREFIX = '(?:(?:mag|pag|nag|mang|pang|ma|i)\s?)?';

    private const ACTIONS = [
        'remove' => 'delete|remove|erase|deactivate|disable|terminate|turn off|tanggalin|tanggal|burahin|bura|alisin|alis',
        'edit' => 'edit|update|change|modify|correct|fix|baguhin|bago|palitan|palit|ayusin|ayos',
        'create' => 'add|create|new|file|submit|make|request|apply|book|register|pre register|report|enter|record|reserve|gumawa|gagawa|gawa|dagdag|dagdagan|lagay|sumite|sumite|hain|ihain',
    ];

    private const ACTION_LABELS = ['create' => 'adding or filing', 'edit' => 'changing', 'remove' => 'removing'];

    /** @var list<Guide>|null */
    private static ?array $catalog = null;

    public function __construct(private ChatbotNavigation $navigation, private ?ChatbotAccess $access = null) {}

    /** @return Answer|null */
    public function answer(string $question, string $scope): ?array
    {
        $text = self::normalize($question);
        if ($text === '' || ! preg_match(self::HOW_TO, $text) || preg_match(self::CONCEPT, $text)) {
            return null;
        }
        $language = preg_match('~(?<![\p{L}\p{N}])(?:paano|pano|paanong|panong|saan|turuan|ituro|hakbang|ako|ko|ng|sa|mag|para)(?![\p{L}\p{N}])~u', $text) ? 'tl' : 'en';
        $action = self::action($text);

        /** @var list<array{int, Guide}> $fits */
        $fits = [];
        /** @var list<array{int, Guide}> $otherAction */
        $otherAction = [];
        foreach (self::catalog() as $guide) {
            $score = self::topicScore($text, $guide['topics']);
            if ($score === 0) {
                continue;
            }
            if ($guide['action'] === 'use' || $action === null) {
                $fits[] = [$score, $guide];
            } elseif ($guide['action'] === $action) {
                $fits[] = [$score + 5, $guide];
            } else {
                $otherAction[] = [$score, $guide];
            }
        }
        usort($fits, static fn (array $a, array $b): int => $b[0] <=> $a[0]);

        if ($fits !== []) {
            $best = $fits[0];
            $tied = array_values(array_filter($fits, static fn (array $fit): bool => $fit[0] === $best[0]));
            if (count($tied) > 1) {
                return $this->choose(array_column($tied, 1), $language);
            }

            return $this->guide($best[1], $scope, $language, $action !== null);
        }
        if ($otherAction !== []) {
            usort($otherAction, static fn (array $a, array $b): int => $b[0] <=> $a[0]);

            return $this->missing($otherAction[0][1]['page'], $scope, $language, $action);
        }
        $page = $this->pageNamedIn($text, $scope);

        return $page === null ? null : $this->missing($page, $scope, $language, $action);
    }

    /**
     * @param  Guide  $guide
     * @return Answer|null
     */
    private function guide(array $guide, string $scope, string $language, bool $explicitAction): ?array
    {
        if ($guide['permissions'] !== [] && ! $this->holdsAny($guide['permissions'])) {
            // Without a clear action the question may be about how a rule works: leave it to the policy search.
            if (! $explicitAction) {
                return null;
            }
            $reply = $language === 'tl'
                ? 'Walang access ang account mo para sa “'.$guide['title'].'”. Makipag-ugnayan sa HR o sa inyong administrator para sa tamang access.'
                : 'Your account does not have access for “'.$guide['title'].'”. Contact HR or your administrator for the right access.';

            return ['reply' => $reply, 'links' => [], 'kind' => 'guide_denied', 'language' => $language];
        }
        $lines = [($language === 'tl' ? 'Mga hakbang: ' : 'How to: ').$guide['title'], ($language === 'tl' ? 'Para kanino: ' : 'For: ').$guide['who'], ''];
        foreach ($guide['steps'] as $number => $step) {
            $lines[] = ($number + 1).'. '.self::plain($step);
        }
        if ($guide['notes'] !== []) {
            $lines[] = '';
            $lines[] = $language === 'tl' ? 'Dapat malaman:' : 'Good to know:';
            foreach ($guide['notes'] as $note) {
                $lines[] = '• '.self::plain($note);
            }
        }
        if ($guide['permissions'] !== []) {
            $lines[] = '';
            $lines[] = ($language === 'tl' ? 'Kailangan ng access (isa lang): ' : 'Access needed (any one): ').implode(', ', $guide['permissions']);
        }
        $lines[] = '';
        $lines[] = $language === 'tl'
            ? 'Gabay lang ito; walang binago sa pagsagot na ito. Ang mga pangalan ng button at page ay nasa English.'
            : 'This is a guide only; answering this question changed nothing.';

        return ['reply' => implode("\n", $lines), 'links' => $this->links([$guide['page'], 'help'], $scope), 'kind' => 'guide', 'language' => $language];
    }

    /**
     * Two guides fit equally well: ask rather than guess.
     *
     * @param  list<Guide>  $guides
     * @return Answer
     */
    private function choose(array $guides, string $language): array
    {
        $titles = array_map(static fn (array $guide): string => '• '.$guide['title'], array_slice($guides, 0, 4));
        $reply = ($language === 'tl' ? "Alin sa mga gabay na ito ang ibig mong sabihin? Itanong ulit gamit ang pamagat.\n" : "Which of these guides do you mean? Ask again using its title.\n").implode("\n", $titles);

        return ['reply' => $reply, 'links' => [], 'kind' => 'guide_choice', 'language' => $language];
    }

    /**
     * No verified guide for this: say so and point to the page, never write steps.
     *
     * @return Answer
     */
    private function missing(string $page, string $scope, string $language, ?string $action): array
    {
        $links = $this->links([$page, 'help'], $scope);
        $what = $action === null ? '' : ' '.self::ACTION_LABELS[$action];
        $reply = $language === 'tl'
            ? 'Wala pa akong verified na step-by-step na gabay para diyan, kaya hindi ako gagawa ng mga hakbang. Buksan ang pinakamalapit na page gamit ang link sa ibaba; may mga gabay din sa System Help.'
            : 'I do not have a verified step-by-step guide for'.($what === '' ? ' that' : $what.' that').', so I will not make up steps. Open the closest page with the link below; System Help lists the guides that exist.';
        if (count($links) === 1 && $links[0]['page'] === 'help') {
            $reply = $language === 'tl'
                ? 'Wala pa akong verified na gabay para diyan, o hindi bukas sa account mo ang page. Tingnan ang System Help para sa mga gabay na mayroon.'
                : 'I do not have a verified guide for that, or the page is not open to your account. System Help lists the guides that exist.';
        }

        return ['reply' => $reply, 'links' => $links, 'kind' => 'guide_missing', 'language' => $language];
    }

    /**
     * Links the user may open, in order; a page outside their access is simply left out.
     *
     * @param  list<string>  $pages
     * @return list<array<string, mixed>>
     */
    private function links(array $pages, string $scope): array
    {
        $links = [];
        foreach ($pages as $page) {
            $link = $this->navigation->resolve($page, $scope);
            if ($link['success']) {
                $links[] = $link;
            }
        }

        return $links;
    }

    /** @param  list<string>  $permissions */
    private function holdsAny(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->access?->has($permission)) {
                return true;
            }
        }

        return false;
    }

    /** A module page whose own keywords (4+ letters) appear in the question, when exactly one fits best and may be opened. */
    private function pageNamedIn(string $text, string $scope): ?string
    {
        $scores = [];
        foreach ((require resource_path('data/hr-module-pages.php')) as $page => [, $keywords]) {
            foreach ($keywords as $keyword) {
                if (mb_strlen($keyword) >= 4 && preg_match('~(?<![\p{L}\p{N}])'.preg_quote(mb_strtolower($keyword), '~').'(?![\p{L}\p{N}])~u', $text)) {
                    $scores[$page] = ($scores[$page] ?? 0) + mb_strlen($keyword);
                }
            }
        }
        arsort($scores);
        $top = array_slice($scores, 0, 2, true);
        if ($top === [] || (count($top) === 2 && array_values($top)[0] === array_values($top)[1])) {
            return null;
        }
        $page = (string) array_key_first($top);

        return $this->navigation->resolve($page, $scope)['success'] ? $page : null;
    }

    private static function action(string $text): ?string
    {
        foreach (self::ACTIONS as $action => $verbs) {
            if (preg_match('~(?<![\p{L}\p{N}])'.self::PREFIX.'(?:'.$verbs.')(?![\p{L}\p{N}])~u', $text)) {
                return $action;
            }
        }

        return null;
    }

    /** @param  list<string>  $topics */
    private static function topicScore(string $text, array $topics): int
    {
        $score = 0;
        foreach ($topics as $topic) {
            if (preg_match('~(?<![\p{L}\p{N}])(?:'.$topic.')(?![\p{L}\p{N}])~u', $text, $match)) {
                $score += mb_strlen($match[0]);
            }
        }

        return $score;
    }

    public static function normalize(string $question): string
    {
        $text = mb_strtolower(trim($question));
        $text = str_replace(['’', '‘'], "'", $text);
        $text = preg_replace('~[\p{Pd}_/]+~u', ' ', $text) ?? $text;
        $text = preg_replace("~[^\p{L}\p{N}' ]+~u", ' ', $text) ?? $text;

        return trim(preg_replace('~\s+~u', ' ', $text) ?? $text);
    }

    private static function plain(string $html): string
    {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * Every System Help guide with its alias entry; a guide without one is never offered by the chatbot.
     *
     * @return list<Guide>
     */
    public static function catalog(): array
    {
        if (self::$catalog !== null) {
            return self::$catalog;
        }
        $aliases = require resource_path('data/chatbot-guide-aliases.php');
        $catalog = [];
        foreach (require resource_path('data/help-guides.php') as $guides) {
            foreach ($guides as [$title, $who, $steps, $notes, $permissions]) {
                if (! isset($aliases[$title])) {
                    continue;
                }
                [$page, $action, $topics] = $aliases[$title];
                $catalog[] = compact('title', 'who', 'steps', 'notes', 'permissions', 'page', 'action', 'topics');
            }
        }

        return self::$catalog = $catalog;
    }
}
