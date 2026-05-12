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
    echo json_encode(['error' => 'Database connection failed']);
    exit();
}

$reg_number = $_GET['reg_number'] ?? '';

if (!$reg_number) {
    echo json_encode(['error' => 'Registration number required']);
    exit();
}

// Get student info
$stmt = $pdo->prepare("SELECT first_name, last_name FROM students WHERE reg_number = ?");
$stmt->execute([$reg_number]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    echo json_encode(['error' => 'Student not found']);
    exit();
}

// Get clearance status
$stmt = $pdo->prepare("
    SELECT admissions_status, academic_status, finance_status, 
           library_status, sports_status, store_status, hostel_status
    FROM clearance_requests 
    WHERE reg_number = ?
    ORDER BY initiated_at DESC 
    LIMIT 1
");
$stmt->execute([$reg_number]);
$clearance = $stmt->fetch(PDO::FETCH_ASSOC);

echo json_encode([
    'student_name' => $student['first_name'] . ' ' . $student['last_name'],
    'admissions' => $clearance['admissions_status'] ?? 'pending',
    'academic' => $clearance['academic_status'] ?? 'pending',
    'finance' => $clearance['finance_status'] ?? 'pending',
    'library' => $clearance['library_status'] ?? 'pending',
    'sports' => $clearance['sports_status'] ?? 'pending',
    'store' => $clearance['store_status'] ?? 'pending',
    'hostel' => $clearance['hostel_status'] ?? 'pending'
]);
?>