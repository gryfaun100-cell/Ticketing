<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

if (!isset($_GET['ticket_id'])) {
    http_response_code(400);
    exit();
}

$stmt = $pdo->prepare("
    SELECT r.*, u.full_name as user_name 
    FROM ticket_remarks r
    LEFT JOIN users u ON r.user_id = u.id
    WHERE r.ticket_id = ?
    ORDER BY r.created_at DESC
");

$stmt->execute([$_GET['ticket_id']]);
$remarks = $stmt->fetchAll();

header('Content-Type: application/json');
echo json_encode($remarks);
?>