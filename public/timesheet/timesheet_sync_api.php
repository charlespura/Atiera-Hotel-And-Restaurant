<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

include __DIR__ . '/../../config/database/main.php'; // Cloud DB connection

$input = file_get_contents('php://input');
$data = json_decode($input,true);

if(!$data || !isset($data['timesheet_id'])){
    echo json_encode(['success'=>0,'message'=>'Invalid input']); exit;
}

$timesheet_id = mysqli_real_escape_string($conn,$data['timesheet_id']);
$user_id = mysqli_real_escape_string($conn,$data['user_id'] ?? '');
$schedule_id = mysqli_real_escape_string($conn,$data['schedule_id'] ?? '');
$period_start = isset($data['period_start']) ? "'".mysqli_real_escape_string($conn,$data['period_start'])."'" : "NULL";
$period_end = isset($data['period_end']) ? "'".mysqli_real_escape_string($conn,$data['period_end'])."'" : "NULL";
$total_hours = $data['total_hours'] ?? "NULL";
$break_hours = $data['break_hours'] ?? "NULL";
$overtime_hours = $data['overtime_hours'] ?? "NULL";
$undertime_hours = $data['undertime_hours'] ?? "NULL";
$late_minutes = $data['late_minutes'] ?? "NULL";
$break_violation = $data['break_violation'] ?? "NULL";
$status = mysqli_real_escape_string($conn,$data['status'] ?? '');
$remarks = mysqli_real_escape_string($conn,$data['remarks'] ?? '');
$created_at = isset($data['created_at']) ? "'".mysqli_real_escape_string($conn,$data['created_at'])."'" : "NOW()";
$updated_at = isset($data['updated_at']) ? "'".mysqli_real_escape_string($conn,$data['updated_at'])."'" : "NOW()";

$sql = "INSERT INTO timesheet 
(timesheet_id,user_id,schedule_id,period_start,period_end,total_hours,break_hours,overtime_hours,undertime_hours,late_minutes,break_violation,status,remarks,created_at,updated_at)
VALUES
('$timesheet_id','$user_id','$schedule_id',$period_start,$period_end,$total_hours,$break_hours,$overtime_hours,$undertime_hours,$late_minutes,$break_violation,'$status','$remarks',$created_at,$updated_at)
ON DUPLICATE KEY UPDATE
user_id='$user_id', schedule_id='$schedule_id', period_start=$period_start, period_end=$period_end,
total_hours=$total_hours, break_hours=$break_hours, overtime_hours=$overtime_hours, undertime_hours=$undertime_hours,
late_minutes=$late_minutes, break_violation=$break_violation, status='$status', remarks='$remarks', updated_at=NOW()";

if(mysqli_query($conn,$sql)){
    echo json_encode(['success'=>1,'message'=>'Timesheet synced']);
}else{
    echo json_encode(['success'=>0,'message'=>mysqli_error($conn)]);
}
?>
