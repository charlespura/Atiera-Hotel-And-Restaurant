<?php
include __DIR__ . '/../dbconnection/dbEmployee.php';
$empConn = $conn;

$department_id = $_GET['department_id'] ?? '';
$position_id = $_GET['position_id'] ?? '';

if($department_id && $position_id){
    $stmt = $empConn->prepare("SELECT first_name, last_name FROM employees WHERE department_id=? AND position_id=? AND status=1");
    $stmt->bind_param("ss", $department_id, $position_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    echo json_encode($result);
}
?>
