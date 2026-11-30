<?php
require_once __DIR__ . '/../../app/Support/navigation.php';

require_once __DIR__ . '/../../bootstrap/app.php';


error_reporting(E_ALL);

// Include heartbeat file
require_once __DIR__ . '/../../config/heartbeat.php';

// Update heartbeat for Time & Attendance module
updateModuleHeartbeat('Time & Attendance');

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Clock-in / clock-out photos are private files (app/Support/hr3_files.php), shown through include/hr3File.php.
require_once __DIR__ . '/../../app/Support/hr3_files.php';

date_default_timezone_set('Asia/Manila');

// DB CONNECTIONS
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;

include __DIR__ . '/../../config/database/main.php';
$mainConn = $conn;

// Helper: set flash message
function set_flash_message(string $type, string $message) {
    $_SESSION['flash_message'] = [
        'type' => $type,
        'text' => $message
    ];
}

// Get schedule
function get_schedule(mysqli $db, string $employee_id, string $work_date): ?array {
    $sql = "
        SELECT es.schedule_id, es.work_date, s.shift_id, s.name AS shift_name,
               s.start_time, s.end_time, s.is_overnight
        FROM employee_schedules es
        INNER JOIN shifts s ON es.shift_id = s.shift_id
        WHERE es.employee_id = ? AND es.work_date = ?
        LIMIT 1
    ";
    $stmt = $db->prepare($sql);
    $stmt->bind_param('ss', $employee_id, $work_date);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res && $res->num_rows > 0) return $res->fetch_assoc();
    return null;
}

// Fetch attendance
function get_attendance(mysqli $db, string $schedule_id, string $user_id): ?array {
    $sql = "SELECT * FROM attendance WHERE schedule_id = ? AND user_id = ? LIMIT 1";
    $stmt = $db->prepare($sql);
    $stmt->bind_param('ss', $schedule_id, $user_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if (!$res || $res->num_rows === 0) return null;
    return $res->fetch_assoc();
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

function getAIAttendanceInsights($mainConn, $empConn, $employee_id = null, $department_id = null) {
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
            TIME(a.clock_in) as clock_in_time
        FROM attendance a
        JOIN employee_schedules s ON a.schedule_id = s.schedule_id
        JOIN employees e ON s.employee_id = e.employee_id
        LEFT JOIN departments d ON e.department_id = d.department_id
        JOIN shifts sh ON s.shift_id = sh.shift_id
        WHERE s.work_date >= DATE_SUB(CURDATE(), INTERVAL 60 DAY)
    ";
    
    if ($employee_id) {
        $sql .= " AND e.employee_id = '" . $mainConn->real_escape_string($employee_id) . "'";
    }
    if ($department_id) {
        $sql .= " AND e.department_id = '" . $empConn->real_escape_string($department_id) . "'";
    }
    
    $sql .= " ORDER BY s.work_date DESC";
    
    $result = $mainConn->query($sql);
    $attendance_data = [];
    $employee_patterns = [];
    
    while ($row = $result->fetch_assoc()) {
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
        if (isset($row['late_minutes']) && strtotime($row['late_minutes']) > strtotime('00:15:00')) {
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
        if (isset($row['late_minutes']) && strtotime($row['late_minutes']) > strtotime('00:15:00')) {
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
        if (isset($record['late_minutes']) && strtotime($record['late_minutes']) > strtotime('00:15:00')) {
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
        if (isset($record['late_minutes']) && strtotime($record['late_minutes']) > strtotime('00:15:00')) {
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
            if (isset($record['late_minutes']) && strtotime($record['late_minutes']) > strtotime('00:15:00')) {
                $recent_late++;
            }
        } elseif ($days_ago <= 60) {
            $previous_total++;
            if (isset($record['late_minutes']) && strtotime($record['late_minutes']) > strtotime('00:15:00')) {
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

function getAIPredictions($mainConn, $empConn, $employee_id = null) {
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
    
    if ($employee_id) {
        $sql .= " AND e.employee_id = '" . $mainConn->real_escape_string($employee_id) . "'";
    }
    
    $sql .= " ORDER BY s.work_date";
    
    $result = $mainConn->query($sql);
    
    $employee_history = [];
    $department_stats = [];
    
    while ($row = $result->fetch_assoc()) {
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
    $peak_predictions = getPeakHourPredictions($mainConn);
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
        if (!isset($record['late_minutes']) || strtotime($record['late_minutes']) <= strtotime('00:15:00')) {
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

function getPeakHourPredictions($mainConn) {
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
    
    $result = $mainConn->query($sql);
    $peak_hours = [];
    
    while ($row = $result->fetch_assoc()) {
        $peak_hours[] = $row;
    }
    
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

function getRealTimeHeatmap($mainConn, $empConn) {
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
    
    $stmt = $mainConn->prepare($sql);
    $stmt->bind_param('s', $current_time);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $heatmap = [];
    $max_presence = 0;
    
    while ($row = $result->fetch_assoc()) {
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

// Handle POST
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['manual_submit'])) {
    $employee_id = $_POST['employee_id'];
    // Manual clock times change someone's attendance: only who approves attendance
    // corrections for that employee (RBAC attendance.correction.approve: department or all).
    $targetStmt = $empConn->prepare("SELECT employee_id, department_id FROM employees WHERE employee_id = ? LIMIT 1");
    $targetStmt->bind_param('s', $employee_id);
    $targetStmt->execute();
    $target = $targetStmt->get_result()->fetch_assoc();
    $targetStmt->close();
    $canEnter = !empty($_SESSION['rbac_loaded'])
        ? ($target && hr_scope('attendance.correction.approve') !== null && hr_scope('attendance.correction.approve') !== 'own'
            && hr_can('attendance.correction.approve', ['employee_id' => $target['employee_id'], 'department_id' => $target['department_id']]))
        : in_array($_SESSION['roles'] ?? '', ['Admin', 'Manager'], true);
    if (!$canEnter) {
        http_response_code(403);
        exit('You do not have permission to enter attendance for this employee.');
    }
    $work_date   = $_POST['work_date'];
    $clock_in    = !empty($_POST['clock_in']) ? $_POST['clock_in'] : null;
    $clock_out   = !empty($_POST['clock_out']) ? $_POST['clock_out'] : null;
    $remarks     = !empty($_POST['remarks']) ? $_POST['remarks'] : "Manual Entry";

    // Step 1: Find schedule
    $sched = get_schedule($mainConn, $employee_id, $work_date);
    if (!$sched) {
        set_flash_message('error', "No schedule found for employee on {$work_date}");
    } else {
        $schedule_id = $sched['schedule_id'];

        // Step 2: Find employee user_id
        $empStmt = $empConn->prepare("SELECT user_id FROM employees WHERE employee_id = ? LIMIT 1");
        $empStmt->bind_param('s', $employee_id);
        $empStmt->execute();
        $empRes = $empStmt->get_result();

        if (!$empRes || $empRes->num_rows == 0) {
            set_flash_message('error', "No employee record found for employee_id {$employee_id}");
        } else {
            $row = $empRes->fetch_assoc();
            $user_id = $row['user_id'];

            if (empty($user_id)) {
                set_flash_message('error', "This employee has no linked account (no user_id). Manual clock-in is not allowed.");
            } else {
                // Step 3: Calculate worked hours
                $workedHours = null;
                $clockInDT = $clock_outDT = null;

                if ($clock_in) $clockInDT = "$work_date $clock_in:00";
                if ($clock_out) $clockOutDT = "$work_date $clock_out:00";
                // Overnight shift: a morning clock-in belongs to the next day, and a clock-out before the clock-in too.
                if ($clockInDT && !empty($sched['is_overnight']) && $clock_in < '12:00') {
                    $clockInDT = date('Y-m-d H:i:s', strtotime("$clockInDT +1 day"));
                }

                if ($clock_in && $clock_out) {
                    $inDT  = new DateTime($clockInDT);
                    $outDT = new DateTime($clockOutDT);
                    while ($outDT < $inDT) $outDT->modify('+1 day');
                    $clockOutDT = $outDT->format('Y-m-d H:i:s'); // saved with the right date, not the work date
                    $seconds = $outDT->getTimestamp() - $inDT->getTimestamp();
                    $workedHours = max(0, $seconds / 3600);
                }
                require_once __DIR__ . '/../../app/Support/hr3_time.php';
                if (hr3_locked($work_date)) {
                    set_flash_message('error', "The payroll for {$work_date} is approved: its attendance can no longer change.");
                    header('Location: ' . $_SERVER['PHP_SELF']);
                    exit;
                }

                // Step 4: Insert / Update attendance
                $attendance = get_attendance($mainConn, $schedule_id, $user_id);

                if ($attendance === null) {
                    // INSERT
                    $ins = $mainConn->prepare("
                        INSERT INTO attendance (attendance_id, schedule_id, user_id, employee_id, clock_in, clock_out, remarks, hours_worked)
                        VALUES (UUID(), ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $ins->bind_param('ssssssd', $schedule_id, $user_id, $employee_id, $clockInDT, $clockOutDT, $remarks, $workedHours);

                    if ($ins->execute()) {
                        hr3_timesheet_reopen($user_id, $work_date); // the timesheet is recalculated and goes back for approval
                        hr3_audit('attendance.manual.add', ['description' => "Added attendance for {$work_date}", 'details' => ['employee_id' => $employee_id, 'work_date' => $work_date, 'clock_in' => $clockInDT, 'clock_out' => $clockOutDT, 'remarks' => $remarks]]);
                        set_flash_message('success', "Attendance added for {$work_date}");
                    } else {
                        set_flash_message('error', "Insert Error: " . $ins->error);
                    }
                } else {
                    // UPDATE
                    $upd = $mainConn->prepare("
                        UPDATE attendance
                           SET clock_in = ?, clock_out = ?, remarks = ?, hours_worked = ?
                         WHERE attendance_id = ?
                         LIMIT 1
                    ");
                    $upd->bind_param('sssds', $clockInDT, $clockOutDT, $remarks, $workedHours, $attendance['attendance_id']);

                    if ($upd->execute()) {
                        hr3_timesheet_reopen($user_id, $work_date); // the timesheet is recalculated and goes back for approval
                        hr3_audit('attendance.manual.update', ['description' => "Corrected attendance for {$work_date}", 'details' => ['employee_id' => $employee_id, 'work_date' => $work_date, 'clock_in' => $clockInDT, 'clock_out' => $clockOutDT, 'remarks' => $remarks],
                            'before' => ['clock_in' => $attendance['clock_in'] ?? null, 'clock_out' => $attendance['clock_out'] ?? null]]);
                        set_flash_message('success', "Attendance updated for {$work_date}");
                    } else {
                        set_flash_message('error', "Update Error: " . $upd->error);
                    }
                }
            }
        }
    }
}

?>


<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Time and Attendance | AI-Powered Analytics</title>
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
  <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
  <style>
    /* Analytics use the same palette as the rest of the workspace. */
    .attendance-panel {
        background: var(--surface);
        color: var(--text);
        border: 1px solid var(--border);
        border-radius: 12px;
        padding: 20px;
    }
    .attendance-section-header {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }
    .attendance-section-title {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px;
        color: var(--text);
    }
    .attendance-tone-info { --attendance-tone-bg: var(--info-bg); --attendance-tone-text: var(--info-text); --attendance-tone-border: var(--info-border); }
    .attendance-tone-success { --attendance-tone-bg: var(--success-bg); --attendance-tone-text: var(--success-text); --attendance-tone-border: var(--success-border); }
    .attendance-tone-warning { --attendance-tone-bg: var(--warning-bg); --attendance-tone-text: var(--warning-text); --attendance-tone-border: var(--warning-border); }
    .attendance-tone-danger { --attendance-tone-bg: var(--danger-bg); --attendance-tone-text: var(--danger-text); --attendance-tone-border: var(--danger-border); }
    .attendance-insight,
    .attendance-prediction {
        background: var(--attendance-tone-bg, var(--surface-muted));
        color: var(--text);
        border: 1px solid var(--attendance-tone-border, var(--border));
        border-left: 3px solid var(--attendance-tone-text, var(--accent));
        border-radius: 10px;
        padding: 16px;
        min-width: 0;
    }
    .attendance-insight h4 { color: var(--text); }
    .attendance-insight p,
    .attendance-detail { color: var(--muted); }
    .attendance-tone-icon,
    .attendance-tone-value { color: var(--attendance-tone-text, var(--accent)); }
    .heatmap-cell {
        background: var(--surface-muted);
        color: var(--text);
        border: 1px solid var(--border);
        border-radius: 10px;
    }
    .attendance-progress { background: var(--border); }
    .attendance-progress-fill { background: var(--accent); }
    .attendance-recommendation { background: var(--surface); color: var(--text); }
    @media (max-width: 767px) {
        .attendance-panel { padding: 16px; }
        .attendance-prediction { flex-wrap: wrap; gap: 12px; }
    }
    .preview-img {
        cursor: pointer;
        transition: transform 0.2s;
    }
    .preview-img:hover {
        transform: scale(1.1);
    }
    .employee-info {
        line-height: 1.4;
    }
    .employee-name {
        font-weight: 600;
        color: var(--text, #1f2937); /* theme colour: readable in light and dark mode */
    }
    .employee-details {
        font-size: 0.7rem;
        color: var(--muted, #6b7280);
    }
    .employee-id {
        font-size: 0.65rem;
        color: var(--muted, #9ca3af);
    }
    /* DataTables custom styling */
    .dataTables_wrapper .dataTables_length select,
    .dataTables_wrapper .dataTables_filter input {
        border: 1px solid #d1d5db;
        border-radius: 0.375rem;
        padding: 0.25rem 0.5rem;
    }
    .dataTables_wrapper .dataTables_paginate {
        display: flex;
        justify-content: flex-end;
        gap: 0.35rem;
        align-items: center;
        margin-top: 0.75rem;
    }
    .dataTables_wrapper .dataTables_paginate .paginate_button {
        border: none;
        background: transparent;
        color: #374151;
        padding: 0 0.35rem;
        margin: 0;
        font-weight: 500;
        transition: color 0.2s;
    }
    .dataTables_wrapper .dataTables_paginate .paginate_button:hover {
        color: #111827;
    }
    .dataTables_wrapper .dataTables_paginate .paginate_button.current {
        font-weight: 600;
        color: #111827;
        text-decoration: underline;
    }
  </style>
  <script>
    document.addEventListener("DOMContentLoaded", function () {
      lucide.createIcons();
    });
  </script>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body class="h-screen overflow-hidden">
  <div class="flex h-full">
    <!-- Sidebar -->
    <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="attendance-workspace flex-1 flex flex-col overflow-y-auto min-w-0">
      <main class="p-6 space-y-4">
        <div class="flex items-center justify-between border-b">
          <h2 class="text-xl font-semibold text-gray-800" id="main-content-title">Time and Attendance | AI Analytics</h2>
          <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
        </div>
        <?php include __DIR__ . '/timenavbar.php'; ?>
      </main>

      <!-- Attendance Dashboard -->
      <div class="attendance-dashboard page-panel bg-white shadow-md rounded-2xl p-6 w-full mx-auto mb-2">
        <?php
        $userId = $_SESSION['user_id'] ?? null;
        $employeeId = $_SESSION['employee_id'] ?? null;
        $roles = $_SESSION['roles'] ?? 'Employee';

        if (in_array($roles, ['Admin', 'Manager'])): 
          
          // Get manager department if applicable
          $userDeptId = null;
          if ($roles === 'Manager' && !empty($employeeId)) {
              $stmt = $empConn->prepare("SELECT department_id FROM employees WHERE employee_id = ? LIMIT 1");
              $stmt->bind_param("s", $employeeId);
              $stmt->execute();
              $res = $stmt->get_result();
              if ($row = $res->fetch_assoc()) {
                  $userDeptId = $row['department_id'];
              }
              $stmt->close();
          }
          
          // Get real-time heatmap data
          $heatmap_data = getRealTimeHeatmap($mainConn, $empConn);
          
          // Get insights and predictions
          $insights = attendance_insights_cached('insights', [null, $userDeptId], fn () => getAIAttendanceInsights($mainConn, $empConn, null, $userDeptId));
          $predictions = attendance_insights_cached('predictions', [], fn () => getAIPredictions($mainConn, $empConn));
        ?>

        <!-- AI Insights Section with Enhanced UI -->
        <div class="mb-8">
          <div class="attendance-section-header mb-4">
            <div class="attendance-section-title">
              <i data-lucide="brain" class="w-6 h-6 text-purple-600"></i>
              <h3 class="text-lg font-semibold text-gray-800">AI-Powered Attendance Intelligence</h3>
              <span class="bg-purple-100 text-purple-800 text-xs font-medium px-2.5 py-0.5 rounded">Live Analysis</span>
            </div>
            <div class="flex gap-2">
              <span class="text-xs bg-gray-100 px-2 py-1 rounded">Updated every 10 minutes</span>
            </div>
          </div>

          <!-- Insights Grid -->
          <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 mb-4">
            <?php foreach ($insights as $index => $insight): ?>
              <div class="ai-insight-card attendance-insight <?php
                  echo $insight['type'] == 'warning' ? 'attendance-tone-warning' :
                       ($insight['type'] == 'success' ? 'attendance-tone-success' : 'attendance-tone-info');
              ?>">
                <div class="flex items-start gap-3">
                  <div class="mt-1">
                    <?php if ($insight['type'] == 'warning'): ?>
                      <i data-lucide="alert-triangle" class="attendance-tone-icon w-5 h-5"></i>
                    <?php elseif ($insight['type'] == 'success'): ?>
                      <i data-lucide="check-circle" class="attendance-tone-icon w-5 h-5"></i>
                    <?php else: ?>
                      <i data-lucide="info" class="attendance-tone-icon w-5 h-5"></i>
                    <?php endif; ?>
                  </div>
                  <div>
                    <h4 class="font-semibold text-sm"><?= $insight['title'] ?></h4>
                    <p class="text-sm mt-1"><?= $insight['message'] ?></p>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>

          <!-- Real-Time Attendance Heatmap -->
          <div class="attendance-panel attendance-presence mt-6">
            <div class="attendance-section-title mb-3">
              <i data-lucide="activity" class="w-5 h-5 text-indigo-600"></i>
              <h4 class="font-semibold text-gray-800">Real-Time Workforce Presence</h4>
              <span class="text-xs bg-green-100 text-green-800 px-2 py-1 rounded-full">Live</span>
            </div>
            
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
              <?php foreach ($heatmap_data['data'] as $dept): ?>
                <?php
                  $intensity = $heatmap_data['max'] > 0 ? ($dept['present'] / $heatmap_data['max']) * 100 : 0;
                  $presence_tone = $intensity > 70 ? 'attendance-tone-danger' : ($intensity > 40 ? 'attendance-tone-warning' : 'attendance-tone-success');
                ?>
                <div class="heatmap-cell <?= $presence_tone ?> p-3">
                  <div class="flex justify-between items-center mb-2">
                    <span class="font-medium text-gray-700"><?= htmlspecialchars($dept['department']) ?></span>
                    <span class="attendance-tone-value text-sm font-semibold"><?= $dept['percentage'] ?>%</span>
                  </div>
                  <div class="attendance-progress w-full rounded-full h-2.5" role="progressbar" aria-label="<?= htmlspecialchars($dept['department']) ?> attendance" aria-valuenow="<?= $dept['percentage'] ?>" aria-valuemin="0" aria-valuemax="100">
                    <div class="attendance-progress-fill h-2.5 rounded-full" style="width: <?= $dept['percentage'] ?>%"></div>
                  </div>
                  <div class="flex justify-between mt-2 text-xs text-gray-600">
                    <span>Present: <?= $dept['present'] ?>/<?= $dept['total'] ?></span>
                    <span>On Break: <?= $dept['on_break'] ?></span>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>

  <!-- Predictions Section with Enhanced UI -->
<?php if (!empty($predictions)): ?>
    <div class="attendance-panel attendance-predictions mt-6">
        <div class="attendance-section-title mb-3">
            <i data-lucide="sparkles" class="w-5 h-5 text-purple-600"></i>
            <h4 class="font-semibold text-gray-800">AI Predictive Alerts</h4>
            <span class="text-xs bg-purple-100 text-purple-800 px-2 py-1 rounded-full">ML-based</span>
        </div>
        
        <div class="space-y-2">
            <?php foreach ($predictions as $prediction): ?>
                <?php if (isset($prediction['type']) && $prediction['type'] == 'employee'): ?>
                    <div class="prediction-badge attendance-prediction flex items-center justify-between
                        <?= intval($prediction['confidence'] ?? 0) > 70 ? 'attendance-tone-danger' :
                           (intval($prediction['confidence'] ?? 0) > 50 ? 'attendance-tone-warning' : 'attendance-tone-success') ?>">
                        <div class="flex-1">
                            <div class="flex items-center gap-2">
                                <span class="font-medium text-gray-800"><?= htmlspecialchars($prediction['employee'] ?? 'Unknown Employee') ?></span>
                                <span class="text-xs bg-gray-100 px-2 py-0.5 rounded"><?= htmlspecialchars($prediction['department'] ?? 'N/A') ?></span>
                            </div>
                            <div class="text-sm text-gray-600 mt-1"><?= htmlspecialchars($prediction['prediction'] ?? 'No prediction available') ?></div>
                            <?php if (isset($prediction['reason'])): ?>
                                <div class="text-xs text-gray-500 mt-1">🔍 <?= htmlspecialchars($prediction['reason'] ?? '') ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="flex flex-col items-end ml-4">
                            <span class="text-xs font-medium px-2 py-1 
                                <?= intval($prediction['confidence'] ?? 0) > 70 ? 'bg-red-100 text-red-700' : 
                                   (intval($prediction['confidence'] ?? 0) > 50 ? 'bg-yellow-100 text-yellow-700' : 'bg-green-100 text-green-700') ?> 
                                rounded-full">
                                Risk: <?= htmlspecialchars($prediction['confidence'] ?? 'N/A') ?>
                            </span>
                        </div>
                    </div>
                <?php elseif (isset($prediction['type']) && $prediction['type'] == 'department'): ?>
                    <div class="attendance-prediction attendance-tone-warning">
                        <div class="flex items-center gap-2">
                            <i data-lucide="users" class="w-4 h-4 text-orange-600"></i>
                            <span class="font-medium text-gray-800"><?= htmlspecialchars($prediction['department'] ?? 'Unknown Department') ?> Department</span>
                        </div>
                        <div class="text-sm text-gray-600 mt-1"><?= htmlspecialchars($prediction['prediction'] ?? 'No prediction available') ?></div>
                        <?php if (isset($prediction['recommendation'])): ?>
                            <div class="attendance-recommendation text-xs p-2 mt-2 rounded">
                                💡 Recommendation: <?= htmlspecialchars($prediction['recommendation'] ?? '') ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php elseif (isset($prediction['type']) && $prediction['type'] == 'peak'): ?>
                    <div class="attendance-prediction attendance-tone-info">
                        <div class="flex items-center gap-2">
                            <i data-lucide="clock" class="w-4 h-4 text-blue-600"></i>
                            <span class="font-medium text-gray-800">Peak Hour Alert</span>
                        </div>
                        <div class="text-sm text-gray-600 mt-1"><?= htmlspecialchars($prediction['message'] ?? 'No message available') ?></div>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>
        </div>

        <!-- Dashboard Cards -->
        <div class="attendance-stat-grid grid gap-4 mt-6">
          <?php
          // Department filter for metrics
          $deptFilter = ($roles === 'Manager' && !empty($userDeptId)) 
              ? " AND e.department_id = '".$empConn->real_escape_string($userDeptId)."' "
              : "";

          // Total employees
          $empCountRes = $empConn->query("
              SELECT COUNT(*) AS total 
              FROM employees e
              " . ($roles === 'Manager' && !empty($userDeptId) ? "WHERE e.department_id = '".$empConn->real_escape_string($userDeptId)."'" : "")
          );
          $empCount = $empCountRes->fetch_assoc()['total'] ?? 0;

          // Today's metrics
          $today = date("Y-m-d");
          
          // Scheduled today
          $schedRes = $mainConn->prepare("
              SELECT COUNT(*) AS total_sched
              FROM employee_schedules es
              JOIN employees e ON e.employee_id = es.employee_id
              WHERE es.work_date = ? $deptFilter
          ");
          $schedRes->bind_param("s", $today);
          $schedRes->execute();
          $schedData = $schedRes->get_result()->fetch_assoc();
          $totalSched = $schedData['total_sched'] ?? 0;

          // Attendance today
          $attRes = $mainConn->prepare("
              SELECT COUNT(*) AS total_att
              FROM attendance a
              JOIN employee_schedules es ON a.schedule_id = es.schedule_id
              JOIN employees e ON e.employee_id = es.employee_id
              WHERE es.work_date = ? $deptFilter
          ");
          $attRes->bind_param("s", $today);
          $attRes->execute();
          $attData = $attRes->get_result()->fetch_assoc();
          $totalAtt = $attData['total_att'] ?? 0;

          // Hours worked today
          $hoursRes = $mainConn->prepare("
              SELECT SUM(a.hours_worked) AS total_hours
              FROM attendance a
              JOIN employee_schedules es ON a.schedule_id = es.schedule_id
              JOIN employees e ON e.employee_id = es.employee_id
              WHERE es.work_date = ? $deptFilter
          ");
          $hoursRes->bind_param("s", $today);
          $hoursRes->execute();
          $hoursData = $hoursRes->get_result()->fetch_assoc();
          $totalHours = round($hoursData['total_hours'] ?? 0, 2);
          ?>

          <!-- Card 1: Employees -->
          <div class="stat-card bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
            <div>
              <h3 class="text-gray-500 text-sm">Total Employees</h3>
              <p class="text-2xl font-bold text-gray-800"><?= $empCount ?></p>
            </div>
            <i data-lucide="users" class="w-8 h-8 text-blue-500"></i>
          </div>

          <!-- Card 2: Scheduled Today -->
          <div class="stat-card bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
            <div>
              <h3 class="text-gray-500 text-sm">Scheduled Today</h3>
              <p class="text-2xl font-bold text-gray-800"><?= $totalSched ?></p>
            </div>
            <i data-lucide="calendar" class="w-8 h-8 text-green-500"></i>
          </div>

          <!-- Card 3: Attendance Today -->
          <div class="stat-card bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
            <div>
              <h3 class="text-gray-500 text-sm">Attendance Today</h3>
              <p class="text-2xl font-bold text-gray-800"><?= $totalAtt ?></p>
            </div>
            <i data-lucide="clock" class="w-8 h-8 text-purple-500"></i>
          </div>

          <!-- Card 4: Hours Worked -->
          <div class="stat-card bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
            <div>
              <h3 class="text-gray-500 text-sm">Hours Worked Today</h3>
              <p class="text-2xl font-bold text-gray-800"><?= $totalHours ?></p>
            </div>
            <i data-lucide="activity" class="w-8 h-8 text-red-500"></i>
          </div>
        </div>

        <!-- Manual Clock In/Out Form: only for who approves attendance corrections (RBAC) -->
        <?php if (empty($_SESSION['rbac_loaded']) || in_array(hr_scope('attendance.correction.approve'), ['department', 'all'], true)): ?>
        <div class="filter-panel bg-white shadow-md rounded-2xl p-6 w-full mx-auto mt-6">
          <h2 class="text-xl font-bold mb-4">Manual Clock In/Out</h2>
          
          <?php if (!empty($_SESSION['flash_message'])): ?>
            <?php $f = $_SESSION['flash_message']; ?>
            <div class="mb-4 p-3 rounded-lg <?= $f['type'] === 'success' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
              <?= htmlspecialchars($f['text']) ?>
            </div>
            <?php unset($_SESSION['flash_message']); ?>
          <?php endif; ?>

          <form method="POST" class="attendance-form-grid grid gap-4">
            <div class="min-w-0">
              <label for="employee-select" class="block text-sm font-medium text-gray-700 mb-2">Employee</label>
              <select id="employee-select" name="employee_id" class="w-full border rounded-lg p-2" required>
                <option value="">Select Employee</option>
                <?php
                $empSql = "SELECT employee_id, CONCAT(first_name,' ',last_name) AS name FROM employees WHERE 1=1";
                if ($roles === 'Manager' && $userDeptId) {
                    $empSql .= " AND department_id = '" . $empConn->real_escape_string($userDeptId) . "'";
                }
                $empSql .= " ORDER BY name";
                $empRes = $empConn->query($empSql);
                while ($emp = $empRes->fetch_assoc()) {
                    echo "<option value='{$emp['employee_id']}'>" . htmlspecialchars($emp['name']) . "</option>";
                }
                ?>
              </select>
            </div>

            <div>
              <label for="manual-work-date" class="block text-sm font-medium text-gray-700 mb-2">Work Date</label>
              <input type="date" id="manual-work-date" name="work_date" class="w-full border rounded-lg p-2" required>
            </div>

            <div>
              <label for="manual-clock-in" class="block text-sm font-medium text-gray-700 mb-2">Clock In</label>
              <input type="time" id="manual-clock-in" name="clock_in" class="w-full border rounded-lg p-2">
            </div>

            <div>
              <label for="manual-clock-out" class="block text-sm font-medium text-gray-700 mb-2">Clock Out</label>
              <input type="time" id="manual-clock-out" name="clock_out" class="w-full border rounded-lg p-2">
            </div>

            <div class="attendance-form-wide">
              <label for="manual-remarks" class="block text-sm font-medium text-gray-700 mb-2">Remarks</label>
              <textarea id="manual-remarks" name="remarks" class="w-full border rounded-lg p-2" rows="2"></textarea>
            </div>

            <div class="attendance-form-wide text-right">
              <button type="submit" name="manual_submit" class="bg-gray-800 hover:bg-gray-900 text-white hover:text-yellow-500 px-4 py-2 rounded w-full sm:w-auto">
                Save Attendance
              </button>
            </div>
          </form>
        </div>
        <?php endif; ?>

        <!-- Attendance Records Table -->
        <?php
        // Main query for attendance records: one date range at a time (default the last 31 days), not every record
        // ever, which made this page megabytes big. Prepared, so the dates and department are never part of the SQL text.
        $listFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['from'] ?? '')) ? $_GET['from'] : date('Y-m-d', strtotime('-31 days'));
        $listTo = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['to'] ?? '')) ? $_GET['to'] : date('Y-m-d');
        ?>
        <form method="GET" class="flex flex-wrap gap-2 items-center mt-4 text-sm">
          <span class="font-semibold text-gray-700">Records from</span>
          <input type="date" name="from" value="<?= htmlspecialchars($listFrom) ?>" class="border rounded px-2 py-1" aria-label="Records from">
          <span>to</span>
          <input type="date" name="to" value="<?= htmlspecialchars($listTo) ?>" class="border rounded px-2 py-1" aria-label="Records to">
          <button type="submit" class="border rounded px-2 py-1">Show</button>
        </form>
        <?php
        $sql = "
        SELECT 
            e.employee_id,
            e.first_name,
            e.last_name,
            d.name AS department_name,
            p.title AS position,
            u.username,
            s.work_date,
            a.attendance_id,
            a.clock_in,
            a.clock_out,
            a.break_in,
            a.break_out,
            a.break_violation,
            a.break_over_minutes,
            a.clock_in_image,
            a.clock_out_image,
            a.hours_worked,
            a.remarks
        FROM attendance a
        JOIN users u ON a.user_id = u.user_id
        JOIN employee_schedules s ON a.schedule_id = s.schedule_id
        JOIN employees e ON s.employee_id = e.employee_id
        LEFT JOIN departments d ON e.department_id = d.department_id
        LEFT JOIN positions p ON e.position_id = p.position_id
        WHERE s.work_date BETWEEN ? AND ?" . ($deptFilter ? " AND e.department_id = ?" : "") . "
        ORDER BY e.employee_id ASC, s.work_date DESC
        ";

        $listStmt = $mainConn->prepare($sql);
        if ($deptFilter) {
            $listStmt->bind_param('sss', $listFrom, $listTo, $userDeptId);
        } else {
            $listStmt->bind_param('ss', $listFrom, $listTo);
        }
        $listStmt->execute();
        $result = $listStmt->get_result();
        ?>

        <!-- Filter + Export Section -->
        <div class="flex flex-wrap gap-4 items-end justify-between mb-4 mt-6">
          <div class="flex flex-wrap gap-2 items-center min-w-0">
            <label for="employeeFilter" class="font-semibold text-gray-700">Employee:</label>
            <input type="text" id="employeeFilter" class="border rounded px-2 py-1 text-sm" placeholder="Enter employee name">
          </div>

          <div class="flex flex-wrap gap-2 items-center min-w-0">
            <label for="startDate" class="font-semibold text-gray-700">From:</label>
            <input type="date" id="startDate" class="border rounded px-2 py-1 text-sm">

            <label for="endDate" class="font-semibold text-gray-700">To:</label>
            <input type="date" id="endDate" class="border rounded px-2 py-1 text-sm">

            <button id="applyFilter" class="bg-blue-600 text-white px-3 py-1 rounded hover:bg-blue-700 text-sm">Apply Filter</button>
          </div>
        </div>

        <!-- Attendance Table -->
<div class="overflow-x-auto bg-white rounded-lg shadow mb-16"> <!-- Added mb-16 for bottom margin -->
  <table id="attendanceTable" class="ui-table min-w-full divide-y divide-gray-200">
    <thead class="bg-gray-50">
      <tr>
        <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Employee</th>
        <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Username</th>
        <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Work Date</th>
        <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Clock In</th>
        <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Clock Out</th>
        <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Break In</th>
        <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Break Out</th>
        <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Break Violation</th>
        <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Clock In Photo</th>
        <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Clock Out Photo</th>
        <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Hours Worked</th>
        <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Remarks</th>
      </tr>
    </thead>
    <tbody class="bg-white divide-y divide-gray-200">
      <?php if ($result->num_rows > 0): ?>
        <?php while ($row = $result->fetch_assoc()): ?>
          <tr class="<?= $row['break_violation'] ? 'bg-red-50' : 'hover:bg-gray-50' ?>">
            <td class="px-3 py-2">
              <div class="employee-info">
                <div class="employee-name"><?= htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) ?></div>
                <div class="employee-details"><?= htmlspecialchars($row['position'] ?? '') ?> • <?= htmlspecialchars($row['department_name'] ?? '') ?></div>
                <div class="employee-id">ID: <?= htmlspecialchars($row['employee_id']) ?></div>
              </div>
            </td>
            <td class="px-3 py-2 text-sm"><?= htmlspecialchars($row['username'] ?? '') ?></td>
            <td class="px-3 py-2 text-sm"><?= htmlspecialchars($row['work_date'] ?? '') ?></td>
            <td class="px-3 py-2 text-sm"><?= htmlspecialchars($row['clock_in'] ?? 'Not Clocked In') ?></td>
            <td class="px-3 py-2 text-sm"><?= htmlspecialchars($row['clock_out'] ?? 'Not Clocked Out') ?></td>
            <td class="px-3 py-2 text-sm"><?= htmlspecialchars($row['break_in'] ?? 'Not Started') ?></td>
            <td class="px-3 py-2 text-sm"><?= htmlspecialchars($row['break_out'] ?? 'Not Ended') ?></td>
            <td class="px-3 py-2 text-sm <?= $row['break_violation'] ? 'text-red-600 font-semibold' : '' ?>">
              <?= $row['break_violation'] ? "Exceeded {$row['break_over_minutes']} min" : '-' ?>
            </td>
            <td class="px-3 py-2">
              <?php if (!empty($row['clock_in_image'])): ?>
              <img src="<?= htmlspecialchars(hr3_file_url('clock_in', (string) $row['attendance_id'])) ?>" loading="lazy"
                     data-src="<?= htmlspecialchars(hr3_file_url('clock_in', (string) $row['attendance_id'])) ?>"
                     class="h-10 w-10 object-cover rounded border preview-img"
                     alt="Clock In"
                     onerror="this.onerror=null; this.src=''; this.parentNode.innerHTML='No Photo';">
              <?php else: ?>
                <span class="text-xs text-gray-400">No Photo</span>
              <?php endif; ?>
            </td>
            <td class="px-3 py-2">
              <?php if (!empty($row['clock_out_image'])): ?>
                <img src="<?= htmlspecialchars(hr3_file_url('clock_out', (string) $row['attendance_id'])) ?>" loading="lazy"
                     data-src="<?= htmlspecialchars(hr3_file_url('clock_out', (string) $row['attendance_id'])) ?>"
                     class="h-10 w-10 object-cover rounded border preview-img"
                     alt="Clock Out"
                     onerror="this.onerror=null; this.src=''; this.parentNode.innerHTML='No Photo';">
              <?php else: ?>
                <span class="text-xs text-gray-400">No Photo</span>
              <?php endif; ?>
            </td>
            <td class="px-3 py-2 text-sm"><?= htmlspecialchars(formatHoursWorked($row['hours_worked'])) ?></td>
            <td class="px-3 py-2 text-sm"><?= htmlspecialchars($row['remarks'] ?? '-') ?></td>
          </tr>
        <?php endwhile; ?>
      <?php else: ?>
        <tr><td colspan="12" class="text-center text-gray-500 py-4 text-sm">No attendance records found.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

        <!-- Include jQuery, DataTables, and Select2 -->
        <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
        <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
        <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

        <script>
          $(document).ready(function() {
            // Initialize Select2
            $('#employee-select').select2({ 
              placeholder: "Select Employee", 
              allowClear: true,
              width: '100%'
            });
            
            // Initialize DataTable
            var table = $('#attendanceTable').DataTable({
              "order": [[2, "desc"]],
              "pageLength": 10,
              "lengthMenu": [10, 25, 50, 100],
              "pagingType": "simple_numbers",
              "language": {
                "search": "Search:",
                "lengthMenu": "Show _MENU_ entries",
                "info": "Showing _START_ to _END_ of _TOTAL_ entries",
                "infoEmpty": "Showing 0 to 0 of 0 entries",
                "infoFiltered": "(filtered from _MAX_ total entries)"
              }
            });

            // Employee filter
            $('#employeeFilter').on('keyup', function() {
              table.column(0).search(this.value).draw();
            });

            // Date range filter
            $.fn.dataTable.ext.search.push(
              function(settings, data, dataIndex) {
                var min = $('#startDate').val();
                var max = $('#endDate').val();
                var date = data[2] || ''; // Work date column

                if (min === '' && max === '') return true;
                if (min === '' && date <= max) return true;
                if (max === '' && date >= min) return true;
                if (date >= min && date <= max) return true;
                return false;
              }
            );

            $('#applyFilter').on('click', function() {
              table.draw();
            });

          });
        </script>

        <?php else: // Employee view ?>
          
          <?php
          if (!isset($_SESSION['employee_id'])) {
              header("Location: ../index.php");
              exit;
          }

          $loggedInEmployeeId = $_SESSION['employee_id'];

          // Get employee-specific AI insights
          $personalInsights = attendance_insights_cached('insights', [$loggedInEmployeeId], fn () => getAIAttendanceInsights($mainConn, $empConn, $loggedInEmployeeId));
          $personalPredictions = attendance_insights_cached('predictions', [$loggedInEmployeeId], fn () => getAIPredictions($mainConn, $empConn, $loggedInEmployeeId));

          // Handle Break In/Out
          if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
              $sqlCheck = "
                  SELECT a.attendance_id, a.break_in, a.break_out, a.clock_in,
                         s.work_date, s.shift_id, sh.start_time, sh.end_time, sh.break_minutes
                  FROM attendance a
                  JOIN employee_schedules s ON a.schedule_id = s.schedule_id
                  JOIN employees e ON s.employee_id = e.employee_id
                  JOIN shifts sh ON s.shift_id = sh.shift_id
                  WHERE e.employee_id = ? AND a.clock_out IS NULL
                  ORDER BY a.clock_in DESC
                  LIMIT 1
              ";
              $stmtCheck = $mainConn->prepare($sqlCheck);
              $stmtCheck->bind_param("s", $loggedInEmployeeId);
              $stmtCheck->execute();
              $resultCheck = $stmtCheck->get_result();
              $attendance = $resultCheck->fetch_assoc();

              if ($attendance) {
                  $clockInDate = date('Y-m-d', strtotime($attendance['clock_in']));
                  $shiftStart = strtotime($clockInDate . ' ' . $attendance['start_time']);
                  $shiftEnd   = strtotime($clockInDate . ' ' . $attendance['end_time']);

                  if ($attendance['start_time'] > $attendance['end_time']) {
                      $shiftEnd += 24*3600;
                  }

                  $nowTimestamp = time();

                  if ($nowTimestamp < $shiftStart || $nowTimestamp > $shiftEnd) {
                      echo "<div class='text-red-500'>Cannot record break outside shift hours</div>";
                  } else {
                      $breakAllowed = (int)$attendance['break_minutes'];

                      if ($_POST['action'] === 'break_in' && !$attendance['break_in']) {
                          if ($breakAllowed === 0) {
                              echo "<div class='text-red-500'>This shift does not allow a break.</div>";
                          } else {
                              $now = date('Y-m-d H:i:s');
                              $sqlUpdate = "UPDATE attendance SET break_in=? WHERE attendance_id=? LIMIT 1";
                              $stmtUpdate = $mainConn->prepare($sqlUpdate);
                              $stmtUpdate->bind_param("ss", $now, $attendance['attendance_id']);
                              $stmtUpdate->execute();
                          }
                      } elseif ($_POST['action'] === 'break_out' && $attendance['break_in'] && !$attendance['break_out']) {
                          if ($breakAllowed === 0) {
                              echo "<div class='text-red-500'>This shift does not allow a break.</div>";
                          } else {
                              $now = date('Y-m-d H:i:s');
                              $breakStart = strtotime($attendance['break_in']);
                              $breakDurationMinutes = ($nowTimestamp - $breakStart) / 60;

                              $breakViolation = 0;
                              $overMinutes = 0;

                              if ($breakDurationMinutes > $breakAllowed) {
                                  $breakViolation = 1;
                                  $overMinutes = round($breakDurationMinutes - $breakAllowed, 2);
                              }

                              $sqlUpdate = "
                                  UPDATE attendance 
                                  SET break_out=?, break_violation=?, break_over_minutes=?
                                  WHERE attendance_id=? LIMIT 1
                              ";
                              $stmtUpdate = $mainConn->prepare($sqlUpdate);
                              $stmtUpdate->bind_param("siis", $now, $breakViolation, $overMinutes, $attendance['attendance_id']);
                              $stmtUpdate->execute();

                              if ($breakViolation) {
                                  echo "<div class='text-red-500'>Break exceeded allowed {$breakAllowed} minutes by {$overMinutes} minutes.</div>";
                              }
                          }
                      }
                  }
              }
          }

          // Fetch all attendance for display
          $sql = "
          SELECT 
              e.employee_id,
              CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
              d.name AS department_name,
              p.title AS position,
              u.username,
              s.work_date,
              a.attendance_id,
              a.clock_in,
              a.clock_out,
              a.break_in,
              a.break_out,
              a.clock_in_image,
              a.clock_out_image,
              a.hours_worked,
              a.remarks,
              sh.start_time AS shift_start,
              sh.end_time AS shift_end,
              sh.break_minutes
          FROM attendance a
          JOIN users u ON a.user_id = u.user_id
          JOIN employee_schedules s ON a.schedule_id = s.schedule_id
          JOIN employees e ON s.employee_id = e.employee_id
          LEFT JOIN departments d ON e.department_id = d.department_id
          LEFT JOIN positions p ON e.position_id = p.position_id
          LEFT JOIN shifts sh ON s.shift_id = sh.shift_id
          WHERE e.employee_id = ?
          ORDER BY s.work_date DESC, a.clock_in DESC
          ";
          $stmt = $mainConn->prepare($sql);
          $stmt->bind_param("s", $loggedInEmployeeId);
          $stmt->execute();
          $result = $stmt->get_result();

          // Fetch latest attendance for live display
          $sqlToday = "
          SELECT a.attendance_id, a.clock_in, a.clock_out, a.break_in, a.break_out
          FROM attendance a
          JOIN employee_schedules s ON a.schedule_id = s.schedule_id
          JOIN employees e ON s.employee_id = e.employee_id
          WHERE e.employee_id = ?
          ORDER BY a.clock_in DESC
          LIMIT 1
          ";
          $stmtToday = $mainConn->prepare($sqlToday);
          $stmtToday->bind_param("s", $loggedInEmployeeId);
          $stmtToday->execute();
          $resultToday = $stmtToday->get_result();
          $latest = $resultToday->fetch_assoc() ?? [];
          $clockInTime = $latest['clock_in'] ?? null;
          $clockOutTime = $latest['clock_out'] ?? null;
          $breakInTime = $latest['break_in'] ?? null;
          $breakOutTime = $latest['break_out'] ?? null;
          ?>

          <div class="overflow-x-auto p-4 bg-gray-50 min-h-screen">
            <h2 class="text-2xl font-bold mb-4 text-gray-800">My Attendance Dashboard</h2>

            <!-- Personal AI Insights for Employee -->
            <div class="attendance-panel mb-6">
              <div class="attendance-section-title mb-3">
                <i data-lucide="brain" class="w-5 h-5 text-purple-600"></i>
                <h3 class="font-semibold text-gray-800">Your Personal AI Insights</h3>
              </div>
              <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <?php foreach ($personalInsights as $insight): ?>
                  <div class="attendance-insight attendance-tone-info text-sm">
                    <span class="font-medium text-gray-700"><?= $insight['title'] ?>:</span>
                    <span class="text-gray-600 ml-1"><?= $insight['message'] ?></span>
                  </div>
                <?php endforeach; ?>
                
                <?php if (!empty($personalPredictions)): ?>
                  <div class="attendance-insight attendance-tone-info md:col-span-2">
                    <div class="attendance-section-title">
                      <i data-lucide="sparkles" class="w-4 h-4 text-purple-600"></i>
                      <span class="font-medium text-gray-800">AI Suggestion:</span>
                      <span class="text-gray-700"><?= htmlspecialchars($personalPredictions[0]['prediction'] ?? '') ?></span>
                    </div>
                  </div>
                <?php endif; ?>
              </div>
            </div>

            <!-- Live Status Card -->
            <div class="mb-6 p-4 bg-white shadow rounded-lg border border-gray-200">
              <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-4">
                <div>
                  <span class="font-semibold text-gray-700">Today's Status:</span>
                  <span class="text-gray-900 ml-2"><?= $clockInTime ? 'Clocked In at ' . date('H:i', strtotime($clockInTime)) : 'Not Clocked In' ?></span>
                </div>
                <div>
                  <span class="font-semibold text-gray-700">Hours Worked:</span>
                  <span id="liveHoursWorked" class="text-gray-900 ml-2">0 min</span>
                </div>
                <?php if ($breakInTime && !$breakOutTime): ?>
                  <div>
                    <span class="font-semibold text-gray-700">On Break Since:</span>
                    <span class="text-gray-900 ml-2"><?= date('H:i', strtotime($breakInTime)) ?></span>
                  </div>
                <?php endif; ?>
              </div>
            </div>

            <script>
            const clockInTime = "<?= $clockInTime ?? '' ?>";
            const clockOutTime = "<?= $clockOutTime ?? '' ?>";
            const breakInTime = "<?= $breakInTime ?? '' ?>";
            const breakOutTime = "<?= $breakOutTime ?? '' ?>";

            function getTimeDiffInSeconds(start, end = null) {
                if (!start) return 0;
                const s = new Date(start.replace(' ', 'T'));
                const e = end ? new Date(end.replace(' ', 'T')) : new Date();
                return Math.floor((e - s) / 1000);
            }

            function formatDuration(seconds) {
                const hours = Math.floor(seconds / 3600);
                seconds %= 3600;
                const minutes = Math.floor(seconds / 60);
                const secs = seconds % 60;
                let text = '';
                if (hours) text += hours + ' hr' + (hours>1?'s ':' ');
                if (minutes) text += minutes + ' min ';
                text += secs + ' sec';
                return text;
            }

            function updateLiveHours() {
                if (clockInTime) {
                    let totalSeconds = getTimeDiffInSeconds(clockInTime, clockOutTime);
                    if (breakInTime && !breakOutTime) {
                        totalSeconds -= getTimeDiffInSeconds(breakInTime);
                    } else if (breakInTime && breakOutTime) {
                        totalSeconds -= getTimeDiffInSeconds(breakInTime, breakOutTime);
                    }
                    document.getElementById('liveHoursWorked').textContent = formatDuration(totalSeconds);
                }
            }

            updateLiveHours();
            setInterval(updateLiveHours, 1000);
            </script>

            <!-- Attendance History Table -->
            <form method="POST" class="bg-white shadow rounded-lg border border-gray-200 overflow-hidden">
              <div class="overflow-x-auto">
                <table class="ui-table min-w-full divide-y divide-gray-200">
                  <thead class="bg-gray-100">
                    <tr>
                      <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Work Date</th>
                      <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Clock In</th>
                      <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Clock Out</th>
                      <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Break In</th>
                      <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Break Out</th>
                      <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Break Actions</th>
                      <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Hours Worked</th>
                      <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Remarks</th>
                    </tr>
                  </thead>
                  <tbody class="bg-white divide-y divide-gray-200">
                    <?php if ($result->num_rows > 0): ?>
                      <?php while ($row = $result->fetch_assoc()): ?>
                        <tr class="hover:bg-gray-50">
                          <td class="px-4 py-2 text-sm text-gray-700 whitespace-nowrap"><?= htmlspecialchars($row['work_date'] ?? '') ?></td>
                          <td class="px-4 py-2 text-sm text-gray-700 whitespace-nowrap"><?= htmlspecialchars($row['clock_in'] ?? '') ?></td>
                          <td class="px-4 py-2 text-sm text-gray-700 whitespace-nowrap"><?= htmlspecialchars($row['clock_out'] ?? '') ?></td>
                          <td class="px-4 py-2 text-sm text-gray-700 whitespace-nowrap"><?= htmlspecialchars($row['break_in'] ?? 'Not Started') ?></td>
                          <td class="px-4 py-2 text-sm text-gray-700 whitespace-nowrap"><?= htmlspecialchars($row['break_out'] ?? 'Not Ended') ?></td>
                          <td class="px-4 py-2 text-sm whitespace-nowrap">
                            <?php if (!$row['break_in'] && $row['clock_in'] && !$row['clock_out']): ?>
                              <button type="submit" name="action" value="break_in" class="px-2 py-1 bg-blue-500 hover:bg-blue-600 text-white rounded text-sm">Break In</button>
                            <?php elseif ($row['break_in'] && !$row['break_out']): ?>
                              <button type="submit" name="action" value="break_out" class="px-2 py-1 bg-green-500 hover:bg-green-600 text-white rounded text-sm">Break Out</button>
                            <?php else: ?>
                              <span class="text-gray-500 text-sm">Completed</span>
                            <?php endif; ?>
                          </td>
                          <td class="px-4 py-2 text-sm text-gray-700 whitespace-nowrap"><?= htmlspecialchars(formatHoursWorked($row['hours_worked'])) ?></td>
                          <td class="px-4 py-2 text-sm text-gray-700"><?= htmlspecialchars($row['remarks'] ?? '') ?></td>
                        </tr>
                      <?php endwhile; ?>
                    <?php else: ?>
                      <tr><td colspan="8" class="text-center text-gray-500 py-4">No attendance records found.</td></tr>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>
            </form>
          </div>

        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Image Preview Modal -->
  <div id="imagePreviewModal" class="ui-modal ui-modal-preview fixed inset-0 bg-black/70 flex items-center justify-center hidden z-50" data-ui-modal role="dialog" aria-modal="true" aria-label="Attendance image preview">
    <div class="ui-modal-panel relative">
      <button id="closeImagePreview" type="button" data-ui-modal-close aria-label="Close image preview" class="ui-button ui-button-secondary absolute top-2 right-2 text-white text-3xl font-bold">&times;</button>
      <img id="imagePreview" class="max-w-[90vw] max-h-[90vh] rounded shadow-lg" alt="Preview">
    </div>
  </div>

  <script>
  document.addEventListener('DOMContentLoaded', function() {
    // Image preview functionality
    const modal = document.getElementById('imagePreviewModal');
    const modalImg = document.getElementById('imagePreview');
    const closeBtn = document.getElementById('closeImagePreview');

    document.querySelectorAll('.preview-img').forEach(img => {
      img.addEventListener('click', function(e) {
        e.preventDefault();
        const src = this.dataset.src || this.src;
        if (src) {
          modalImg.src = src;
          modal.classList.remove('hidden');
        }
      });
    });

    const closeModal = () => {
      modal.classList.add('hidden');
      modalImg.src = '';
    };

    closeBtn.addEventListener('click', closeModal);
    modal.addEventListener('click', (e) => {
      if(e.target === modal) closeModal();
    });

    document.addEventListener('keydown', (e) => {
      if(e.key === 'Escape' && !modal.classList.contains('hidden')) {
        closeModal();
      }
    });
  });
  </script>
</body>
</html>
