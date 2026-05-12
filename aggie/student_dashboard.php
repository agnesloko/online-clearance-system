<?php
session_start();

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

// Check if user is logged in
if (!isset($_SESSION['reg_number']) && !isset($_GET['reg_number'])) {
    header("Location: login.php");
    exit();
}

$reg_number = isset($_SESSION['reg_number']) ? $_SESSION['reg_number'] : $_GET['reg_number'];

// Handle clearance initiation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'initiate_clearance') {
        try {
            $stmt = $pdo->prepare("SELECT id, status FROM clearance_requests WHERE reg_number = ?");
            $stmt->execute([$reg_number]);
            $existing = $stmt->fetch();
            
            if ($existing) {
                echo json_encode(['success' => false, 'message' => 'Clearance already initiated. Current status: ' . $existing['status']]);
                exit();
            }
            
            $stmt = $pdo->prepare("
                INSERT INTO clearance_requests 
                (reg_number, status, current_department, admissions_status, academic_status, finance_status, 
                 library_status, sports_status, store_status, hostel_status, payment_status, initiated_at) 
                VALUES (?, 'with_admissions', 'admissions', 'pending', 'pending', 'pending', 
                        'pending', 'pending', 'pending', 'pending', 'pending', NOW())
            ");
            $stmt->execute([$reg_number]);
            
            echo json_encode(['success' => true, 'message' => 'Clearance initiated successfully! Your request has been sent to Admissions Office.']);
            exit();
            
        } catch(PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
            exit();
        }
    }
    
    // Handle payment confirmation
    if ($_POST['action'] === 'confirm_payment') {
        $amount_paid = floatval($_POST['amount_paid']);
        $payment_reference = $_POST['payment_reference'];
        
        try {
            $pdo->beginTransaction();
            
            // Get current finance details
            $stmt = $pdo->prepare("
                SELECT f.*, cr.finance_status, cr.payment_status 
                FROM finance_table f
                JOIN clearance_requests cr ON f.reg_number = cr.reg_number
                WHERE f.reg_number = ?
            ");
            $stmt->execute([$reg_number]);
            $finance = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($finance) {
                $fees_expected = $finance['fees_expected'];
                $fees_paid = $finance['fees_paid'];
                $library_fine = $finance['library_fine'] ?? 0;
                $sports_fine = $finance['sports_fine'] ?? 0;
                $store_fine = $finance['store_fine'] ?? 0;
                $hostel_fine = $finance['hostel_fine'] ?? 0;
                
                $fees_balance = $fees_expected - $fees_paid;
                $total_fines = $library_fine + $sports_fine + $store_fine + $hostel_fine;
                $total_due = $fees_balance + $total_fines;
                
                $remaining_amount = $amount_paid;
                $fines_paid = 0;
                $fees_paid_amount = 0;
                
                if ($total_fines > 0 && $remaining_amount > 0) {
                    $fines_paid = min($remaining_amount, $total_fines);
                    $remaining_amount -= $fines_paid;
                    
                    if ($library_fine > 0) {
                        $library_paid = min($fines_paid, $library_fine);
                        $new_library_fine = $library_fine - $library_paid;
                        $stmt = $pdo->prepare("UPDATE finance_table SET library_fine = ? WHERE reg_number = ?");
                        $stmt->execute([max(0, $new_library_fine), $reg_number]);
                        $fines_paid -= $library_paid;
                    }
                    
                    if ($sports_fine > 0 && $fines_paid > 0) {
                        $sports_paid = min($fines_paid, $sports_fine);
                        $new_sports_fine = $sports_fine - $sports_paid;
                        $stmt = $pdo->prepare("UPDATE finance_table SET sports_fine = ? WHERE reg_number = ?");
                        $stmt->execute([max(0, $new_sports_fine), $reg_number]);
                        $fines_paid -= $sports_paid;
                    }
                    
                    if ($store_fine > 0 && $fines_paid > 0) {
                        $store_paid = min($fines_paid, $store_fine);
                        $new_store_fine = $store_fine - $store_paid;
                        $stmt = $pdo->prepare("UPDATE finance_table SET store_fine = ? WHERE reg_number = ?");
                        $stmt->execute([max(0, $new_store_fine), $reg_number]);
                        $fines_paid -= $store_paid;
                    }
                    
                    if ($hostel_fine > 0 && $fines_paid > 0) {
                        $hostel_paid = min($fines_paid, $hostel_fine);
                        $new_hostel_fine = $hostel_fine - $hostel_paid;
                        $stmt = $pdo->prepare("UPDATE finance_table SET hostel_fine = ? WHERE reg_number = ?");
                        $stmt->execute([max(0, $new_hostel_fine), $reg_number]);
                        $fines_paid -= $hostel_paid;
                    }
                    
                    $fines_paid = $amount_paid - $remaining_amount;
                }
                
                if ($remaining_amount > 0) {
                    $fees_paid_amount = min($remaining_amount, $fees_balance);
                    $new_fees_paid = $fees_paid + $fees_paid_amount;
                    $stmt = $pdo->prepare("UPDATE finance_table SET fees_paid = ? WHERE reg_number = ?");
                    $stmt->execute([$new_fees_paid, $reg_number]);
                }
                
                $stmt = $pdo->prepare("
                    SELECT fees_expected, fees_paid, library_fine, sports_fine, store_fine, hostel_fine 
                    FROM finance_table WHERE reg_number = ?
                ");
                $stmt->execute([$reg_number]);
                $final = $stmt->fetch(PDO::FETCH_ASSOC);
                
                $final_fees_balance = $final['fees_expected'] - $final['fees_paid'];
                $final_total_fines = ($final['library_fine'] ?? 0) + ($final['sports_fine'] ?? 0) + 
                                     ($final['store_fine'] ?? 0) + ($final['hostel_fine'] ?? 0);
                $final_total_due = $final_fees_balance + $final_total_fines;
                
                if ($final_total_due <= 0) {
                    $stmt = $pdo->prepare("
                        UPDATE clearance_requests 
                        SET finance_status = 'approved',
                            payment_status = 'paid',
                            payment_amount = COALESCE(payment_amount, 0) + ?,
                            payment_date = NOW(),
                            student_notified = TRUE,
                            finance_remarks = CONCAT('Payment of KES ', ?, ' confirmed. Reference: ', ?),
                            status = 'completed',
                            current_department = 'registrar',
                            updated_at = NOW()
                        WHERE reg_number = ?
                    ");
                    $stmt->execute([$amount_paid, $amount_paid, $payment_reference, $reg_number]);
                    
                    $_SESSION['success'] = "Payment of KES " . number_format($amount_paid) . " confirmed! All dues cleared! Forwarded to Registrar.";
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE clearance_requests 
                        SET payment_status = 'partial',
                            payment_amount = COALESCE(payment_amount, 0) + ?,
                            payment_date = NOW(),
                            student_notified = TRUE,
                            finance_remarks = CONCAT('Partial payment of KES ', ?, ' received. Reference: ', ?),
                            updated_at = NOW()
                        WHERE reg_number = ?
                    ");
                    $stmt->execute([$amount_paid, $amount_paid, $payment_reference, $reg_number]);
                    
                    $_SESSION['warning'] = "Partial payment of KES " . number_format($amount_paid) . " received. Remaining: KES " . number_format($final_total_due);
                }
            }
            
            $pdo->commit();
            
        } catch(PDOException $e) {
            $pdo->rollBack();
            $_SESSION['error'] = "Payment error: " . $e->getMessage();
        }
        
        header("Location: student_dashboard.php");
        exit();
    }
}

// Fetch student data
function getStudentInfo($pdo, $reg_number) {
    $stmt = $pdo->prepare("SELECT * FROM students WHERE reg_number = ?");
    $stmt->execute([$reg_number]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function getFinanceDetails($pdo, $reg_number) {
    $stmt = $pdo->prepare("SELECT * FROM finance_table WHERE reg_number = ?");
    $stmt->execute([$reg_number]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function getAcademicProgress($pdo, $reg_number, $course) {
    if (strpos($course, 'Computer Science') !== false || strpos($course, 'Information Technology') !== false) {
        $grade_table = 'science_grades';
        $course_code = (strpos($course, 'Computer Science') !== false) ? 'CS' : 'BIT';
    } else {
        $grade_table = 'education_grades';
        $course_code = (strpos($course, 'Education Science') !== false) ? 'EDS' : 'EDA';
    }
    
    $stmt = $pdo->prepare("SHOW TABLES LIKE '$grade_table'");
    $stmt->execute();
    if ($stmt->rowCount() == 0) {
        return ['total_units' => 48, 'completed_units' => 0, 'failed_units' => [], 'completion_percentage' => 0, 'has_incomplete_units' => false];
    }
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM academic_units WHERE course_code = ?");
    $stmt->execute([$course_code]);
    $total = $stmt->fetch(PDO::FETCH_ASSOC);
    $total_units = $total ? $total['total'] : 48;
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as completed FROM $grade_table WHERE reg_number = ? AND grade IN ('A', 'B', 'C', 'D')");
    $stmt->execute([$reg_number]);
    $completed = $stmt->fetch(PDO::FETCH_ASSOC);
    $completed_units = $completed ? $completed['completed'] : 0;
    
    $stmt = $pdo->prepare("SELECT unit_code, unit_name, score, grade, year, semester FROM $grade_table WHERE reg_number = ? AND grade = 'F' ORDER BY year, semester");
    $stmt->execute([$reg_number]);
    $failed_units = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    return [
        'total_units' => $total_units,
        'completed_units' => $completed_units,
        'failed_units' => $failed_units,
        'completion_percentage' => ($total_units > 0) ? round(($completed_units / $total_units) * 100) : 0,
        'has_incomplete_units' => count($failed_units) > 0
    ];
}

function getClearanceStatus($pdo, $reg_number) {
    $stmt = $pdo->prepare("SELECT * FROM clearance_requests WHERE reg_number = ? ORDER BY initiated_at DESC LIMIT 1");
    $stmt->execute([$reg_number]);
    $clearance = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$clearance) {
        return ['status' => 'not_initiated', 'message' => 'Clearance not yet initiated'];
    }
    return $clearance;
}

function getDepartmentStatuses($pdo, $reg_number) {
    $statuses = ['admissions' => 'pending', 'academic' => 'pending', 'finance' => 'pending', 
                 'library' => 'pending', 'sports' => 'pending', 'store' => 'pending', 'hostel' => 'pending'];
    
    $stmt = $pdo->prepare("SELECT * FROM clearance_requests WHERE reg_number = ? ORDER BY initiated_at DESC LIMIT 1");
    $stmt->execute([$reg_number]);
    $clearance = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($clearance) {
        $statuses['admissions'] = $clearance['admissions_status'] ?? 'pending';
        $statuses['academic'] = $clearance['academic_status'] ?? 'pending';
        $statuses['finance'] = $clearance['finance_status'] ?? 'pending';
        $statuses['library'] = $clearance['library_status'] ?? 'pending';
        $statuses['sports'] = $clearance['sports_status'] ?? 'pending';
        $statuses['store'] = $clearance['store_status'] ?? 'pending';
        $statuses['hostel'] = $clearance['hostel_status'] ?? 'pending';
    }
    return $statuses;
}

$student = getStudentInfo($pdo, $reg_number);
if (!$student) {
    die("<div class='alert alert-danger'>Student not found with registration number: $reg_number</div>");
}

$finance = getFinanceDetails($pdo, $reg_number);
$academic = getAcademicProgress($pdo, $reg_number, $student['course']);
$clearance = getClearanceStatus($pdo, $reg_number);
$department_statuses = getDepartmentStatuses($pdo, $reg_number);

// Calculate financial status
$total_fees_expected = $finance ? $finance['fees_expected'] : 0;
$total_fees_paid = $finance ? $finance['fees_paid'] : 0;
$library_fine = $finance ? ($finance['library_fine'] ?? 0) : 0;
$sports_fine = $finance ? ($finance['sports_fine'] ?? 0) : 0;
$store_fine = $finance ? ($finance['store_fine'] ?? 0) : 0;
$hostel_fine = $finance ? ($finance['hostel_fine'] ?? 0) : 0;
$total_fines = $library_fine + $sports_fine + $store_fine + $hostel_fine;
$fees_balance = $total_fees_expected - $total_fees_paid;
$total_due = $fees_balance + $total_fines;

$fees_status = ($fees_balance <= 0) ? 'Fully Paid ✓' : 'Balance: KES ' . number_format($fees_balance);
$fines_status = ($total_fines <= 0) ? 'All Cleared ✓' : 'Pending: KES ' . number_format($total_fines);
$overall_status = ($total_due <= 0) ? 'All Paid ✓' : 'Due: KES ' . number_format($total_due);

function getClearanceProgress($clearance, $department_statuses) {
    if ($clearance['status'] === 'completed') return 100;
    if ($clearance['status'] === 'not_initiated') return 0;
    $completed = 0;
    foreach (['admissions', 'academic', 'finance', 'library', 'sports', 'store', 'hostel'] as $dept) {
        if (isset($department_statuses[$dept]) && $department_statuses[$dept] === 'approved') $completed++;
    }
    return round(($completed / 7) * 100);
}
$progress_percentage = getClearanceProgress($clearance, $department_statuses);

// Generate badge number
$badge_number = $clearance['clearance_batch'] ?? 'GRAD-2026-' . strtoupper(substr($reg_number, -8));

// Safe access to clearance array keys with null coalescing
$clearance_finance_status = $clearance['finance_status'] ?? null;
$clearance_finance_remarks = $clearance['finance_remarks'] ?? '';
$clearance_status = $clearance['status'] ?? 'not_initiated';
$clearance_current_department = $clearance['current_department'] ?? 'admissions';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Clearance Dashboard | Campus Clearance System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root {
            --primary-blue: #1976D2;
            --secondary-blue: #2196F3;
            --light-blue: #E3F2FD;
            --dark-blue: #0D47A1;
            --accent-blue: #64B5F6;
            --success-green: #4CAF50;
            --warning-orange: #FF9800;
            --danger-red: #F44336;
        }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, var(--light-blue) 0%, #FFFFFF 100%);
            min-height: 100vh;
        }
        .navbar {
            background: linear-gradient(135deg, var(--primary-blue), var(--dark-blue));
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
        }
        .navbar-brand { font-weight: bold; font-size: 1.5rem; }
        .card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            transition: transform 0.3s, box-shadow 0.3s;
            margin-bottom: 20px;
        }
        .card:hover { transform: translateY(-5px); box-shadow: 0 8px 25px rgba(0,0,0,0.15); }
        .card-header {
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            color: white;
            border-radius: 15px 15px 0 0 !important;
            padding: 15px 20px;
            font-weight: bold;
            border: none;
        }
        .card-header i { margin-right: 10px; }
        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            text-align: center;
            transition: all 0.3s;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
        }
        .stat-card:hover { transform: translateY(-5px); }
        .stat-icon { font-size: 2.5rem; color: var(--primary-blue); margin-bottom: 10px; }
        .stat-value { font-size: 2rem; font-weight: bold; color: var(--dark-blue); }
        .stat-label { color: #666; font-size: 0.9rem; }
        .progress-custom { height: 10px; border-radius: 10px; background-color: #e0e0e0; }
        .progress-custom .progress-bar { background: linear-gradient(90deg, var(--primary-blue), var(--accent-blue)); border-radius: 10px; }
        .btn-clearance {
            background: linear-gradient(135deg, var(--primary-blue), var(--dark-blue));
            color: white;
            border: none;
            padding: 12px 30px;
            border-radius: 25px;
            font-weight: bold;
            transition: all 0.3s;
            cursor: pointer;
        }
        .btn-payment {
            background: linear-gradient(135deg, #28a745, #20c997);
            color: white;
            border: none;
            padding: 12px 30px;
            border-radius: 25px;
            font-weight: bold;
            transition: all 0.3s;
            cursor: pointer;
        }
        .dept-status { display: flex; align-items: center; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid #eee; }
        .dept-name i { width: 30px; color: var(--primary-blue); }
        .badge-custom { padding: 5px 12px; border-radius: 20px; font-size: 0.8rem; font-weight: bold; }
        .badge-approved { background: var(--success-green); color: white; }
        .badge-pending { background: var(--warning-orange); color: white; }
        .badge-rejected { background: var(--danger-red); color: white; }
        .batch-number { font-family: monospace; font-size: 1.2rem; font-weight: bold; background: #f0f0f0; padding: 5px 10px; border-radius: 8px; display: inline-block; }
        .feedback-box { background: #fff3cd; border-left: 4px solid #ffc107; padding: 15px; border-radius: 10px; margin-bottom: 20px; }
        .badge-card { background: linear-gradient(135deg, #ffd89b, #c7e9fb); border-radius: 15px; padding: 20px; text-align: center; }
        footer { background: var(--dark-blue); color: white; padding: 20px 0; margin-top: 50px; }
        .fine-item { display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid #f0f0f0; }
        .fine-item:last-child { border-bottom: none; }
        .toast-notification { position: fixed; top: 20px; right: 20px; z-index: 9999; }
        @media (max-width: 768px) { .container { padding: 0 1rem; } }
        
        .seku-logo-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 80px;
            height: 80px;
            margin-bottom: 15px;
        }
        .seku-logo-icon img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark">
    <div class="container">
        <a class="navbar-brand" href="#"><i class="bi bi-mortarboard"></i> Campus Clearance System</a>
        <div class="collapse navbar-collapse">
            <ul class="navbar-nav ms-auto">
                <li class="nav-item"><a class="nav-link active" href="#"><i class="bi bi-speedometer2"></i> Dashboard</a></li>
                <li class="nav-item"><a class="nav-link" href="logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a></li>
            </ul>
        </div>
    </div>
</nav>

<div class="container mt-4">
    <div class="row mb-4">
        <div class="col-12">
            <div class="card text-white" style="background: linear-gradient(135deg, #1976D2, #0D47A1);">
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col-md-8">
                            <h2><i class="bi bi-person-circle"></i> Welcome, <?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?>!</h2>
                            <p class="mb-0"><i class="bi bi-mortarboard"></i> <?php echo htmlspecialchars($student['course']); ?> | <?php echo htmlspecialchars($student['faculty']); ?></p>
                            <p><i class="bi bi-envelope"></i> <?php echo htmlspecialchars($student['email']); ?> | <i class="bi bi-telephone"></i> <?php echo htmlspecialchars($student['phone']); ?></p>
                        </div>
                        <div class="col-md-4 text-end">
                            <h4>Reg: <?php echo htmlspecialchars($student['reg_number']); ?></h4>
                            <p class="mb-0">Year <?php echo $student['year_of_study']; ?> Student</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Fixed: Check if clearance exists before accessing finance_status -->
    <?php if ($clearance_status !== 'not_initiated' && $clearance_finance_status === 'rejected' && !empty($clearance_finance_remarks)): ?>
        <div class="feedback-box">
            <i class="bi bi-exclamation-triangle-fill text-warning"></i>
            <strong>Finance Department Feedback:</strong>
            <p class="mb-0 mt-2"><?php echo htmlspecialchars($clearance_finance_remarks); ?></p>
            <hr>
            <p class="mb-0 small">Please make the required payment to continue with clearance.</p>
        </div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show"><i class="bi bi-check-circle-fill"></i> <?php echo $_SESSION['success']; unset($_SESSION['success']); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['warning'])): ?>
        <div class="alert alert-warning alert-dismissible fade show"><i class="bi bi-exclamation-triangle-fill"></i> <?php echo $_SESSION['warning']; unset($_SESSION['warning']); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show"><i class="bi bi-exclamation-triangle-fill"></i> <?php echo $_SESSION['error']; unset($_SESSION['error']); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>
    
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-icon"><i class="bi bi-calculator"></i></div>
                <div class="stat-value"><?php echo $academic['completed_units']; ?>/<?php echo $academic['total_units']; ?></div>
                <div class="stat-label">Units Completed</div>
                <div class="progress-custom mt-2"><div class="progress-bar" style="width: <?php echo $academic['completion_percentage']; ?>%"></div></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-icon"><i class="bi bi-currency-dollar"></i></div>
                <div class="stat-value">KES <?php echo number_format($total_fees_paid); ?></div>
                <div class="stat-label">Fees Paid</div>
                <small class="text-muted">Expected: KES <?php echo number_format($total_fees_expected); ?></small>
                <div class="mt-1"><small class="<?php echo $fees_balance > 0 ? 'text-danger' : 'text-success'; ?>"><?php echo $fees_status; ?></small></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-icon"><i class="bi bi-exclamation-triangle"></i></div>
                <div class="stat-value">KES <?php echo number_format($total_fines); ?></div>
                <div class="stat-label">Total Fines</div>
                <small class="text-muted"><?php echo $fines_status; ?></small>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-icon"><i class="bi bi-credit-card"></i></div>
                <div class="stat-value">KES <?php echo number_format($total_due); ?></div>
                <div class="stat-label">Total Due</div>
                <small class="<?php echo $total_due > 0 ? 'text-danger' : 'text-success'; ?>"><?php echo $overall_status; ?></small>
            </div>
        </div>
    </div>
    
    <div class="row">
        <div class="col-md-7">
            <div class="card">
                <div class="card-header"><i class="bi bi-journal-bookmark-fill"></i> Academic Status</div>
                <div class="card-body">
                    <?php if($academic['has_incomplete_units']): ?>
                        <div class="alert alert-danger"><i class="bi bi-exclamation-octagon"></i> <strong>IMPORTANT:</strong> You have <?php echo count($academic['failed_units']); ?> incomplete unit(s). Clearance cannot proceed until all units are completed.</div>
                        <h6>Failed/Pending Units:</h6>
                        <ul><?php foreach($academic['failed_units'] as $unit): ?><li class="text-danger"><strong><?php echo htmlspecialchars($unit['unit_code']); ?></strong> - <?php echo htmlspecialchars($unit['unit_name']); ?> (Year <?php echo $unit['year']; ?>, Semester <?php echo $unit['semester']; ?>) - Score: <?php echo $unit['score']; ?>% | Grade: F</li><?php endforeach; ?></ul>
                    <?php else: ?>
                        <div class="alert alert-success"><i class="bi bi-check-circle-fill"></i> <strong>Excellent!</strong> All units completed successfully. You are eligible for clearance.</div>
                        <div class="progress-custom"><div class="progress-bar" style="width: 100%"></div></div>
                        <p class="mt-3 text-center">🎓 100% Academic Requirements Met</p>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="card mt-4">
                <div class="card-header"><i class="bi bi-check2-square"></i> Department Clearance Status</div>
                <div class="card-body">
                    <div class="dept-status"><div class="dept-name"><i class="bi bi-building"></i> Admissions Office</div><span class="badge-custom <?php echo $department_statuses['admissions'] === 'approved' ? 'badge-approved' : 'badge-pending'; ?>"><?php echo $department_statuses['admissions'] === 'approved' ? '✓ Cleared' : '⏳ Pending'; ?></span></div>
                    <div class="dept-status"><div class="dept-name"><i class="bi bi-journal-bookmark"></i> Academic Department</div><span class="badge-custom <?php echo $department_statuses['academic'] === 'approved' ? 'badge-approved' : 'badge-pending'; ?>"><?php echo $department_statuses['academic'] === 'approved' ? '✓ Cleared' : '⏳ Pending'; ?></span></div>
                    <div class="dept-status"><div class="dept-name"><i class="bi bi-calculator"></i> Finance Department</div><span class="badge-custom <?php echo $department_statuses['finance'] === 'approved' ? 'badge-approved' : ($department_statuses['finance'] === 'rejected' ? 'badge-rejected' : 'badge-pending'); ?>"><?php echo $department_statuses['finance'] === 'approved' ? '✓ Cleared' : ($department_statuses['finance'] === 'rejected' ? '✗ Payment Required' : '⏳ Pending'); ?></span></div>
                    <div class="dept-status"><div class="dept-name"><i class="bi bi-book"></i> Library</div><span class="badge-custom <?php echo $department_statuses['library'] === 'approved' ? 'badge-approved' : 'badge-pending'; ?>"><?php echo $department_statuses['library'] === 'approved' ? '✓ Cleared' : '⏳ Pending'; ?></span></div>
                    <div class="dept-status"><div class="dept-name"><i class="bi bi-trophy"></i> Sports Department</div><span class="badge-custom <?php echo $department_statuses['sports'] === 'approved' ? 'badge-approved' : 'badge-pending'; ?>"><?php echo $department_statuses['sports'] === 'approved' ? '✓ Cleared' : '⏳ Pending'; ?></span></div>
                    <div class="dept-status"><div class="dept-name"><i class="bi bi-shop"></i> Store</div><span class="badge-custom <?php echo $department_statuses['store'] === 'approved' ? 'badge-approved' : 'badge-pending'; ?>"><?php echo $department_statuses['store'] === 'approved' ? '✓ Cleared' : '⏳ Pending'; ?></span></div>
                    <div class="dept-status"><div class="dept-name"><i class="bi bi-building"></i> Accommodation</div><span class="badge-custom <?php echo $department_statuses['hostel'] === 'approved' ? 'badge-approved' : 'badge-pending'; ?>"><?php echo $department_statuses['hostel'] === 'approved' ? '✓ Cleared' : '⏳ Pending'; ?></span></div>
                </div>
            </div>
        </div>
        
        <div class="col-md-5">
            <div class="card">
                <div class="card-header"><i class="bi bi-send-check"></i> Clearance Process</div>
                <div class="card-body text-center">
                    <?php if($clearance_status === 'completed'): ?>
                        <div class="badge-card">
                            <div class="seku-logo-icon">
                                <img src="sekulogo.jpeg" alt="SEKU Logo" onerror="this.src='data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 100 100%27%3E%3Ccircle cx=%2750%27 cy=%2750%27 r=%2746%27 fill=%27%23FFD966%27 stroke=%27%23C5A028%27 stroke-width=%272%27/%3E%3Ctext x=%2750%27 y=%2760%27 font-size=%2714%27 text-anchor=%27middle%27 fill=%27%230D47A1%27 font-weight=%27bold%27%3ESEKU%3C/text%3E%3C/svg%3E'">
                            </div>
                            <h3 class="mt-2 text-dark">Clearance Certificate</h3>
                            <p class="text-dark">Your official clearance certificate is ready for download.</p>
                            <div class="bg-white p-3 rounded mt-3">
                                <i class="bi bi-trophy-fill" style="font-size: 2rem; color: #ffc107;"></i>
                                <h5 class="mt-2">Graduation Badge</h5>
                                <p class="mb-0">Your clearance badge number:</p>
                                <h4 class="batch-number mt-2"><?php echo $badge_number; ?></h4>
                                <p class="text-muted small mt-3">Present this badge when collecting your certificate</p>
                            </div>
                            <button class="btn-clearance mt-3" id="downloadCertificateBtn" style="background: linear-gradient(135deg, #28a745, #20c997);"><i class="bi bi-download"></i> DOWNLOAD CLEARANCE CERTIFICATE</button>
                        </div>
                    <?php elseif($clearance_status === 'not_initiated'): ?>
                        <?php if($academic['has_incomplete_units']): ?>
                            <div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i> <strong>Cannot Initiate Clearance</strong><br>Please complete all pending units first.</div>
                            <button class="btn-clearance" disabled><i class="bi bi-ban"></i> Clearance Not Available</button>
                        <?php else: ?>
                            <button class="btn-clearance" onclick="initiateClearance('<?php echo $reg_number; ?>')"><i class="bi bi-play-circle"></i> Initiate Clearance Process</button>
                            <p class="text-muted mt-3 small"><i class="bi bi-info-circle"></i> Your request will be sent to Admissions Office for verification</p>
                        <?php endif; ?>
                    <?php elseif($clearance_finance_status === 'rejected' && $total_due > 0): ?>
                        <div class="alert alert-warning"><i class="bi bi-currency-dollar"></i> <strong>Payment Required</strong><br><?php echo htmlspecialchars($clearance_finance_remarks); ?></div>
                        <button class="btn-payment" onclick="openPaymentModal(<?php echo $total_due; ?>, <?php echo $fees_balance; ?>, <?php echo $total_fines; ?>)"><i class="bi bi-credit-card"></i> Make Payment</button>
                    <?php elseif($clearance_status === 'with_registrar'): ?>
                        <div class="alert alert-success">
                            <i class="bi bi-hourglass-split"></i>
                            <strong>Awaiting Registrar Approval</strong><br>
                            All departments have approved your clearance. The Registrar will issue your graduation badge soon.
                        </div>
                        <div class="progress-custom mt-3"><div class="progress-bar" style="width: 100%"></div></div>
                        <p class="mt-2 text-muted small">All departments cleared - Waiting for badge issuance</p>
                    <?php else: ?>
                        <div class="alert alert-info"><i class="bi bi-hourglass-split"></i> <strong>Clearance in Progress</strong><br>Current Status: <strong><?php echo strtoupper(str_replace('_', ' ', $clearance_status)); ?></strong></div>
                        <div class="progress-custom mt-3"><div class="progress-bar" style="width: <?php echo $progress_percentage; ?>%"></div></div>
                        <p class="mt-2 text-muted small"><?php echo $progress_percentage; ?>% Complete</p>
                        <p class="mt-3 text-muted"><i class="bi bi-clock"></i> Your request is being processed by the <?php echo ucfirst($clearance_current_department); ?> department</p>
                    <?php endif; ?>
                </div>
            </div>
            
            <?php if($total_fines > 0 || $fees_balance > 0): ?>
            <div class="card mt-4">
                <div class="card-header"><i class="bi bi-receipt"></i> Payment Breakdown</div>
                <div class="card-body">
                    <div class="fine-item"><span><i class="bi bi-currency-dollar"></i> Fees Balance:</span><span class="<?php echo $fees_balance > 0 ? 'text-danger' : 'text-success'; ?>">KES <?php echo number_format($fees_balance); ?><?php if($fees_balance == 0): ?> <i class="bi bi-check-circle-fill"></i> Paid<?php endif; ?></span></div>
                    <div class="fine-item"><span><i class="bi bi-book"></i> Library Fine:</span><span class="<?php echo $library_fine > 0 ? 'text-danger' : 'text-success'; ?>">KES <?php echo number_format($library_fine); ?><?php if($library_fine == 0): ?> <i class="bi bi-check-circle-fill"></i> Cleared<?php endif; ?></span></div>
                    <div class="fine-item"><span><i class="bi bi-trophy"></i> Sports Fine:</span><span class="<?php echo $sports_fine > 0 ? 'text-danger' : 'text-success'; ?>">KES <?php echo number_format($sports_fine); ?><?php if($sports_fine == 0): ?> <i class="bi bi-check-circle-fill"></i> Cleared<?php endif; ?></span></div>
                    <div class="fine-item"><span><i class="bi bi-shop"></i> Store Fine:</span><span class="<?php echo $store_fine > 0 ? 'text-danger' : 'text-success'; ?>">KES <?php echo number_format($store_fine); ?><?php if($store_fine == 0): ?> <i class="bi bi-check-circle-fill"></i> Cleared<?php endif; ?></span></div>
                    <div class="fine-item"><span><i class="bi bi-building"></i> Hostel Fine:</span><span class="<?php echo $hostel_fine > 0 ? 'text-danger' : 'text-success'; ?>">KES <?php echo number_format($hostel_fine); ?><?php if($hostel_fine == 0): ?> <i class="bi bi-check-circle-fill"></i> Cleared<?php endif; ?></span></div>
                    <hr>
                    <div class="fine-item fw-bold"><span>Total Due:</span><span class="<?php echo $total_due > 0 ? 'text-danger' : 'text-success'; ?>">KES <?php echo number_format($total_due); ?><?php if($total_due == 0): ?> <i class="bi bi-check-circle-fill"></i> All Paid!<?php endif; ?></span></div>
                </div>
            </div>
            <?php endif; ?>
            
            <div class="card mt-4">
                <div class="card-header"><i class="bi bi-diagram-3"></i> Clearance Workflow</div>
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between">
                        <div class="text-center mb-2"><i class="bi bi-1-circle-fill text-primary"></i><div><small>Initiate</small></div></div>
                        <div class="text-center mb-2"><i class="bi bi-2-circle-fill <?php echo ($clearance_status != 'not_initiated') ? 'text-primary' : 'text-muted'; ?>"></i><div><small>Admissions</small></div></div>
                        <div class="text-center mb-2"><i class="bi bi-3-circle-fill <?php echo (in_array($clearance_status, ['with_academic'])) ? 'text-primary' : 'text-muted'; ?>"></i><div><small>Academic</small></div></div>
                        <div class="text-center mb-2"><i class="bi bi-4-circle-fill <?php echo (in_array($clearance_status, ['with_library', 'with_sports', 'with_store', 'with_hostel'])) ? 'text-primary' : 'text-muted'; ?>"></i><div><small>Depts</small></div></div>
                        <div class="text-center mb-2"><i class="bi bi-5-circle-fill <?php echo (in_array($clearance_status, ['with_finance'])) ? 'text-primary' : 'text-muted'; ?>"></i><div><small>Finance</small></div></div>
                        <div class="text-center mb-2"><i class="bi bi-6-circle-fill <?php echo ($clearance_status == 'completed' || $clearance_status == 'with_registrar') ? 'text-primary' : 'text-muted'; ?>"></i><div><small>Complete</small></div></div>
                    </div>
                    <hr><div class="text-center small text-muted"><i class="bi bi-arrow-right"></i> Admissions → Academic → Library → Sports → Store → Accommodation → Finance → Registrar</div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Payment Modal -->
<div class="modal fade" id="paymentModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #28a745, #20c997); color: white;">
                <h5 class="modal-title"><i class="bi bi-credit-card"></i> Make Payment</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
                <div class="modal-body">
                    <input type="hidden" name="action" value="confirm_payment">
                    <div class="alert alert-info">
                        <strong>Payment Breakdown:</strong><br>
                        Fees Balance: KES <span id="modalFeesBalance"></span><br>
                        Total Fines: KES <span id="modalTotalFines"></span><br>
                        <hr>
                        <strong>Total Amount Due: KES <span id="modalTotalDue"></span></strong>
                    </div>
                    <div class="mb-3"><label class="form-label">Amount to Pay (KES)</label><input type="number" name="amount_paid" id="amountPaid" class="form-control" required min="1" step="1"><small class="text-muted">Payment will be applied to fines first, then fees balance</small></div>
                    <div class="mb-3"><label class="form-label">Payment Reference / M-Pesa Code</label><input type="text" name="payment_reference" class="form-control" required placeholder="e.g., M-Pesa: QWERTY12345"></div>
                    <div class="alert alert-warning small"><i class="bi bi-info-circle"></i> After payment, fines will be cleared first, then remaining amount will go towards fees balance.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success">Submit Payment</button>
                </div>
            </form>
        </div>
    </div>
</div>

<footer><div class="container text-center"><p>&copy; 2024 Campus Clearance System. All rights reserved.</p></div></footer>

<div class="toast-notification" id="toastContainer"></div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function showToast(message, type = 'success') {
        const toastContainer = document.getElementById('toastContainer');
        const toast = document.createElement('div');
        toast.className = `toast align-items-center text-white bg-${type} border-0`;
        toast.setAttribute('role', 'alert');
        toast.innerHTML = `<div class="d-flex"><div class="toast-body">${message}</div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div>`;
        toastContainer.appendChild(toast);
        const bsToast = new bootstrap.Toast(toast);
        bsToast.show();
        toast.addEventListener('hidden.bs.toast', () => toast.remove());
    }
    
    async function initiateClearance(regNumber) {
        if (confirm('Are you sure you want to initiate the clearance process?\n\nYour request will be sent to Admissions Office for verification.')) {
            try {
                const formData = new FormData();
                formData.append('action', 'initiate_clearance');
                formData.append('reg_number', regNumber);
                const response = await fetch(window.location.href, { method: 'POST', body: formData });
                const result = await response.json();
                if (result.success) {
                    showToast(result.message, 'success');
                    setTimeout(() => window.location.reload(), 2000);
                } else {
                    showToast('Error: ' + result.message, 'danger');
                }
            } catch (error) {
                showToast('Error initiating clearance: ' + error.message, 'danger');
            }
        }
    }
    
    function openPaymentModal(totalDue, feesBalance, totalFines) {
        document.getElementById('modalTotalDue').innerText = totalDue.toLocaleString();
        document.getElementById('modalFeesBalance').innerText = feesBalance.toLocaleString();
        document.getElementById('modalTotalFines').innerText = totalFines.toLocaleString();
        document.getElementById('amountPaid').value = totalDue;
        document.getElementById('amountPaid').max = totalDue;
        new bootstrap.Modal(document.getElementById('paymentModal')).show();
    }
    
    // DOWNLOAD CERTIFICATE - Opens new window with certificate
    function downloadCertificate() {
        const studentName = '<?php echo strtoupper(htmlspecialchars($student['first_name'] . ' ' . $student['last_name'])); ?>';
        const regNumber = '<?php echo htmlspecialchars($student['reg_number']); ?>';
        const course = '<?php echo htmlspecialchars($student['course']); ?>';
        const faculty = '<?php echo htmlspecialchars($student['faculty']); ?>';
        const yearOfStudy = '<?php echo htmlspecialchars($student['year_of_study']); ?>';
        const badgeNumber = '<?php echo $badge_number; ?>';
        const issueDate = '<?php echo date("F j, Y"); ?>';
        
        var certWindow = window.open('', '_blank');
        if (!certWindow) {
            alert('Please allow popups for this website to download the certificate.');
            return;
        }
        
        certWindow.document.write('<!DOCTYPE html><html><head><meta charset="UTF-8"><title>SEKU Clearance Certificate</title><style>');
        certWindow.document.write('*{margin:0;padding:0;box-sizing:border-box}');
        certWindow.document.write('body{background:#e0eafc;font-family:"Georgia","Times New Roman",serif;display:flex;justify-content:center;align-items:center;min-height:100vh;padding:20px;margin:0}');
        certWindow.document.write('.certificate-wrapper{max-width:1000px;width:100%;margin:0 auto}');
        certWindow.document.write('.certificate{background:#FFFEF7;border:12px double #C5A028;border-radius:32px;box-shadow:0 30px 45px rgba(0,0,0,0.2);padding:20px 30px 30px;position:relative;page-break-after:avoid;page-break-inside:avoid}');
        certWindow.document.write('.certificate::before{content:"✧";font-size:28px;color:#C5A028;position:absolute;top:12px;left:25px;opacity:0.5}.certificate::after{content:"✧";font-size:28px;color:#C5A028;position:absolute;bottom:12px;right:25px;opacity:0.5;transform:rotate(180deg)}');
        certWindow.document.write('.logo-area{text-align:center;margin-bottom:5px}.logo-img{width:80px;height:80px;object-fit:contain;border-radius:50%}');
        certWindow.document.write('.uni-header{text-align:center;margin:5px 0 5px}.uni-name{font-size:26px;font-weight:800;color:#0D47A1;text-transform:uppercase;letter-spacing:2px}');
        certWindow.document.write('.uni-sub{font-size:12px;color:#5a626e;letter-spacing:1px;border-top:1px solid #e0c88b;display:inline-block;padding-top:3px}.cert-title{font-size:20px;font-weight:bold;color:#B8860B;text-transform:uppercase;letter-spacing:5px;margin-top:8px}');
        certWindow.document.write('.ornament{text-align:center;font-size:18px;color:#D4AF37;margin:5px 0 8px;letter-spacing:10px}.certify-text{text-align:center;font-size:16px;color:#2c3e4e;margin:3px 0}');
        certWindow.document.write('.student-name{text-align:center;font-size:36px;font-weight:800;color:#0D47A1;text-transform:uppercase;margin:10px 0;border-top:2px double #C5A028;border-bottom:2px double #C5A028;display:inline-block;padding:6px 18px}');
        certWindow.document.write('.cleared-badge{text-align:center;font-size:22px;font-weight:800;color:#800020;background:#FFF2E0;display:inline-block;padding:6px 24px;border-radius:50px;margin:8px auto;box-shadow:0 3px 10px rgba(0,0,0,0.1)}');
        certWindow.document.write('.details-card{background:linear-gradient(115deg,#F8F9FC,#F1F4FA);border-radius:24px;padding:12px 20px;margin:12px 0;border:1px solid rgba(197,160,40,0.3)}');
        certWindow.document.write('.detail-row{display:flex;justify-content:space-between;padding:8px 6px;border-bottom:1px dashed #cbd5e0;font-size:15px;flex-wrap:wrap}.detail-row:last-child{border-bottom:none}');
        certWindow.document.write('.detail-label{font-weight:700;color:#1e3a5f;background:#EFF6FF;padding:3px 10px;border-radius:40px;font-size:14px}.detail-value{font-weight:600;color:#0b2b42;background:white;padding:3px 12px;border-radius:40px;font-family:monospace;font-size:14px}');
        certWindow.document.write('.badge-container{text-align:center;margin:12px 0 10px}.gold-badge{background:radial-gradient(circle at 30% 20%,#F9E7B3,#D4AF37);display:inline-block;padding:12px 28px;border-radius:60px;box-shadow:0 8px 18px rgba(0,0,0,0.15)}');
        certWindow.document.write('.badge-label{font-size:12px;text-transform:uppercase;letter-spacing:2px;font-weight:bold;color:#2c3e2f}.badge-number{font-size:22px;font-weight:800;font-family:monospace;background:white;padding:4px 16px;border-radius:50px;margin-top:6px;display:inline-block;color:#0D47A1;border:1px solid #f1c40f}');
        certWindow.document.write('.footer-note{text-align:center;margin-top:20px;font-size:9px;color:#6c757d;border-top:1px solid #eee;padding-top:8px}.text-center{text-align:center}');
        certWindow.document.write('button.print-btn{background:linear-gradient(135deg,#1e5f3a,#0f3b23);border:none;color:white;font-weight:bold;padding:10px 24px;border-radius:50px;margin:18px auto 0;cursor:pointer;font-size:15px;display:block;width:fit-content}');
        certWindow.document.write('button.print-btn:hover{transform:scale(1.02)}');
        certWindow.document.write('@media print{body{background:white;padding:0;margin:0}button.print-btn{display:none}.certificate{box-shadow:none;page-break-after:avoid;page-break-inside:avoid;margin:0;padding:15px}.gold-badge,.details-card,.cleared-badge{print-color-adjust:exact}}');
        certWindow.document.write('</style></head><body><div class="certificate-wrapper"><div class="certificate">');
        
        certWindow.document.write('<div class="logo-area"><img src="sekulogo.jpeg" alt="SEKU Logo" class="logo-img" onerror="this.src=\'data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 100 100%27%3E%3Ccircle cx=%2750%27 cy=%2750%27 r=%2746%27 fill=%27%23FFD966%27 stroke=%27%23C5A028%27 stroke-width=%272%27/%3E%3Ctext x=%2750%27 y=%2760%27 font-size=%2714%27 text-anchor=%27middle%27 fill=%27%230D47A1%27 font-weight=%27bold%27%3ESEKU%3C/text%3E%3C/svg%3E\'"><div class="logo-text"></div></div>');
        
        certWindow.document.write('<div class="uni-header"><div class="uni-name">SOUTH EASTERN KENYA UNIVERSITY</div><div class="uni-sub">(SEKU) - Office of the Registrar</div><div class="cert-title">CLEARANCE CERTIFICATE</div></div>');
        certWindow.document.write('<div class="ornament">✧ ✦ ✧ ✦ ✧</div>');
        certWindow.document.write('<div class="certify-text">THIS IS TO CERTIFY THAT</div><div class="text-center"><div class="student-name">'+studentName+'</div></div>');
        certWindow.document.write('<div class="certify-text">has successfully completed all clearance requirements and is hereby</div><div class="text-center"><div class="cleared-badge">✨ CLEARED FOR GRADUATION ✨</div></div>');
        certWindow.document.write('<div class="details-card"><div class="detail-row"><span class="detail-label">📌 Registration Number</span><span class="detail-value">'+regNumber+'</span></div>');
        certWindow.document.write('<div class="detail-row"><span class="detail-label">📚 Course of Study</span><span class="detail-value">'+course+'</span></div>');
        certWindow.document.write('<div class="detail-row"><span class="detail-label">🏛️ Faculty</span><span class="detail-value">'+faculty+'</span></div>');
        certWindow.document.write('<div class="detail-row"><span class="detail-label">📖 Year of Study</span><span class="detail-value">'+yearOfStudy+'</span></div></div>');
        certWindow.document.write('<div class="badge-container"><div class="gold-badge"><div class="badge-label">🎓 GRADUATION BADGE NUMBER 🎓</div><div class="badge-number">'+badgeNumber+'</div><div style="font-size:9px;margin-top:5px;">present this badge when collecting certificate</div></div></div>');
        certWindow.document.write('<div class="footer-note"><span>✔ Digitally verifiable certificate | SEKU Clearance Portal</span><br><span>Issued: '+issueDate+'</span></div>');
        certWindow.document.write('</div><button class="print-btn" onclick="window.print();">🖨️ PRINT / SAVE AS PDF</button></div>');
        certWindow.document.write('<script>setTimeout(function(){window.print();},300);<\/script>');
        certWindow.document.write('</body></html>');
        certWindow.document.close();
        
        showToast('Certificate opened! Use Print > Save as PDF to download.', 'success');
    }
    
    const downloadBtn = document.getElementById('downloadCertificateBtn');
    if (downloadBtn) {
        downloadBtn.addEventListener('click', downloadCertificate);
    }
    
    document.getElementById('amountPaid')?.addEventListener('input', function() {
        const totalDue = parseInt(document.getElementById('modalTotalDue').innerText.replace(/,/g, ''));
        if (parseInt(this.value) > totalDue) this.value = totalDue;
        if (parseInt(this.value) < 0) this.value = 0;
    });
</script>
</body>
</html>