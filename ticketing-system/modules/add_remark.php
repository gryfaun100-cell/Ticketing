<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$data = json_decode(file_get_contents('php://input'), true);

if (!isset($data['ticket_id']) || !isset($data['remark'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing data']);
    exit();
}

try {
    $stmt = $pdo->prepare("INSERT INTO ticket_remarks (ticket_id, user_id, remark) VALUES (?, ?, ?)");
    $stmt->execute([$data['ticket_id'], $_SESSION['user_id'], $data['remark']]);
    
    echo json_encode(['success' => true]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>