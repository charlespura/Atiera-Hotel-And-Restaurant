<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
// cronjobAbsence.php
// Run this to detect absences for specific date ranges

error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);

require_once __DIR__ . '/../../config/database/main.php';
$mainConn = $conn; // Save main connection

require_once __DIR__ . '/../../config/database/employee.php';
$empConn = $conn; // Save employee connection

class AbsenceCronJob {
    private $mainDb;
    private $empDb;
    
    public function __construct($mainConn, $empConn) {
        $this->mainDb = $mainConn;
        $this->empDb = $empConn;
    }
    
    /**
     * Detect absences for a specific date range
     */
    public function detectAbsences($startDate = null, $endDate = null) {
        if (!$startDate) {
            // Default to last 30 days if no date specified
            $startDate = date('Y-m-d', strtotime('-30 days'));
        }
        if (!$endDate) {
            $endDate = date('Y-m-d'); // Today
        }
        
        $detectedCount = 0;
        $currentDate = $startDate;
        
        $this->logActivity("Starting absence detection for range: $startDate to $endDate");
        
        while (strtotime($currentDate) <= strtotime($endDate)) {
            $detectedForDate = $this->detectAbsencesForDate($currentDate);
            $detectedCount += $detectedForDate;
            if ($detectedForDate > 0) {
                $this->logActivity("Found $detectedForDate absences for $currentDate");
            }
            $currentDate = date('Y-m-d', strtotime($currentDate . ' +1 day'));
        }
        
        $this->logActivity("Absence detection completed for $startDate to $endDate. Total found: $detectedCount");
        return $detectedCount;
    }
    
    /**
     * Detect all absences (no date limit)
     */
    public function detectAllAbsences() {
        // Get the earliest schedule date
        $query = "SELECT MIN(work_date) as earliest_date FROM employee_schedules WHERE status = 'scheduled'";
        $result = $this->mainDb->query($query);
        $row = $result->fetch_assoc();
        $startDate = $row['earliest_date'] ?? date('Y-m-d', strtotime('-1 year'));
        
        $endDate = date('Y-m-d'); // Today
        
        $this->logActivity("Starting FULL absence detection from $startDate to $endDate");
        return $this->detectAbsences($startDate, $endDate);
    }
    
    /**
     * Detect absences for a single date
     */
    private function detectAbsencesForDate($date) {
        try {
            // Get all scheduled employees who didn't clock in
            $query = "
                SELECT 
                    es.schedule_id,
                    es.employee_id,
                    es.work_date
                FROM employee_schedules es
                LEFT JOIN attendance a 
                    ON es.schedule_id = a.schedule_id 
                    AND DATE(a.clock_in) = es.work_date
                LEFT JOIN absences ab 
                    ON es.schedule_id = ab.schedule_id 
                    AND ab.absence_date = es.work_date
                WHERE es.work_date = ?
                    AND es.status = 'scheduled'
                    AND a.attendance_id IS NULL  -- No attendance record
                    AND ab.absence_id IS NULL    -- Not already recorded
            ";
            
            $stmt = $this->mainDb->prepare($query);
            $stmt->bind_param("s", $date);
            $stmt->execute();
            $result = $stmt->get_result();
            
            $missedShifts = [];
            while ($row = $result->fetch_assoc()) {
                $missedShifts[] = $row;
            }
            $stmt->close();
            
            $detectedCount = 0;
            foreach ($missedShifts as $shift) {
                // Approved whole-day official business: the employee worked outside the office, not absent.
                if ($this->hasWholeDayOfficialBusiness($shift['employee_id'], $date)) {
                    continue;
                }
                // Check if employee has approved leave for this date
                $leaveStatus = $this->checkApprovedLeave($shift['employee_id'], $date);
                
                // Determine absence type
                $absenceType = $this->determineAbsenceType($shift['employee_id'], $date, $leaveStatus);
                
                // Insert absence record
                $insertQuery = "
                    INSERT INTO absences (
                        schedule_id, 
                        employee_id, 
                        absence_date, 
                        absence_type,
                        reason,
                        auto_detected,
                        status
                    ) VALUES (
                        ?, ?, ?, ?, ?, 1, ?
                    )
                ";
                
                $reason = $leaveStatus ? 'Covered by approved leave' : 'No clock-in record found';
                $status = $leaveStatus ? 'Excused' : 'Recorded';
                
                $insertStmt = $this->mainDb->prepare($insertQuery);
                $insertStmt->bind_param(
                    "ssssss", 
                    $shift['schedule_id'], 
                    $shift['employee_id'], 
                    $shift['work_date'], 
                    $absenceType, 
                    $reason, 
                    $status
                );
                
                if ($insertStmt->execute()) {
                    $detectedCount++;
                }
                $insertStmt->close();
            }
            
            return $detectedCount;
            
        } catch (Exception $e) {
            $this->logActivity("Error detecting absences for $date: " . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * Check if employee has approved leave for a date
     */
    /**
     * Approved whole-day official business (HR3 ob_requests, employee database).
     */
    private function hasWholeDayOfficialBusiness($employeeId, $date) {
        try {
            $stmt = $this->empDb->prepare("SELECT 1 FROM ob_requests WHERE employee_id = ? AND work_date = ? AND status = 'Approved' AND whole_day = 1 LIMIT 1");
            $stmt->bind_param("ss", $employeeId, $date);
            $stmt->execute();
            $found = (bool) $stmt->get_result()->fetch_row();
            $stmt->close();
            return $found;
        } catch (Throwable $error) {
            return false; // OB table not installed yet
        }
    }

    private function checkApprovedLeave($employeeId, $date) {
        $query = "
            SELECT COUNT(*) as count 
            FROM leave_requests 
            WHERE employee_id = ?
                AND status = 'Approved'
                AND ? BETWEEN start_date AND end_date
        ";
        
        $stmt = $this->mainDb->prepare($query);
        $stmt->bind_param("ss", $employeeId, $date);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();
        
        return $row['count'] > 0;
    }
    
    /**
     * Determine absence type based on patterns
     */
    private function determineAbsenceType($employeeId, $date, $hasLeave = false) {
        if ($hasLeave) {
            return 'Approved Leave';
        }

        return 'Unexcused';
    }
    
    /**
     * Check if employee was absent on previous date
     */
    private function checkPreviousAbsence($employeeId, $date) {
        $query = "
            SELECT COUNT(*) as count 
            FROM absences 
            WHERE employee_id = ?
                AND absence_date = ?
        ";
        
        $stmt = $this->mainDb->prepare($query);
        $stmt->bind_param("ss", $employeeId, $date);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();
        
        return $row['count'] > 0;
    }
    
    /**
     * Log activity
     */
    private function logActivity($message) {
        $logFile = __DIR__ . '/absence_cron.log';
        
        $timestamp = date('Y-m-d H:i:s');
        $logMessage = "[$timestamp] $message" . PHP_EOL;
        
        if (@file_put_contents($logFile, $logMessage, FILE_APPEND) === false) {
            error_log("Absence Cron: " . $message);
        }
    }
    
    /**
     * Get absence statistics
     */
    public function getStatistics($startDate = null, $endDate = null) {
        if (!$startDate) {
            $startDate = date('Y-m-d', strtotime('-30 days'));
        }
        if (!$endDate) {
            $endDate = date('Y-m-d');
        }
        
        $stats = [];
        
        // Range stats
        $query = "
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'Recorded' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = 'Excused' THEN 1 ELSE 0 END) as excused,
                SUM(CASE WHEN absence_type = 'Unexcused' THEN 1 ELSE 0 END) as unexcused,
                SUM(penalty_applied) as penalties,
                SUM(deducted_amount) as total_deductions
            FROM absences 
            WHERE absence_date BETWEEN ? AND ?
        ";
        
        $stmt = $this->mainDb->prepare($query);
        $stmt->bind_param("ss", $startDate, $endDate);
        $stmt->execute();
        $result = $stmt->get_result();
        $stats['range'] = $result->fetch_assoc();
        $stmt->close();
        
        // Absences by type for the range
        $query = "
            SELECT absence_type, COUNT(*) as count
            FROM absences 
            WHERE absence_date BETWEEN ? AND ?
            GROUP BY absence_type
            ORDER BY count DESC
        ";
        
        $stmt = $this->mainDb->prepare($query);
        $stmt->bind_param("ss", $startDate, $endDate);
        $stmt->execute();
        $result = $stmt->get_result();
        $stats['by_type'] = [];
        while ($row = $result->fetch_assoc()) {
            $stats['by_type'][] = $row;
        }
        $stmt->close();
        
        return $stats;
    }
}

// Run the cron job if called directly
if (php_sapi_name() === 'cli' || isset($_GET['run_cron'])) {
    try {
        $cron = new AbsenceCronJob($mainConn, $empConn);
        
        $action = $_GET['action'] ?? 'range';
        $response = ['success' => true];
        
        switch ($action) {
            case 'all':
                // Detect ALL absences (from earliest schedule to today)
                $detected = $cron->detectAllAbsences();
                $response['detected'] = $detected;
                $response['message'] = "Full absence detection completed";
                break;
                
            case 'range':
                // Detect absences for a specific range
                $startDate = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-d', strtotime('-30 days'));
                $endDate = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');
                $detected = $cron->detectAbsences($startDate, $endDate);
                $response['detected'] = $detected;
                $response['start_date'] = $startDate;
                $response['end_date'] = $endDate;
                $response['message'] = "Range detection completed for $startDate to $endDate";
                break;
                
            case 'stats':
                // Just get statistics without detecting
                $startDate = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-d', strtotime('-30 days'));
                $endDate = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');
                $stats = $cron->getStatistics($startDate, $endDate);
                $response['stats'] = $stats;
                break;
                
            default:
                // Default to yesterday (backward compatibility)
                $startDate = date('Y-m-d', strtotime('-1 day'));
                $endDate = $startDate;
                $detected = $cron->detectAbsences($startDate, $endDate);
                $response['detected'] = $detected;
                $response['start_date'] = $startDate;
                $response['end_date'] = $endDate;
        }
        
        if (php_sapi_name() === 'cli') {
            echo json_encode($response, JSON_PRETTY_PRINT) . "\n";
        } else {
            header('Content-Type: application/json');
            echo json_encode($response);
        }
        
    } catch (Exception $e) {
        if (php_sapi_name() === 'cli') {
            echo "Error: " . $e->getMessage() . "\n";
        } else {
            header('HTTP/1.1 500 Internal Server Error');
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }
}
?>
