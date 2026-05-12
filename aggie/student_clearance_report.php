<?php
session_start();

// Check if registrar is logged in
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'registrar') {
    header("Location: login.php");
    exit();
}

// Database connection
$host = 'localhost';
$dbname = 'Clearance';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}

$student_id = $_GET['id'] ?? 0;

// Get student details
$stmt = $pdo->prepare("
    SELECT s.*, gl.clearance_date, gl.certificate_number
    FROM student s
    JOIN graduation_list gl ON s.student_id = gl.student_id
    WHERE s.student_id = ?
");
$stmt->execute([$student_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    header("Location: registrar_dashboard.php");
    exit();
}

// Get clearance stages
$stmt = $pdo->prepare("
    SELECT cs.*, u.full_name as cleared_by_name
    FROM clearance_stages cs
    LEFT JOIN users u ON cs.cleared_by = u.user_id
    WHERE cs.request_id = (SELECT request_id FROM clearance_requests WHERE student_id = ?)
    ORDER BY cs.stage_order
");
$stmt->execute([$student_id]);
$stages = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Clearance Report</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            padding: 20px;
            background: #f4f6f9;
        }
        .container {
            max-width: 1000px;
            margin: 0 auto;
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
        }
        .header {
            text-align: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid #e0e0e0;
        }
        .student-info {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 30px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        th {
            background: #f8f9fa;
            padding: 12px;
            text-align: left;
            border-bottom: 2px solid #e0e0e0;
        }
        td {
            padding: 10px;
            border-bottom: 1px solid #e0e0e0;
        }
        .badge {
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
        }
        .badge.approved {
            background: #d4edda;
            color: #155724;
        }
        .badge.pending {
            background: #fff3cd;
            color: #856404;
        }
        .print-btn {
            background: #6c5ce7;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            margin-top: 20px;
        }
        @media print {
            .print-btn {
                display: none;
            }
            body {
                background: white;
                padding: 0;
            }
            .container {
                box-shadow: none;
                padding: 0;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h2>UNIVERSITY CLEARANCE SYSTEM</h2>
            <h3>Student Clearance Report</h3>
        </div>

        <div class="student-info">
            <h3>Student Information</h3>
            <table>
                <tr><td width="200"><strong>Registration Number:</strong></td><td><?php echo $student['reg_no']; ?></td></tr>
                <tr><td><strong>Full Name:</strong></td><td><?php echo $student['first_name'] . ' ' . $student['last_name']; ?></td></tr>
                <tr><td><strong>Faculty:</strong></td><td><?php echo $student['faculty']; ?></td></tr>
                <tr><td><strong>Department:</strong></td><td><?php echo $student['department']; ?></td></tr>
                <tr><td><strong>Programme:</strong></td><td><?php echo $student['programme']; ?></td></tr>
                <tr><td><strong>Year of Admission:</strong></td><td><?php echo $student['year_of_admission']; ?></td></tr>
                <tr><td><strong>Clearance Date:</strong></td><td><?php echo date('d M Y', strtotime($student['clearance_date'])); ?></td></tr>
                <tr><td><strong>Certificate Number:</strong></td><td><?php echo $student['certificate_number']; ?></td></tr>
            </table>
        </div>

        <h3>Clearance Stages Status</h3>
        <table>
            <thead>
                <tr>
                    <th>Stage</th>
                    <th>Status</th>
                    <th>Cleared By</th>
                    <th>Cleared Date</th>
                    <th>Comments</th>
                </thead>
            <tbody>
                <?php foreach ($stages as $stage): 
                    $stage_names = [
                        'faculty_department' => 'Faculty Department',
                        'faculty_office' => 'Dean\'s Office',
                        'finance' => 'Finance',
                        'library' => 'Library',
                        'accommodation' => 'Accommodation',
                        'ict' => 'ICT',
                    
                        'sports' => 'Sports',
                        'academics' => 'Academics',
                        'dean_of_students' => 'Dean of Students',
                        'registrar' => 'Registrar'
                    ];
                ?>
                <tr>
                    <td><?php echo $stage_names[$stage['stage_name']] ?? $stage['stage_name']; ?></td>
                    <td><span class="badge <?php echo $stage['status']; ?>"><?php echo ucfirst($stage['status']); ?></span></td>
                    <td><?php echo $stage['cleared_by_name'] ?? '-'; ?></td>
                    <td><?php echo $stage['cleared_date'] ? date('d M Y', strtotime($stage['cleared_date'])) : '-'; ?></td>
                    <td><?php echo $stage['comments'] ?? '-'; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <button class="print-btn" onclick="window.print()">Print Report</button>
    </div>
</body>
</html>