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
$stmt = $pdo->prepare("SELECT * FROM students WHERE reg_number = ?");
$stmt->execute([$reg_number]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    echo json_encode(['error' => 'Student not found']);
    exit();
}

// Determine course code and grade table
if (strpos($student['course'], 'Computer Science') !== false) {
    $course_code = 'CS';
    $grade_table = 'science_grades';
} elseif (strpos($student['course'], 'Information Technology') !== false) {
    $course_code = 'BIT';
    $grade_table = 'science_grades';
} elseif (strpos($student['course'], 'Education Science') !== false) {
    $course_code = 'EDS';
    $grade_table = 'education_grades';
} else {
    $course_code = 'EDA';
    $grade_table = 'education_grades';
}

// Get all grades for this student
$stmt = $pdo->prepare("
    SELECT * FROM $grade_table 
    WHERE reg_number = ? 
    ORDER BY year, semester, unit_code
");
$stmt->execute([$reg_number]);
$all_grades = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Separate passed and failed units
$passed_units = [];
$failed_units = [];
$grade_counts = ['A' => 0, 'B' => 0, 'C' => 0, 'D' => 0, 'F' => 0];

foreach ($all_grades as $grade) {
    if ($grade['grade'] == 'E') {
        $failed_units[] = $grade;
    } else {
        $passed_units[] = $grade;
    }
    $grade_counts[$grade['grade']]++;
}

$total_units = count($all_grades);
$grade_percentages = [
    'A' => $total_units > 0 ? round(($grade_counts['A'] / $total_units) * 100) : 0,
    'B' => $total_units > 0 ? round(($grade_counts['B'] / $total_units) * 100) : 0,
    'C' => $total_units > 0 ? round(($grade_counts['C'] / $total_units) * 100) : 0,
    'D' => $total_units > 0 ? round(($grade_counts['D'] / $total_units) * 100) : 0,
    'F' => $total_units > 0 ? round(($grade_counts['F'] / $total_units) * 100) : 0
];

echo json_encode([
    'reg_number' => $student['reg_number'],
    'student_name' => $student['first_name'] . ' ' . $student['last_name'],
    'email' => $student['email'],
    'phone' => $student['phone'],
    'course' => $student['course'],
    'faculty' => $student['faculty'],
    'passed_units' => $passed_units,
    'failed_units' => $failed_units,
    'grade_distribution' => $grade_percentages,
    'total_units' => $total_units,
    'passed_count' => count($passed_units),
    'failed_count' => count($failed_units),
    'has_failures' => count($failed_units) > 0
]);
?>