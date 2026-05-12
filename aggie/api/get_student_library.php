<?php
header('Content-Type: application/json');

$host = 'localhost';
$dbname = 'Clearance';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    echo json_encode(['error' => 'Database connection failed']);
    exit();
}

$reg_number = $_GET['reg_number'] ?? '';

if (!$reg_number) {
    echo json_encode(['error' => 'Registration number required']);
    exit();
}

// Get library borrowings
$stmt = $pdo->prepare("
    SELECT * FROM library_borrowings 
    WHERE reg_number = ?
    ORDER BY borrowed_date DESC
");
$stmt->execute([$reg_number]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode([
    'has_borrowings' => count($items) > 0,
    'items' => $items
]);
?>