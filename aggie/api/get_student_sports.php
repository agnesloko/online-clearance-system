<?php
header('Content-Type: application/json');

// Database connection
$host = 'localhost';
$dbname = 'Clearance';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    echo json_encode(['error' => 'Database connection failed: ' . $e->getMessage()]);
    exit();
}

$reg_number = $_GET['reg_number'] ?? '';

if (!$reg_number) {
    echo json_encode(['error' => 'Registration number required']);
    exit();
}

// Get student info
$stmt = $pdo->prepare("SELECT first_name, last_name, course FROM students WHERE reg_number = ?");
$stmt->execute([$reg_number]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    echo json_encode(['error' => 'Student not found']);
    exit();
}

// Get sports assignments for this student
$stmt = $pdo->prepare("
    SELECT id, item_name, assigned_date, due_date, returned_date, status, fine_amount
    FROM sports_assignments 
    WHERE reg_number = ?
    ORDER BY assigned_date DESC
");
$stmt->execute([$reg_number]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Format dates for display
foreach ($items as &$item) {
    $item['assigned_date'] = date('d M Y', strtotime($item['assigned_date']));
    $item['due_date'] = date('d M Y', strtotime($item['due_date']));
    if ($item['returned_date']) {
        $item['returned_date'] = date('d M Y', strtotime($item['returned_date']));
    }
    $item['fine_amount'] = floatval($item['fine_amount']);
}

echo json_encode([
    'success' => true,
    'student_name' => $student['first_name'] . ' ' . $student['last_name'],
    'course' => $student['course'],
    'has_sports' => count($items) > 0,
    'items' => $items
]);
?>