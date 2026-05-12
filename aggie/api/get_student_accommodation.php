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

// Get student accommodation details for current year (Year 4, Semester 1 & 2)
$stmt = $pdo->prepare("
    SELECT sa.*, h.hostel_name
    FROM student_accommodation sa
    LEFT JOIN hostels h ON sa.hostel_id = h.id
    WHERE sa.reg_number = ? AND sa.year_of_study = 4
    ORDER BY sa.semester
");
$stmt->execute([$reg_number]);
$accommodation = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get issued items
$stmt = $pdo->prepare("
    SELECT * FROM accommodation_issued_items 
    WHERE reg_number = ?
    ORDER BY issued_date DESC
");
$stmt->execute([$reg_number]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Check if student was accommodated in first year (for reference)
$stmt = $pdo->prepare("
    SELECT COUNT(*) as count FROM student_accommodation 
    WHERE reg_number = ? AND is_accommodated = 1 AND year_of_study = 1
");
$stmt->execute([$reg_number]);
$was_accommodated = $stmt->fetch()['count'] > 0;

echo json_encode([
    'was_accommodated' => $was_accommodated,
    'accommodation' => $accommodation,
    'items' => $items,
    'has_items' => count($items) > 0
]);
?>