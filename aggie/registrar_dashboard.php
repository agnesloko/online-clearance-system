<?php
session_start();

// Check if user is logged in and has registrar role (department_id = 6)
if (!isset($_SESSION['user_id']) || !isset($_SESSION['department_id']) || $_SESSION['department_id'] != 6) {
    header("Location: login.php");
    exit();
}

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

// Generate clearance badge for a student
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'issue_badge') {
        $reg_number = $_POST['reg_number'];
        $badge_number = 'GRAD-' . date('Y') . '-' . strtoupper(substr(uniqid(), -8));
        
        try {
            $pdo->beginTransaction();
            
            // Update clearance request with badge number
            $stmt = $pdo->prepare("
                UPDATE clearance_requests 
                SET status = 'completed', 
                    clearance_batch = ?,
                    current_department = NULL,
                    updated_at = NOW()
                WHERE reg_number = ? 
                AND (status = 'with_registrar' OR (
                    admissions_status = 'approved' 
                    AND academic_status = 'approved' 
                    AND finance_status = 'approved' 
                    AND library_status = 'approved' 
                    AND sports_status = 'approved' 
                    AND store_status = 'approved' 
                    AND hostel_status = 'approved'
                ))
            ");
            $stmt->execute([$badge_number, $reg_number]);
            
            if ($stmt->rowCount() > 0) {
                // Get student details for logging
                $stmt = $pdo->prepare("SELECT first_name, last_name, email FROM students WHERE reg_number = ?");
                $stmt->execute([$reg_number]);
                $student = $stmt->fetch(PDO::FETCH_ASSOC);
                
                $_SESSION['success'] = "Graduation badge issued for " . $student['first_name'] . " " . $student['last_name'] . " ($reg_number): $badge_number";
            } else {
                $_SESSION['error'] = "Failed to issue badge. Student not found or not ready for clearance.";
            }
            
            $pdo->commit();
        } catch(PDOException $e) {
            $pdo->rollBack();
            $_SESSION['error'] = "Database error: " . $e->getMessage();
        }
        
        header("Location: registrar_dashboard.php");
        exit();
    }
    
    if ($_POST['action'] === 'issue_bulk_badge') {
        $selected_students = json_decode($_POST['selected_students'], true) ?? [];
        
        if (empty($selected_students)) {
            $_SESSION['error'] = "No students selected for badge issuance.";
            header("Location: registrar_dashboard.php");
            exit();
        }
        
        $badge_prefix = 'GRAD-' . date('Y') . '-BULK-';
        $success_count = 0;
        $failed_count = 0;
        
        try {
            $pdo->beginTransaction();
            
            foreach ($selected_students as $reg_number) {
                $badge_number = $badge_prefix . strtoupper(substr(uniqid(), -6));
                $stmt = $pdo->prepare("
                    UPDATE clearance_requests 
                    SET status = 'completed', 
                        clearance_batch = ?,
                        current_department = NULL,
                        updated_at = NOW()
                    WHERE reg_number = ? 
                    AND (status = 'with_registrar' OR (
                        admissions_status = 'approved' 
                        AND academic_status = 'approved' 
                        AND finance_status = 'approved' 
                        AND library_status = 'approved' 
                        AND sports_status = 'approved' 
                        AND store_status = 'approved' 
                        AND hostel_status = 'approved'
                    ))
                ");
                $stmt->execute([$badge_number, $reg_number]);
                if ($stmt->rowCount() > 0) {
                    $success_count++;
                } else {
                    $failed_count++;
                }
            }
            
            $pdo->commit();
            
            $_SESSION['success'] = "Bulk badges issued for $success_count students. Failed: $failed_count";
        } catch(PDOException $e) {
            $pdo->rollBack();
            $_SESSION['error'] = "Database error: " . $e->getMessage();
        }
        
        header("Location: registrar_dashboard.php");
        exit();
    }
}

// Get all students ready for clearance (all departments approved)
// This query now includes students who have all departments approved regardless of status
$stmt = $pdo->prepare("
    SELECT cr.*, s.first_name, s.last_name, s.course, s.faculty, s.email, s.phone,
           f.fees_paid, f.fees_expected,
           (f.fees_expected - f.fees_paid + COALESCE(f.library_fine,0) + COALESCE(f.sports_fine,0) + COALESCE(f.store_fine,0) + COALESCE(f.hostel_fine,0)) as total_due,
           CASE 
               WHEN (f.fees_expected - f.fees_paid + COALESCE(f.library_fine,0) + COALESCE(f.sports_fine,0) + COALESCE(f.store_fine,0) + COALESCE(f.hostel_fine,0)) = 0 
               THEN 'Fully Paid' 
               ELSE 'Pending Payment' 
           END as payment_status_text
    FROM clearance_requests cr
    JOIN students s ON cr.reg_number = s.reg_number
    LEFT JOIN finance_table f ON s.reg_number = f.reg_number
    WHERE (cr.status = 'with_registrar' 
           OR (cr.admissions_status = 'approved' 
               AND cr.academic_status = 'approved' 
               AND cr.finance_status = 'approved' 
               AND cr.library_status = 'approved' 
               AND cr.sports_status = 'approved' 
               AND cr.store_status = 'approved' 
               AND cr.hostel_status = 'approved'))
      AND cr.status != 'completed'
    ORDER BY cr.initiated_at ASC
");
$stmt->execute();
$ready_students = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get recently issued badges
$stmt = $pdo->prepare("
    SELECT cr.*, s.first_name, s.last_name, s.course, s.email
    FROM clearance_requests cr
    JOIN students s ON cr.reg_number = s.reg_number
    WHERE cr.status = 'completed'
    ORDER BY cr.updated_at DESC
    LIMIT 20
");
$stmt->execute();
$completed_clearances = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$stmt = $pdo->prepare("
    SELECT 
        COUNT(CASE WHEN (status = 'with_registrar' OR (admissions_status = 'approved' AND academic_status = 'approved' AND finance_status = 'approved' AND library_status = 'approved' AND sports_status = 'approved' AND store_status = 'approved' AND hostel_status = 'approved')) AND status != 'completed' THEN 1 END) as ready_for_clearance,
        COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_clearances,
        COUNT(*) as total_requests
    FROM clearance_requests
");
$stmt->execute();
$stats = $stmt->fetch(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrar Dashboard | Campus Clearance System</title>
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
            --reg-purple: #9C27B0;
        }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, var(--light-blue) 0%, #FFFFFF 100%);
            min-height: 100vh;
        }
        .navbar {
            background: linear-gradient(135deg, var(--reg-purple), #6A1B9A);
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
        }
        .navbar-brand { font-weight: bold; font-size: 1.5rem; }
        .card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            margin-bottom: 20px;
        }
        .card-header {
            background: linear-gradient(135deg, var(--reg-purple), #6A1B9A);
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
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            transition: transform 0.3s;
        }
        .stat-card:hover { transform: translateY(-5px); }
        .stat-icon { font-size: 2.5rem; margin-bottom: 10px; }
        .stat-value { font-size: 2rem; font-weight: bold; }
        .stat-label { color: #666; font-size: 0.9rem; }
        .btn-action { padding: 5px 15px; border-radius: 20px; font-size: 12px; margin: 2px; }
        .badge-approved { background: var(--success-green); color: white; padding: 5px 12px; border-radius: 20px; }
        .badge-pending-payment { background: var(--warning-orange); color: white; padding: 5px 12px; border-radius: 20px; }
        .batch-number { font-family: monospace; font-size: 1rem; font-weight: bold; background: #f0f0f0; padding: 5px 10px; border-radius: 8px; display: inline-block; }
        .congrats-card {
            background: linear-gradient(135deg, #4CAF50, #2E7D32);
            color: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
        }
        footer {
            background: var(--dark-blue);
            color: white;
            padding: 20px 0;
            margin-top: 50px;
        }
        .batch-actions { display: flex; gap: 10px; margin-bottom: 20px; }
        .status-badge { display: inline-block; padding: 5px 12px; border-radius: 20px; font-size: 0.8rem; font-weight: bold; }
        .table-success-row { background-color: #d4edda; }
        @media (max-width: 768px) { .container { padding: 0 1rem; } }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark">
    <div class="container">
        <a class="navbar-brand" href="#"><i class="bi bi-file-text-fill"></i> Registrar's Office Dashboard</a>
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
            <div class="card text-white" style="background: linear-gradient(135deg, #9C27B0, #6A1B9A);">
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col-md-8">
                            <h2><i class="bi bi-person-badge"></i> Welcome, <?php echo htmlspecialchars($_SESSION['name']); ?>!</h2>
                            <p class="mb-0"><i class="bi bi-file-text"></i> Registrar's Office - Issue graduation badges to students</p>
                        </div>
                        <div class="col-md-4 text-end">
                            <p class="mb-0"><i class="bi bi-calendar"></i> Today: <?php echo date('F j, Y'); ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="row mb-4">
        <div class="col-md-4">
            <div class="stat-card">
                <div class="stat-icon"><i class="bi bi-clock-history" style="color: var(--reg-purple);"></i></div>
                <div class="stat-value"><?php echo $stats['ready_for_clearance'] ?? 0; ?></div>
                <div class="stat-label">Ready for Badge Issuance</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card">
                <div class="stat-icon"><i class="bi bi-trophy-fill" style="color: var(--success-green);"></i></div>
                <div class="stat-value"><?php echo $stats['completed_clearances'] ?? 0; ?></div>
                <div class="stat-label">Badges Issued</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card">
                <div class="stat-icon"><i class="bi bi-people-fill" style="color: var(--primary-blue);"></i></div>
                <div class="stat-value"><?php echo $stats['total_requests'] ?? 0; ?></div>
                <div class="stat-label">Total Clearance Requests</div>
            </div>
        </div>
    </div>
    
    <div class="congrats-card">
        <div class="row align-items-center">
            <div class="col-md-2 text-center">
                <i class="bi bi-trophy-fill" style="font-size: 4rem;"></i>
            </div>
            <div class="col-md-10">
                <h3><i class="bi bi-star-fill"></i> Graduation Badge Issuance <i class="bi bi-star-fill"></i></h3>
                <p class="mb-0">Students who have completed all clearance requirements are ready to receive their graduation badges. Issue badges to finalize their clearance.</p>
            </div>
        </div>
    </div>
    
    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show"><i class="bi bi-check-circle-fill"></i> <?php echo $_SESSION['success']; unset($_SESSION['success']); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show"><i class="bi bi-exclamation-triangle-fill"></i> <?php echo $_SESSION['error']; unset($_SESSION['error']); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>
    
    <div class="card">
        <div class="card-header">
            <i class="bi bi-award-fill"></i> Students Ready for Badge Issuance
            <span class="badge bg-warning ms-2"><?php echo count($ready_students); ?> Candidates</span>
        </div>
        <div class="card-body">
            <?php if(count($ready_students) > 0): ?>
                <div class="batch-actions">
                    <button class="btn btn-primary" onclick="selectAll()"><i class="bi bi-check-all"></i> Select All</button>
                    <button class="btn btn-danger" onclick="deselectAll()"><i class="bi bi-x-circle"></i> Deselect All</button>
                    <form method="POST" id="bulkBadgeForm" style="display: inline;">
                        <input type="hidden" name="action" value="issue_bulk_badge">
                        <input type="hidden" name="selected_students" id="selectedStudentsInput">
                        <button type="button" class="btn btn-success" onclick="submitBulkBadge()"><i class="bi bi-award"></i> Issue Bulk Badges</button>
                    </form>
                </div>
                
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th><input type="checkbox" id="selectAllCheckbox" onclick="toggleAll(this)"></th>
                                <th>Reg Number</th>
                                <th>Student Name</th>
                                <th>Course</th>
                                <th>Total Due</th>
                                <th>Status</th>
                                <th>Action</th>
                            </thead>
                            <tbody>
                                <?php foreach($ready_students as $student): ?>
                                <tr class="<?php echo $student['total_due'] <= 0 ? 'table-success-row' : ''; ?>">
                                    <td><input type="checkbox" class="student-checkbox" value="<?php echo $student['reg_number']; ?>"><?php echo $student['total_due'] <= 0 ? '' : ''; ?> </td>
                                    <td><strong><?php echo htmlspecialchars($student['reg_number']); ?></strong> </td>
                                    <td><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?> </td>
                                    <td><?php echo htmlspecialchars($student['course']); ?> </td>
                                    <td class="<?php echo $student['total_due'] > 0 ? 'text-danger' : 'text-success'; ?>">
                                        KES <?php echo number_format($student['total_due'] ?? 0); ?>
                                     </td>
                                    <td>
                                        <?php if($student['total_due'] > 0): ?>
                                            <span class="badge-pending-payment"><i class="bi bi-exclamation-triangle"></i> <?php echo $student['payment_status_text']; ?></span>
                                        <?php else: ?>
                                            <span class="badge-approved"><i class="bi bi-check-circle"></i> Fully Paid</span>
                                        <?php endif; ?>
                                     </td>
                                    <td>
                                        <?php if($student['total_due'] <= 0): ?>
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="action" value="issue_badge">
                                                <input type="hidden" name="reg_number" value="<?php echo $student['reg_number']; ?>">
                                                <button type="submit" class="btn btn-sm btn-success btn-action" onclick="return confirm('Issue graduation badge for <?php echo addslashes($student['first_name']); ?>?')">
                                                    <i class="bi bi-award"></i> Issue Badge
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <button class="btn btn-sm btn-secondary btn-action" disabled>
                                                <i class="bi bi-x-circle"></i> Payment Required
                                            </button>
                                        <?php endif; ?>
                                     </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                </div>
            <?php else: ?>
                <div class="text-center py-5">
                    <i class="bi bi-check-circle-fill" style="font-size: 48px; color: var(--success-green);"></i>
                    <p class="mt-3 text-muted">No students ready for badge issuance at the moment.</p>
                    <p class="text-muted">All departments must approve and payments must be cleared before a badge can be issued.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <div class="card mt-4">
        <div class="card-header">
            <i class="bi bi-award-fill"></i> Recently Issued Badges
        </div>
        <div class="card-body">
            <?php if(count($completed_clearances) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Reg Number</th>
                                <th>Student Name</th>
                                <th>Course</th>
                                <th>Badge Number</th>
                                <th>Issued Date</th>
                            </thead>
                            <tbody>
                                <?php foreach($completed_clearances as $completed): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($completed['reg_number']); ?></strong> </td>
                                    <td><?php echo htmlspecialchars($completed['first_name'] . ' ' . $completed['last_name']); ?> </td>
                                    <td><?php echo htmlspecialchars($completed['course']); ?> </td>
                                    <td><span class="batch-number"><i class="bi bi-award"></i> <?php echo htmlspecialchars($completed['clearance_batch']); ?></span> </td>
                                    <td><?php echo date('d M Y, H:i', strtotime($completed['updated_at'])); ?> </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                </div>
            <?php else: ?>
                <div class="text-center py-5">
                    <i class="bi bi-inbox" style="font-size: 48px; color: #ccc;"></i>
                    <p class="mt-3 text-muted">No badges issued yet.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<footer>
    <div class="container text-center">
        <p>&copy; 2024 Campus Clearance System. All rights reserved.</p>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    let selectedStudents = [];
    
    function toggleAll(source) {
        const checkboxes = document.querySelectorAll('.student-checkbox');
        checkboxes.forEach(checkbox => checkbox.checked = source.checked);
        updateSelectedStudents();
    }
    
    function selectAll() {
        const checkboxes = document.querySelectorAll('.student-checkbox');
        checkboxes.forEach(checkbox => checkbox.checked = true);
        updateSelectedStudents();
    }
    
    function deselectAll() {
        const checkboxes = document.querySelectorAll('.student-checkbox');
        checkboxes.forEach(checkbox => checkbox.checked = false);
        updateSelectedStudents();
    }
    
    function updateSelectedStudents() {
        const checkboxes = document.querySelectorAll('.student-checkbox:checked');
        selectedStudents = Array.from(checkboxes).map(cb => cb.value);
        document.getElementById('selectedStudentsInput').value = JSON.stringify(selectedStudents);
    }
    
    function submitBulkBadge() {
        updateSelectedStudents();
        if (selectedStudents.length === 0) {
            alert('Please select at least one student.');
            return;
        }
        if (confirm(`Issue graduation badges for ${selectedStudents.length} student(s)?`)) {
            document.getElementById('bulkBadgeForm').submit();
        }
    }
    
    document.querySelectorAll('.student-checkbox').forEach(checkbox => {
        checkbox.addEventListener('change', updateSelectedStudents);
    });
    
    setTimeout(function() { location.reload(); }, 30000);
</script>
</body>
</html>