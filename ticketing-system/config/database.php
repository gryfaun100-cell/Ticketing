<?php
session_start();

$host = 'localhost';
$dbname = 'ticketing_system';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}

// Check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// Redirect if not logged in
function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit();
    }
}

// Check user role
function hasRole($role) {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === $role;
}

// Generate ticket number
function generateTicketNumber($pdo) {
    $prefix = 'TKT';
    $year = date('Y');
    $month = date('m');
    
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM tickets WHERE YEAR(created_at) = $year AND MONTH(created_at) = $month");
    $result = $stmt->fetch();
    $count = $result['count'] + 1;
    
    return $prefix . $year . $month . str_pad($count, 4, '0', STR_PAD_LEFT);
}
?>