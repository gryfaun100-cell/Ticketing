<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

if (!isset($_GET['id'])) {
    http_response_code(400);
    exit();
}

$stmt = $pdo->prepare("
    SELECT 
        t.*,
        c.company_name,
        c.contact_person,
        c.email as client_email,
        c.phone as client_phone,
        p.product_name,
        ct.concern_name,
        tc.category_name as technical_name,
        u.full_name as assigned_to_name,
        creator.full_name as created_by_name
    FROM tickets t
    LEFT JOIN clients c ON t.client_id = c.id
    LEFT JOIN products p ON t.product_id = p.id
    LEFT JOIN concern_types ct ON t.concern_id = ct.id
    LEFT JOIN technical_categories tc ON t.technical_id = tc.id
    LEFT JOIN users u ON t.assigned_to = u.id
    LEFT JOIN users creator ON t.created_by = creator.id
    WHERE t.id = ?
");

$stmt->execute([$_GET['id']]);
$ticket = $stmt->fetch();

if ($ticket) {
    header('Content-Type: application/json');
    echo json_encode($ticket);
} else {
    http_response_code(404);
}
?>