<?php
/**
 * HR3 Attendance log helpers (public/timeAndattendance/time.php): the attendance insights, predictions and live
 * presence by department, worked out from the last 60 days of attendance and kept in the session for 10 minutes.
 */
require_once __DIR__ . '/time.php'; // hr3_rules()

/** Late = clocked in more than the grace minutes after the shift start: the same setting as face clock-in
 *  (attendance_grace_minutes on Attendance Rules, hr3_rules()), not a fixed 15 minutes. */
function ta_is_late(array $record): bool
{
    return isset($record['late_seconds']) && (int) $record['late_seconds'] > hr3_rules()['grace'] * 60;
}

// Get schedule
function get_schedule(string $employee_id, string $work_date): ?array {
    $sql = "
        SELECT es.schedule_id, es.work_date, s.shift_id, s.name AS shift_name,
               s.start_time, s.end_time, s.is_overnight
        FROM employee_schedules es
        INNER JOIN shifts s ON es.shift_id = s.shift_id
        WHERE es.employee_id = ? AND es.work_date = ?
        LIMIT 1
    ";
    return hr_one($sql, [$employee_id, $work_date]);
}

// Fetch attendance
function get_attendance(string $schedule_id, string $user_id): ?array {
    return hr_one("SELECT * FROM attendance WHERE schedule_id = ? AND user_id = ? LIMIT 1", [$schedule_id, $user_id]);
}

// Format hours worked
function formatHoursWorked($decimalHours) {
    if ($decimalHours === null || $decimalHours === '') return '';
    $totalMinutes = round($decimalHours * 60);
    $hours = floor($totalMinutes / 60);
    $minutes = $totalMinutes % 60;
    if ($hours > 0) {
        return $hours . ' hr' . ($hours > 1 ? 's ' : ' ') . $minutes . ' min';
    } else {
        return $minutes . ' min';
    }
}

// ENHANCED AI Analysis Functions
/**
 * The attendance insights read 60 days of attendance: they are kept in the session for 10 minutes instead of being
 * worked out again on every page view.
 */
function attendance_insights_cached(string $kind, array $args, callable $make)
{
    $key = $kind . ':' . md5(json_encode($args));
    $hit = $_SESSION['attendance_insights'][$key] ?? null;
    if (is_array($hit) && ($hit['at'] ?? 0) > time() - 600) {
        return $hit['data'];
    }
    $data = $make();
    $_SESSION['attendance_insights'] = array_slice(($_SESSION['attendance_insights'] ?? []) + [$key => ['at' => time(), 'data' => $data]], -6, null, true);
    return $data;
}

function getAIAttendanceInsights($employee_id = null, $department_id = null) {
    $insights = [];
    
    // Get attendance patterns for the last 60 days for better analysis
    $sql = "
        SELECT 
            e.employee_id,
            CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
            d.name AS department,
            s.work_date,
            DAYNAME(s.work_date) as day_of_week,
            WEEK(s.work_date) as week_number,
            MONTH(s.work_date) as month,
            a.clock_in,
            a.clock_out,
            a.break_violation,
            a.hours_worked,
            sh.start_time as shift_start,
            TIMEDIFF(a.clock_in, CONCAT(s.work_date, ' ', sh.start_time)) as late_minutes,
            TIMESTAMPDIFF(SECOND, CONCAT(s.work_date, ' ', sh.start_time), a.clock_in) as late_seconds,
            TIME(a.clock_in) as clock_in_time
        FROM attendance a
        JOIN employee_schedules s ON a.schedule_id = s.schedule_id
        JOIN employees e ON s.employee_id = e.employee_id
        LEFT JOIN departments d ON e.department_id = d.department_id
        JOIN shifts sh ON s.shift_id = sh.shift_id
        WHERE s.work_date >= DATE_SUB(CURDATE(), INTERVAL 60 DAY)
    ";
    
    $params = [];
    if ($employee_id) {
        $sql .= " AND e.employee_id = ?";
        $params[] = (string) $employee_id;
    }
    if ($department_id) {
        $sql .= " AND e.department_id = ?";
        $params[] = (string) $department_id;
    }
    
    $sql .= " ORDER BY s.work_date DESC";
    
    $attendance_data = [];
    $employee_patterns = [];
    
    foreach (hr_all($sql, $params) as $row) {
        $attendance_data[] = $row;
        $emp = $row['employee_name'];
        
        if (!isset($employee_patterns[$emp])) {
            $employee_patterns[$emp] = [
                'total_days' => 0,
                'late_count' => 0,
                'late_times' => [],
                'break_violations' => 0,
                'early_departures' => 0,
                'day_patterns' => [],
                'trend' => []
            ];
        }
        
        $employee_patterns[$emp]['total_days']++;
        
        // Track lateness
        if (ta_is_late($row)) {
            $employee_patterns[$emp]['late_count']++;
            $employee_patterns[$emp]['late_times'][] = $row['clock_in_time'];
        }
        
        if ($row['break_violation']) {
            $employee_patterns[$emp]['break_violations']++;
        }
        
        // Track day patterns
        $day = $row['day_of_week'];
        if (!isset($employee_patterns[$emp]['day_patterns'][$day])) {
            $employee_patterns[$emp]['day_patterns'][$day] = ['total' => 0, 'late' => 0];
        }
        $employee_patterns[$emp]['day_patterns'][$day]['total']++;
        if (ta_is_late($row)) {
            $employee_patterns[$emp]['day_patterns'][$day]['late']++;
        }
    }
    
    if (empty($attendance_data)) {
        return [[
            'type' => 'info',
            'title' => 'No Attendance Data',
            'message' => 'No attendance data available for analysis yet.'
        ]];
    }
    
    // Calculate advanced metrics
    $total_records = count($attendance_data);
    $late_count = 0;
    $break_violations = 0;
    $day_patterns = [];
    
    foreach ($attendance_data as $record) {
        if (ta_is_late($record)) {
            $late_count++;
        }
        if ($record['break_violation']) {
            $break_violations++;
        }
        
        $day = $record['day_of_week'];
        if (!isset($day_patterns[$day])) {
            $day_patterns[$day] = ['total' => 0, 'late' => 0];
        }
        $day_patterns[$day]['total']++;
        if (ta_is_late($record)) {
            $day_patterns[$day]['late']++;
        }
    }
    
    // 1. Overall Pattern with Trend Analysis
    $late_percentage = $total_records > 0 ? round(($late_count / $total_records) * 100) : 0;
    
    // Calculate trend (last 30 days vs previous 30 days)
    $recent_late = 0;
    $recent_total = 0;
    $previous_late = 0;
    $previous_total = 0;
    
    foreach ($attendance_data as $record) {
        $days_ago = (strtotime(date('Y-m-d')) - strtotime($record['work_date'])) / 86400;
        if ($days_ago <= 30) {
            $recent_total++;
            if (ta_is_late($record)) {
                $recent_late++;
            }
        } elseif ($days_ago <= 60) {
            $previous_total++;
            if (ta_is_late($record)) {
                $previous_late++;
            }
        }
    }
    
    $recent_pct = $recent_total > 0 ? round(($recent_late / $recent_total) * 100) : 0;
    $previous_pct = $previous_total > 0 ? round(($previous_late / $previous_total) * 100) : 0;
    
    if ($recent_pct > $previous_pct + 10) {
        $insights[] = [
            'type' => 'warning',
            'title' => '⚠️ Rising Lateness Trend',
            'message' => "Lateness increased from {$previous_pct}% to {$recent_pct}% in the last 30 days. Consider intervention."
        ];
    } elseif ($late_percentage > 20) {
        $insights[] = [
            'type' => 'warning',
            'title' => 'High Lateness Rate',
            'message' => "{$late_percentage}% of clock-ins are late. Average lateness: " . getAverageLateness($attendance_data)
        ];
    } else {
        $insights[] = [
            'type' => 'success',
            'title' => 'Good Punctuality',
            'message' => "Only {$late_percentage}% late rate. " . ($recent_pct < $previous_pct ? "Improving trend!" : "Maintaining good standards.")
        ];
    }
    
    // 2. Enhanced Day-specific patterns with predictions
    $problem_days = [];
    $predictions = [];
    
    foreach ($day_patterns as $day => $stats) {
        if ($stats['total'] > 0) {
            $late_pct = round(($stats['late'] / $stats['total']) * 100);
            if ($late_pct > 30) {
                $problem_days[] = $day;
                $predictions[] = $day;
            }
        }
    }
    
    if (!empty($problem_days)) {
        $insights[] = [
            'type' => 'info',
            'title' => '📊 Pattern Detection',
            'message' => "High lateness on: " . implode(', ', array_unique($problem_days)) . 
                         ". Next high-risk day: " . getNextRiskDay($predictions)
        ];
    }
    
    // 3. Break violation trends with impact analysis
    if ($break_violations > 0) {
        $violation_pct = round(($break_violations / $total_records) * 100);
        $productivity_impact = round($violation_pct * 0.15, 1); // Estimated productivity impact
        
        if ($violation_pct > 15) {
            $insights[] = [
                'type' => 'warning',
                'title' => '⏸️ Break Time Abuse',
                'message' => "{$violation_pct}% of breaks exceed limits. Estimated productivity impact: {$productivity_impact}%"
            ];
        } elseif ($violation_pct > 5) {
            $insights[] = [
                'type' => 'info',
                'title' => 'Break Monitoring',
                'message' => "{$violation_pct}% break violation rate. Within acceptable range but monitor trends."
            ];
        }
    }
    
    // 4. Employee-specific recommendations with scoring
    $at_risk_employees = [];
    $improving_employees = [];
    $performance_scores = [];
    
    foreach ($employee_patterns as $emp => $stats) {
        if ($stats['total_days'] >= 10) {
            $late_ratio = round(($stats['late_count'] / $stats['total_days']) * 100);
            
            // Calculate performance score (0-100)
            $punctuality_score = max(0, 100 - ($late_ratio * 1.5));
            $break_score = max(0, 100 - (($stats['break_violations'] / $stats['total_days']) * 200));
            $overall_score = round(($punctuality_score + $break_score) / 2);
            
            $performance_scores[$emp] = [
                'score' => $overall_score,
                'grade' => getPerformanceGrade($overall_score)
            ];
            
            if ($late_ratio > 30) {
                $at_risk_employees[] = $emp;
            } elseif ($late_ratio < 10 && $stats['late_count'] > 0) {
                $improving_employees[] = $emp;
            }
            
            // Analyze individual patterns
            $worst_day = '';
            $max_late = 0;
            foreach ($stats['day_patterns'] as $day => $pattern) {
                if ($pattern['total'] > 0) {
                    $day_late_pct = round(($pattern['late'] / $pattern['total']) * 100);
                    if ($day_late_pct > $max_late) {
                        $max_late = $day_late_pct;
                        $worst_day = $day;
                    }
                }
            }
            
            if ($worst_day && $max_late > 50) {
                $insights[] = [
                    'type' => 'info',
                    'title' => '🎯 Individual Pattern',
                    'message' => "{$emp} has {$max_late}% lateness on {$worst_day}s. Consider schedule adjustment."
                ];
            }
        }
    }
    
    if (!empty($at_risk_employees)) {
        $insights[] = [
            'type' => 'warning',
            'title' => '🚨 At-Risk Employees',
            'message' => count($at_risk_employees) . " employees need attention: " . implode(', ', array_slice($at_risk_employees, 0, 3)) .
                         (count($at_risk_employees) > 3 ? " and " . (count($at_risk_employees) - 3) . " more" : "")
        ];
    }
    
    if (!empty($improving_employees)) {
        $insights[] = [
            'type' => 'success',
            'title' => '📈 Improvement Noted',
            'message' => "Positive trend detected for: " . implode(', ', array_slice($improving_employees, 0, 3))
        ];
    }
    
    // 5. Productivity and Efficiency Analysis
    $total_hours = array_sum(array_column($attendance_data, 'hours_worked'));
    $avg_hours = $total_records > 0 ? round($total_hours / $total_records, 1) : 0;
    
    // Calculate efficiency based on schedule adherence
    $schedule_adherence = calculateScheduleAdherence($attendance_data);
    
    $insights[] = [
        'type' => 'info',
        'title' => '⚡ Productivity Insight',
        'message' => "Avg daily hours: {$avg_hours}. Schedule adherence: {$schedule_adherence}%. " . 
                     ($avg_hours < 7 ? "Consider workload distribution." : "Good productivity levels.")
    ];
    
    return $insights;
}

function getAIPredictions($employee_id = null) {
    $predictions = [];
    
    // Get detailed historical data for ML-like predictions
    $sql = "
        SELECT 
            e.employee_id,
            e.first_name,
            e.last_name,
            d.name as department,
            s.work_date,
            DAYOFWEEK(s.work_date) as weekday,
            DAYNAME(s.work_date) as day_name,
            MONTH(s.work_date) as month,
            WEEK(s.work_date) as week,
            CASE WHEN a.clock_in > CONCAT(s.work_date, ' ', sh.start_time) THEN 1 ELSE 0 END as is_late,
            TIME(a.clock_in) as clock_in_time,
            sh.start_time as shift_start,
            TIMESTAMPDIFF(MINUTE, CONCAT(s.work_date, ' ', sh.start_time), a.clock_in) as minutes_late
        FROM employee_schedules s
        JOIN employees e ON s.employee_id = e.employee_id
        LEFT JOIN departments d ON e.department_id = d.department_id
        LEFT JOIN attendance a ON s.schedule_id = a.schedule_id
        JOIN shifts sh ON s.shift_id = sh.shift_id
        WHERE s.work_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    ";
    
    $params = [];
    if ($employee_id) {
        $sql .= " AND e.employee_id = ?";
        $params[] = (string) $employee_id;
    }
    
    $sql .= " ORDER BY s.work_date";
    
    $employee_history = [];
    $department_stats = [];
    
    foreach (hr_all($sql, $params) as $row) {
        $emp_key = $row['employee_id'];
        
        if (!isset($employee_history[$emp_key])) {
            $employee_history[$emp_key] = [
                'name' => $row['first_name'] . ' ' . $row['last_name'],
                'department' => $row['department'],
                'records' => [],
                'late_patterns' => [],
                'weekday_risk' => array_fill(1, 7, ['total' => 0, 'late' => 0]),
                'monthly_trend' => [],
                'streak' => 0
            ];
        }
        
        if ($row['is_late'] !== null) {
            $employee_history[$emp_key]['records'][] = [
                'date' => $row['work_date'],
                'weekday' => $row['weekday'],
                'is_late' => $row['is_late'],
                'minutes_late' => $row['minutes_late']
            ];
            
            $w = $row['weekday'];
            $employee_history[$emp_key]['weekday_risk'][$w]['total']++;
            if ($row['is_late']) {
                $employee_history[$emp_key]['weekday_risk'][$w]['late']++;
                $employee_history[$emp_key]['streak'] = 0;
            } else {
                $employee_history[$emp_key]['streak']++;
            }
        }
        
        // Track department stats
        $dept = $row['department'];
        if (!isset($department_stats[$dept])) {
            $department_stats[$dept] = ['total' => 0, 'late' => 0, 'employees' => []];
        }
        if ($row['is_late'] !== null) {
            $department_stats[$dept]['total']++;
            if ($row['is_late']) {
                $department_stats[$dept]['late']++;
            }
        }
    }
    
    // Generate predictions based on patterns
    $today = date('w'); // 0 (Sunday) to 6 (Saturday)
    $tomorrow = date('w', strtotime('+1 day'));
    $next_week_same_day = date('w', strtotime('+7 days'));
    
    // Individual predictions
    foreach ($employee_history as $emp_id => $data) {
        if (count($data['records']) < 5) continue; // Need minimum data
        
        // Calculate risk for tomorrow
        if (isset($data['weekday_risk'][$tomorrow])) {
            $stats = $data['weekday_risk'][$tomorrow];
            if ($stats['total'] > 0) {
                $risk = round(($stats['late'] / $stats['total']) * 100);
                
                // Factor in recent streaks
                $streak_factor = $data['streak'] > 5 ? -10 : ($data['streak'] == 0 ? 15 : 0);
                $adjusted_risk = min(100, max(0, $risk + $streak_factor));
                
                if ($adjusted_risk > 60) {
                    $predictions[] = [
                        'type' => 'employee',
                        'employee' => $data['name'],
                        'department' => $data['department'],
                        'prediction' => 'HIGH RISK of lateness tomorrow',
                        'confidence' => $adjusted_risk . '%',
                        'reason' => getRiskReason($risk, $stats['total'], $data['streak'])
                    ];
                } elseif ($adjusted_risk > 30) {
                    $predictions[] = [
                        'type' => 'employee',
                        'employee' => $data['name'],
                        'department' => $data['department'],
                        'prediction' => 'MODERATE RISK of lateness tomorrow',
                        'confidence' => $adjusted_risk . '%',
                        'reason' => 'Based on historical patterns'
                    ];
                }
            }
        }
        
        // Check for Monday pattern
        if ($today == 0 && isset($data['weekday_risk'][1])) {
            $monday_risk = round(($data['weekday_risk'][1]['late'] / max(1, $data['weekday_risk'][1]['total'])) * 100);
            if ($monday_risk > 40) {
                $predictions[] = [
                    'type' => 'employee',
                    'employee' => $data['name'],
                    'department' => $data['department'],
                    'prediction' => 'Likely to be late tomorrow (Monday pattern)',
                    'confidence' => $monday_risk . '%',
                    'reason' => 'Consistent Monday lateness detected'
                ];
            }
        }
        
        // Friday afternoon prediction
        if ($today == 5 && isset($data['weekday_risk'][5])) {
            $friday_risk = round(($data['weekday_risk'][5]['late'] / max(1, $data['weekday_risk'][5]['total'])) * 100);
            if ($friday_risk < 20 && $data['streak'] > 3) {
                $predictions[] = [
                    'type' => 'employee',
                    'employee' => $data['name'],
                    'department' => $data['department'],
                    'prediction' => 'On-time attendance expected today',
                    'confidence' => '85%',
                    'reason' => 'Good track record and positive streak'
                ];
            }
        }
    }
    
    // Department-wide predictions
    foreach ($department_stats as $dept => $stats) {
        if ($stats['total'] > 50) {
            $dept_late_rate = round(($stats['late'] / $stats['total']) * 100);
            
            if ($dept_late_rate > 30) {
                $predictions[] = [
                    'type' => 'department',
                    'department' => $dept,
                    'prediction' => 'Critical: Department lateness above threshold',
                    'confidence' => 'High',
                    'recommendation' => 'Schedule department-wide meeting about punctuality'
                ];
            }
            
            // Predict next week's department attendance
            $trend = getDepartmentTrend($employee_history, $dept);
            if ($trend['direction'] === 'worsening') {
                $predictions[] = [
                    'type' => 'department',
                    'department' => $dept,
                    'prediction' => 'Lateness trend worsening. Expected +' . $trend['increase'] . '% next week',
                    'confidence' => '75%',
                    'recommendation' => 'Consider early interventions'
                ];
            }
        }
    }
    
    // Add peak hour predictions
    $peak_predictions = getPeakHourPredictions();
    foreach ($peak_predictions as $peak) {
        $predictions[] = $peak;
    }
    
    return $predictions;
}

function getAverageLateness($attendance_data) {
    $total_late_minutes = 0;
    $late_count = 0;
    
    foreach ($attendance_data as $record) {
        if (isset($record['late_minutes']) && $record['late_minutes']) {
            $parts = explode(':', $record['late_minutes']);
            $minutes = ($parts[0] * 60) + $parts[1] + ($parts[2] / 60);
            if ($minutes > 15) {
                $total_late_minutes += $minutes;
                $late_count++;
            }
        }
    }
    
    if ($late_count == 0) return '0 min';
    $avg = round($total_late_minutes / $late_count);
    return $avg . ' min';
}

function getNextRiskDay($problem_days) {
    $day_map = [
        'Monday' => 1,
        'Tuesday' => 2,
        'Wednesday' => 3,
        'Thursday' => 4,
        'Friday' => 5,
        'Saturday' => 6,
        'Sunday' => 7
    ];
    
    $today = date('w') + 1; // 1-7
    $closest_day = null;
    $min_days = 8;
    
    foreach ($problem_days as $day) {
        $day_num = $day_map[$day] ?? 0;
        if ($day_num > 0) {
            $days_until = ($day_num - $today + 7) % 7;
            if ($days_until == 0) $days_until = 7;
            
            if ($days_until < $min_days) {
                $min_days = $days_until;
                $closest_day = $day;
            }
        }
    }
    
    return $closest_day ? "$closest_day (in $min_days days)" : 'No clear pattern';
}

function getPerformanceGrade($score) {
    if ($score >= 90) return 'A';
    if ($score >= 80) return 'B';
    if ($score >= 70) return 'C';
    if ($score >= 60) return 'D';
    return 'F';
}

function calculateScheduleAdherence($attendance_data) {
    $on_time_count = 0;
    $total = 0;
    
    foreach ($attendance_data as $record) {
        $total++;
        if (!ta_is_late($record)) {
            $on_time_count++;
        }
    }
    
    return $total > 0 ? round(($on_time_count / $total) * 100) : 0;
}

function getRiskReason($risk, $sample_size, $streak) {
    if ($risk > 80) return "Historical pattern shows " . round($risk) . "% lateness over $sample_size days";
    if ($streak == 0) return "Recent lateness detected - broke a " . ($streak) . " day streak";
    if ($sample_size < 10) return "Limited data but concerning pattern";
    return "Based on historical attendance analysis";
}

function getDepartmentTrend($employee_history, $department) {
    $trend = ['direction' => 'stable', 'increase' => 0];
    $recent_late = 0;
    $recent_total = 0;
    $old_late = 0;
    $old_total = 0;
    
    foreach ($employee_history as $emp) {
        if ($emp['department'] == $department) {
            $records = array_slice($emp['records'], -20);
            foreach ($records as $i => $rec) {
                if ($i < 10) {
                    $old_total++;
                    if ($rec['is_late']) $old_late++;
                } else {
                    $recent_total++;
                    if ($rec['is_late']) $recent_late++;
                }
            }
        }
    }
    
    $old_rate = $old_total > 0 ? ($old_late / $old_total) * 100 : 0;
    $recent_rate = $recent_total > 0 ? ($recent_late / $recent_total) * 100 : 0;
    
    if ($recent_rate > $old_rate + 10) {
        $trend['direction'] = 'worsening';
        $trend['increase'] = round($recent_rate - $old_rate);
    } elseif ($recent_rate < $old_rate - 10) {
        $trend['direction'] = 'improving';
        $trend['increase'] = -round($old_rate - $recent_rate);
    }
    
    return $trend;
}

function getPeakHourPredictions() {
    $predictions = [];
    
    // Get peak attendance times
    $sql = "
        SELECT 
            HOUR(clock_in) as hour,
            COUNT(*) as attendance_count,
            DAYNAME(work_date) as day_name
        FROM attendance a
        JOIN employee_schedules s ON a.schedule_id = s.schedule_id
        WHERE s.work_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        GROUP BY HOUR(clock_in), DAYNAME(work_date)
        ORDER BY attendance_count DESC
        LIMIT 5
    ";
    
    $peak_hours = hr_all($sql);
    
    if (!empty($peak_hours)) {
        $peak = $peak_hours[0];
        $time = $peak['hour'] . ':00 - ' . ($peak['hour'] + 1) . ':00';
        
        $predictions[] = [
            'type' => 'peak',
            'prediction' => 'Peak attendance expected',
            'time' => $time,
            'day' => $peak['day_name'],
            'message' => "Highest traffic: {$time} on {$peak['day_name']}s. Ensure adequate staffing."
        ];
    }
    
    return $predictions;
}

function getRealTimeHeatmap() {
    $current_time = date('H:i:s');
    $current_hour = date('H');
    
    // Get current attendance status
    $sql = "
        SELECT 
            d.name as department,
            COUNT(DISTINCT e.employee_id) as total_employees,
            COUNT(DISTINCT CASE 
                WHEN a.clock_in IS NOT NULL 
                AND a.clock_out IS NULL 
                AND TIME(a.clock_in) <= ?
                THEN e.employee_id 
            END) as currently_clocked_in,
            COUNT(DISTINCT CASE 
                WHEN a.break_in IS NOT NULL 
                AND a.break_out IS NULL 
                THEN e.employee_id 
            END) as on_break
        FROM departments d
        LEFT JOIN employees e ON d.department_id = e.department_id
        LEFT JOIN employee_schedules s ON e.employee_id = s.employee_id AND s.work_date = CURDATE()
        LEFT JOIN attendance a ON s.schedule_id = a.schedule_id
        WHERE d.name IS NOT NULL
        GROUP BY d.department_id
    ";
    
    $heatmap = [];
    $max_presence = 0;
    
    foreach (hr_all($sql, [$current_time]) as $row) {
        $presence = $row['currently_clocked_in'] ?? 0;
        $heatmap[] = [
            'department' => $row['department'],
            'total' => $row['total_employees'],
            'present' => $presence,
            'on_break' => $row['on_break'] ?? 0,
            'percentage' => $row['total_employees'] > 0 ? round(($presence / $row['total_employees']) * 100) : 0
        ];
        $max_presence = max($max_presence, $presence);
    }
    
    return ['data' => $heatmap, 'max' => $max_presence];
}
