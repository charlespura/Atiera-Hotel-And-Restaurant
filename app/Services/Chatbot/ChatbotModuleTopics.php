<?php

namespace App\Services\Chatbot;

/** Conservative whole-question shortcuts and small module tool schemas, across the entire system. */
final class ChatbotModuleTopics
{
    private const ALIASES = [
        'job_openings' => 'job openings|open jobs', 'requisitions' => 'requisitions|manpower requests',
        'applications' => 'job applications|hiring pipeline', 'interviews' => 'interviews', 'job_offers' => 'job offers',
        'onboarding_tasks' => 'onboarding tasks', 'probation_reviews' => 'probation reviews',
        'appraisals' => 'appraisals', 'recognitions' => 'recognitions',
        'courses' => 'courses|course catalog', 'course_enrollments' => 'course enrollments',
        'training_sessions' => 'training sessions', 'competency_assessments' => 'competency assessments',
        'succession_plans' => 'succession plans', 'document_requests' => 'document requests',
        'profile_change_requests' => 'profile change requests', 'announcements' => 'announcements',
        'overtime_requests' => 'overtime requests', 'official_business' => 'official business requests',
        'payslips' => 'payslips|released payslips', 'payroll_periods' => 'payroll periods',
        'benefit_plans' => 'benefit plans', 'benefit_enrollments' => 'benefit enrollments', 'separations' => 'separations',
        'headcount' => 'headcount', 'facilities' => 'facilities', 'facility_reservations' => 'facility bookings|facility reservations',
        'records' => 'document register', 'legal_matters' => 'legal matters|contracts and permits', 'visitors' => 'visitors',
        'purchase_requests' => 'purchase requests', 'purchase_orders' => 'purchase orders',
        'stock_levels' => 'stock levels|inventory stock', 'suppliers' => 'suppliers', 'work_orders' => 'work orders',
        'budgets' => 'budgets', 'payments' => 'payment vouchers', 'supplier_bills' => 'supplier bills',
        'receivables' => 'receivables|customer invoices', 'cash_position' => 'cash position',
        'hotel_rooms' => 'hotel rooms', 'occupancy' => 'occupancy', 'reservations' => 'hotel reservations',
        'housekeeping_tasks' => 'housekeeping tasks', 'guest_feedback' => 'guest feedback',
        'restaurant_sales' => 'restaurant sales', 'open_orders' => 'open orders|open restaurant orders',
        'restaurant_order_status' => 'restaurant order status', 'menu_items' => 'menu items|menu',
        'banquets' => 'banquets', 'trips' => 'trips', 'vehicles' => 'vehicles', 'fuel_logs' => 'fuel logs',
    ];

    /** @return list<array{label: string, question: string}> */
    public static function shortcuts(ChatbotAccess $access): array
    {
        $choices = [
            ['room.view', 'Hotel rooms', 'Show hotel rooms'],
            ['reservation.manage', 'Occupancy today', 'Show occupancy today'],
            ['housekeeping.view', 'Housekeeping', 'Show housekeeping tasks today'],
            ['pos.use', 'Open orders', 'Show open orders'],
            ['menu.manage', 'Menu', 'Show menu items'],
            ['pos.supervise', 'Restaurant sales', 'Show restaurant sales today'],
            ['inventory.view', 'Low stock', 'Show low stock'],
            ['purchase.order', 'Purchase orders', 'Show purchase orders'],
            ['budget.view', 'Budgets', 'Show budgets'],
            ['payables.manage', 'Supplier bills', 'Show supplier bills'],
            ['fleet.reports', 'Vehicles', 'Show vehicles'],
            ['trip.request', 'My trips', 'Show my trips'],
            ['facility.reserve', 'Facilities', 'Show facilities'],
        ];
        $shortcuts = [];
        foreach ($choices as [$permission, $label, $question]) {
            if ($access->has($permission)) {
                $shortcuts[] = compact('label', 'question');
            }
        }

        return $shortcuts;
    }

    /**
     * @param  array<int, array<string, mixed>>  $history
     * @return array<string, mixed>|null
     */
    public static function followup(string $question, array $history, string $today): ?array
    {
        $text = mb_strtolower(trim($question));
        if (! preg_match('/^(?:(?:and|what about|how about|paano naman|paano|sa) )?(today|tomorrow|yesterday|ngayon|bukas|kahapon|\d{4}-\d{2}-\d{2})[?.!]*$/Du', $text, $m)) {
            return null;
        }
        $context = ChatbotConversation::summary($history);
        $filters = $context['filters'] ?? [];
        // Replay only read-only module filters whose previous lookup actually had dates.
        if (($context['tool'] ?? '') !== 'get_module_records' || ! isset($filters['dataset'], $filters['start_date'], $filters['end_date']) || ! isset(self::ALIASES[$filters['dataset']])) {
            return null;
        }
        $date = self::date($m[1], $today);
        if ($date === null) {
            return null;
        }
        $filters['start_date'] = $date;
        $filters['end_date'] = $date;
        $filters['limit'] = 5;

        return ['kind' => 'module', 'tool' => 'get_module_records', 'page' => '', 'arguments' => $filters, 'language' => 'en', 'scope' => 'self'];
    }

    /** @return array<string, mixed>|null */
    public static function match(string $text, string $today): ?array
    {
        if (preg_match('/^(?:show |list |pakita |ilang |ilan )?(?:low stock|low stocks|stocks below reorder level)$/Du', $text)) {
            return ['kind' => 'module', 'tool' => 'get_module_records', 'page' => '',
                'arguments' => ['dataset' => 'stock_levels', 'status' => 'Low', 'limit' => 5], 'language' => 'en', 'scope' => 'self'];
        }
        $text = $text === 'my courses' ? 'my course enrollments' : $text;
        foreach (self::ALIASES as $dataset => $aliases) {
            // No free-form tail: combined requests, names and special filters stay on the AI path.
            $pattern = '~^(?:(?:show|list|count|pakita|ilan|how many)(?: me)?(?: ang)? )?(?:(my|our) )?(?:'.$aliases.')(?: (today|tomorrow|yesterday|ngayon|bukas|kahapon|\d{4}-\d{2}-\d{2}))?$~iu';
            if (! preg_match($pattern, $text, $matches) || $dataset === 'restaurant_order_status') {
                continue;
            }
            if (($matches[1] ?? '') === 'our') {
                return null; // Department versus all-access scope needs clarification.
            }
            if (($matches[1] ?? '') === 'my' && ! in_array($dataset, ['course_enrollments', 'training_sessions', 'competency_assessments', 'document_requests', 'profile_change_requests', 'overtime_requests', 'official_business', 'payslips', 'benefit_enrollments', 'separations', 'appraisals', 'onboarding_tasks', 'requisitions', 'work_orders', 'purchase_requests', 'trips'], true)) {
                return null;
            }
            $arguments = ['dataset' => $dataset, 'limit' => 5];
            if (($matches[1] ?? '') === 'my') {
                $arguments['self_only'] = true;
            }
            if ($dataset === 'payslips' && str_contains($text, 'released')) {
                $arguments['status'] = 'Released';
            }
            if (! empty($matches[2])) {
                if (in_array($dataset, ['job_openings', 'courses', 'succession_plans', 'benefit_plans', 'headcount', 'facilities', 'stock_levels', 'suppliers', 'cash_position', 'hotel_rooms', 'menu_items', 'vehicles'], true)) {
                    return null;
                }
                $date = self::date($matches[2], $today);
                if ($date === null) {
                    return null;
                }
                $arguments += ['start_date' => $date, 'end_date' => $date];
            }

            return ['kind' => 'module', 'tool' => 'get_module_records', 'page' => '', 'arguments' => $arguments,
                'language' => preg_match('/pakita|ilan|ngayon|bukas|kahapon/u', $text) ? 'tl' : 'en', 'scope' => 'self'];
        }

        return null;
    }

    private static function date(string $value, string $today): ?string
    {
        $offset = ['today' => 0, 'ngayon' => 0, 'tomorrow' => 1, 'bukas' => 1, 'yesterday' => -1, 'kahapon' => -1];
        if (isset($offset[$value])) {
            return (new \DateTimeImmutable($today, new \DateTimeZone('Asia/Manila')))->modify($offset[$value].' days')->format('Y-m-d');
        }
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $parsed && $parsed->format('Y-m-d') === $value ? $value : null;
    }

    /**
     * @param  list<array<string, mixed>>  $definitions
     * @return list<array<string, mixed>>
     */
    public static function narrowDefinitions(array $definitions, string $question): array
    {
        foreach ($definitions as &$definition) {
            if (($definition['function']['name'] ?? '') !== 'get_module_records') {
                continue;
            }
            $names = $definition['function']['parameters']['properties']['dataset']['enum'] ?? [];
            $matches = array_values(array_filter($names, static function ($name) use ($question): bool {
                $aliases = self::ALIASES[$name] ?? str_replace('_', ' ', $name);

                return preg_match('~\b(?:'.$aliases.'|'.preg_quote($name, '~').')\b~iu', $question) === 1;
            }));
            // Broad words identify a module even when no exact dataset name appears.
            $exactMatches = $matches;
            $groups = [
                '~room|hotel|booking|guest|housekeep|reserv|kuwarto~i' => ['hotel_rooms', 'occupancy', 'reservations', 'housekeeping_tasks', 'guest_feedback'],
                '~restaurant|menu|order|kitchen|sales|banquet|pagkain|benta~i' => ['menu_items', 'open_orders', 'restaurant_order_status', 'restaurant_sales', 'banquets'],
                '~stock|inventory|supplier|purchase|maintenance|imbentaryo~i' => ['stock_levels', 'suppliers', 'purchase_orders', 'purchase_requests', 'work_orders'],
                '~budget|invoice|cash|bill|payment|receivable|finance~i' => ['budgets', 'payments', 'supplier_bills', 'receivables', 'cash_position'],
                '~fleet|vehicle|trip|fuel|sasakyan|biyahe~i' => ['trips', 'vehicles', 'fuel_logs'],
                '~course|training|learn|competenc|succession|document|announcement~i' => ['courses', 'course_enrollments', 'training_sessions', 'competency_assessments', 'succession_plans', 'document_requests', 'announcements'],
                '~hire|hiring|recruit|job|applica|interview|onboard|appraisal|probation~i' => ['job_openings', 'requisitions', 'applications', 'interviews', 'job_offers', 'onboarding_tasks', 'appraisals'],
                '~payroll|payslip|benefit|separation~i' => ['payslips', 'payroll_periods', 'benefit_plans', 'benefit_enrollments', 'separations'],
                '~facilit|permit|contract|visitor|legal|record~i' => ['facilities', 'facility_reservations', 'legal_matters', 'visitors', 'records'],
            ];
            foreach ($groups as $pattern => $datasets) {
                if (preg_match($pattern, $question) && array_intersect($exactMatches, $datasets) === []) {
                    $matches = array_merge($matches, array_intersect($names, $datasets));
                }
            }
            if ($matches) {
                $names = array_values(array_unique($matches));
                $definition['function']['parameters']['properties']['dataset']['enum'] = $names;
            }
            $definition['function']['description'] = 'Read live permission-scoped system records. Datasets: '.implode(', ', $names).'. Exact totals, status_counts, sums and limited rows; obey note and date_range. Private pay/claim/contract amounts and contacts excluded. employee_name filters person, item, guest, supplier, outlet, vehicle or department. Link related_page with get_navigation_link.';
        }
        unset($definition);

        return $definitions;
    }
}
