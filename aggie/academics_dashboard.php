<?php
session_start();

// Check if user is logged in and has academic role
if (!isset($_SESSION['user_id']) || !isset($_SESSION['department_id']) || $_SESSION['department_id'] != 1) {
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

// Handle academic review actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        $reg_number = $_POST['reg_number'];
        $remarks = $_POST['remarks'] ?? '';
        
        if ($_POST['action'] === 'approve') {
            // Approve - all units completed
            try {
                $stmt = $pdo->prepare("
                    UPDATE clearance_requests 
                    SET status = 'with_finance', 
                        current_department = 'finance',
                        academic_status = 'approved',
                        academic_remarks = ?,
                        updated_at = NOW()
                    WHERE reg_number = ? AND status = 'with_academic'
                ");
                $stmt->execute([$remarks, $reg_number]);
                
                if ($stmt->rowCount() > 0) {
                    $_SESSION['success'] = "Student $reg_number has been approved. Forwarded to Finance Department.";
                } else {
                    $_SESSION['error'] = "Failed to approve student. Clearance request not found.";
                }
            } catch(PDOException $e) {
                $_SESSION['error'] = "Database error: " . $e->getMessage();
            }
        } 
        elseif ($_POST['action'] === 'reject') {
            // Reject - has failing units
            try {
                $stmt = $pdo->prepare("
                    UPDATE clearance_requests 
                    SET status = 'pending_academic', 
                        current_department = NULL,
                        academic_status = 'rejected',
                        academic_remarks = ?,
                        updated_at = NOW()
                    WHERE reg_number = ? AND status = 'with_academic'
                ");
                $stmt->execute([$remarks, $reg_number]);
                
                if ($stmt->rowCount() > 0) {
                    $_SESSION['success'] = "Student $reg_number has been rejected. Student will be notified.";
                } else {
                    $_SESSION['error'] = "Failed to reject student.";
                }
            } catch(PDOException $e) {
                $_SESSION['error'] = "Database error: " . $e->getMessage();
            }
        }
        
        header("Location: academics_dashboard.php");
        exit();
    }
}

// Get all clearance requests with academic department
$stmt = $pdo->prepare("
    SELECT cr.*, s.first_name, s.last_name, s.course, s.faculty, s.email, s.phone, s.reg_number
    FROM clearance_requests cr
    JOIN students s ON cr.reg_number = s.reg_number
    WHERE cr.status = 'with_academic'
    ORDER BY cr.initiated_at DESC
");
$stmt->execute();
$pending_clearances = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$stmt = $pdo->prepare("
    SELECT 
        COUNT(CASE WHEN status = 'with_academic' THEN 1 END) as pending,
        COUNT(CASE WHEN status = 'with_finance' THEN 1 END) as approved,
        COUNT(CASE WHEN status = 'pending_academic' THEN 1 END) as rejected,
        COUNT(*) as total
    FROM clearance_requests
");
$stmt->execute();
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

// Get recently processed students
$stmt = $pdo->prepare("
    SELECT cr.*, s.first_name, s.last_name, s.course
    FROM clearance_requests cr
    JOIN students s ON cr.reg_number = s.reg_number
    WHERE cr.academic_status IN ('approved', 'rejected')
    ORDER BY cr.updated_at DESC
    LIMIT 10
");
$stmt->execute();
$recent_processed = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Academic Department Dashboard | Campus Clearance System</title>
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
        
        .navbar-brand {
            font-weight: bold;
            font-size: 1.5rem;
        }
        
        .card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            margin-bottom: 20px;
        }
        
        .card-header {
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            color: white;
            border-radius: 15px 15px 0 0 !important;
            padding: 15px 20px;
            font-weight: bold;
            border: none;
        }
        
        .card-header i {
            margin-right: 10px;
        }
        
        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            transition: transform 0.3s;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
        }
        
        .stat-icon {
            font-size: 2.5rem;
            margin-bottom: 10px;
        }
        
        .stat-value {
            font-size: 2rem;
            font-weight: bold;
        }
        
        .stat-label {
            color: #666;
            font-size: 0.9rem;
        }
        
        .table-custom {
            border-radius: 10px;
            overflow: hidden;
        }
        
        .table-custom thead {
            background: var(--primary-blue);
            color: white;
        }
        
        .btn-action {
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 12px;
            margin: 2px;
        }
        
        .btn-approve {
            background: var(--success-green);
            color: white;
        }
        
        .btn-reject {
            background: var(--danger-red);
            color: white;
        }
        
        .badge-pending {
            background: var(--warning-orange);
            color: white;
            padding: 5px 12px;
            border-radius: 20px;
        }
        
        .badge-approved {
            background: var(--success-green);
            color: white;
            padding: 5px 12px;
            border-radius: 20px;
        }
        
        .badge-rejected {
            background: var(--danger-red);
            color: white;
            padding: 5px 12px;
            border-radius: 20px;
        }
        
        .grade-A { color: #4CAF50; font-weight: bold; }
        .grade-B { color: #2196F3; font-weight: bold; }
        .grade-C { color: #FF9800; font-weight: bold; }
        .grade-D { color: #FFC107; font-weight: bold; }
        .grade-F { color: #F44336; font-weight: bold; }
        
        .modal-content {
            border-radius: 15px;
        }
        
        .student-detail-card {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 15px;
        }
        
        .unit-card {
            background: white;
            border-left: 4px solid;
            padding: 10px;
            margin-bottom: 8px;
            border-radius: 8px;
            transition: all 0.3s;
        }
        
        .unit-card:hover {
            transform: translateX(5px);
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        
        .unit-passed {
            border-left-color: var(--success-green);
        }
        
        .unit-failed {
            border-left-color: var(--danger-red);
            background: #fff5f5;
        }
        
        footer {
            background: var(--dark-blue);
            color: white;
            padding: 20px 0;
            margin-top: 50px;
        }
    </style>
</head>
<body>

<!-- Navigation -->
<nav class="navbar navbar-expand-lg navbar-dark">
    <div class="container">
        <a class="navbar-brand" href="#">
            <i class="bi bi-mortarboard"></i> Academic Department Dashboard
        </a>
        <div class="collapse navbar-collapse">
            <ul class="navbar-nav ms-auto">
                <li class="nav-item">
                    <a class="nav-link active" href="#">
                        <i class="bi bi-speedometer2"></i> Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="logout.php">
                        <i class="bi bi-box-arrow-right"></i> Logout
                    </a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<div class="container mt-4">
    <!-- Welcome Section -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card text-white" style="background: linear-gradient(135deg, #1976D2, #0D47A1);">
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col-md-8">
                            <h2><i class="bi bi-person-badge"></i> Welcome, <?php echo htmlspecialchars($_SESSION['name']); ?>!</h2>
                            <p class="mb-0">Academic Department - Review and verify student academic records</p>
                        </div>
                        <div class="col-md-4 text-end">
                            <p class="mb-0">Today: <?php echo date('F j, Y'); ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-icon"><i class="bi bi-clock-history" style="color: var(--warning-orange);"></i></div>
                <div class="stat-value"><?php echo $stats['pending'] ?? 0; ?></div>
                <div class="stat-label">Pending Reviews</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-icon"><i class="bi bi-check-circle" style="color: var(--success-green);"></i></div>
                <div class="stat-value"><?php echo $stats['approved'] ?? 0; ?></div>
                <div class="stat-label">Approved Students</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-icon"><i class="bi bi-x-circle" style="color: var(--danger-red);"></i></div>
                <div class="stat-value"><?php echo $stats['rejected'] ?? 0; ?></div>
                <div class="stat-label">Rejected Students</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-icon"><i class="bi bi-people" style="color: var(--primary-blue);"></i></div>
                <div class="stat-value"><?php echo $stats['total'] ?? 0; ?></div>
                <div class="stat-label">Total Requests</div>
            </div>
        </div>
    </div>
    
    <!-- Alert Messages -->
    <?php if(isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle-fill"></i> <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <?php if(isset($_SESSION['error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="bi bi-exclamation-triangle-fill"></i> <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <!-- Pending Clearance Requests -->
    <div class="card">
        <div class="card-header">
            <i class="bi bi-bell-fill"></i> Pending Academic Reviews
            <span class="badge bg-warning ms-2"><?php echo count($pending_clearances); ?> Students Waiting</span>
        </div>
        <div class="card-body">
            <?php if(count($pending_clearances) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Reg Number</th>
                                <th>Student Name</th>
                                <th>Course</th>
                                <th>Faculty</th>
                                <th>Initiated Date</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($pending_clearances as $clearance): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($clearance['reg_number']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($clearance['first_name'] . ' ' . $clearance['last_name']); ?></td>
                                    <td><?php echo htmlspecialchars($clearance['course']); ?></td>
                                    <td><?php echo htmlspecialchars($clearance['faculty']); ?></td>
                                    <td><?php echo date('d M Y, H:i', strtotime($clearance['initiated_at'])); ?></td>
                                    <td>
                                        <button class="btn btn-sm btn-info btn-action" onclick="viewStudent('<?php echo $clearance['reg_number']; ?>', '<?php echo addslashes($clearance['first_name'] . ' ' . $clearance['last_name']); ?>')">
                                            <i class="bi bi-eye"></i> Review
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="text-center py-5">
                    <i class="bi bi-check-circle-fill" style="font-size: 48px; color: var(--success-green);"></i>
                    <p class="mt-3 text-muted">No pending academic reviews at the moment.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Recently Processed -->
    <div class="card mt-4">
        <div class="card-header">
            <i class="bi bi-clock-history"></i> Recently Processed Students
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th>Reg Number</th>
                            <th>Student Name</th>
                            <th>Course</th>
                            <th>Status</th>
                            <th>Processed Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($recent_processed as $processed): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($processed['reg_number']); ?></td>
                                <td><?php echo htmlspecialchars($processed['first_name'] . ' ' . $processed['last_name']); ?></td>
                                <td><?php echo htmlspecialchars($processed['course']); ?></td>
                                <td>
                                    <?php if($processed['academic_status'] == 'approved'): ?>
                                        <span class="badge-approved"><i class="bi bi-check-circle"></i> Approved</span>
                                    <?php else: ?>
                                        <span class="badge-rejected"><i class="bi bi-x-circle"></i> Rejected</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo date('d M Y, H:i', strtotime($processed['updated_at'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Review Modal -->
<div class="modal fade" id="reviewModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #1976D2, #0D47A1); color: white;">
                <h5 class="modal-title">
                    <i class="bi bi-journal-check"></i> Academic Review - <span id="modalStudentName"></span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="modalContent">
                <div class="text-center py-5">
                    <div class="spinner-border text-primary" role="status"></div>
                    <p>Loading student academic records...</p>
                </div>
            </div>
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
    // Function to load student academic records
    async function viewStudent(regNumber, studentName) {
        document.getElementById('modalStudentName').innerHTML = studentName + ' (' + regNumber + ')';
        document.getElementById('modalContent').innerHTML = `
            <div class="text-center py-5">
                <div class="spinner-border text-primary" role="status"></div>
                <p>Loading student academic records...</p>
            </div>
        `;
        
        const modal = new bootstrap.Modal(document.getElementById('reviewModal'));
        modal.show();
        
        // Fetch student academic data
        try {
            const response = await fetch(`api/get_student_academic.php?reg_number=${regNumber}`);
            const data = await response.json();
            
            if (data.error) {
                document.getElementById('modalContent').innerHTML = `
                    <div class="alert alert-danger">
                        <i class="bi bi-exclamation-triangle"></i> ${data.error}
                    </div>
                `;
                return;
            }
            
            renderAcademicReview(data, regNumber);
        } catch (error) {
            document.getElementById('modalContent').innerHTML = `
                <div class="alert alert-danger">
                    <i class="bi bi-exclamation-triangle"></i> Error loading data: ${error.message}
                </div>
            `;
        }
    }
    
    function renderAcademicReview(data, regNumber) {
        const hasFailed = data.failed_units && data.failed_units.length > 0;
        
        let html = `
            <div class="student-detail-card">
                <div class="row">
                    <div class="col-md-6">
                        <p><strong><i class="bi bi-person"></i> Name:</strong> ${data.student_name}</p>
                        <p><strong><i class="bi bi-mortarboard"></i> Course:</strong> ${data.course}</p>
                        <p><strong><i class="bi bi-envelope"></i> Email:</strong> ${data.email}</p>
                    </div>
                    <div class="col-md-6">
                        <p><strong><i class="bi bi-credit-card"></i> Reg Number:</strong> ${data.reg_number}</p>
                        <p><strong><i class="bi bi-building"></i> Faculty:</strong> ${data.faculty}</p>
                        <p><strong><i class="bi bi-telephone"></i> Phone:</strong> ${data.phone}</p>
                    </div>
                </div>
            </div>
        `;
        
        // Academic Summary
        html += `
            <div class="alert ${hasFailed ? 'alert-danger' : 'alert-success'}">
                <div class="row">
                    <div class="col-md-4">
                        <strong><i class="bi bi-journal-bookmark-fill"></i> Academic Summary:</strong>
                    </div>
                    <div class="col-md-8">
                        ${hasFailed ? 
                            `<i class="bi bi-exclamation-triangle"></i> ${data.failed_units.length} unit(s) pending - Student requires academic intervention` : 
                            `<i class="bi bi-check-circle-fill"></i> All units completed successfully! Student is eligible for clearance.`
                        }
                    </div>
                </div>
            </div>
        `;
        
        // Failed Units Section
        if (hasFailed) {
            html += `
                <h6 class="mt-3 text-danger"><i class="bi bi-exclamation-octagon"></i> Failed/Pending Units:</h6>
                <div class="row">
            `;
            
            data.failed_units.forEach(unit => {
                html += `
                    <div class="col-md-6">
                        <div class="unit-card unit-failed">
                            <strong>${unit.unit_code}</strong> - ${unit.unit_name}<br>
                            <small>Year ${unit.year}, Semester ${unit.semester}</small><br>
                            <span class="grade-F">Score: ${unit.score}% | Grade: ${unit.grade}</span>
                        </div>
                    </div>
                `;
            });
            
            html += `</div>`;
        }
        
        // Passed Units Summary
        if (data.passed_units && data.passed_units.length > 0) {
            html += `
                <h6 class="mt-3 text-success"><i class="bi bi-check-circle-fill"></i> Completed Units (${data.passed_units.length}):</h6>
                <div class="row">
            `;
            
            // Show only first 10 passed units
            data.passed_units.slice(0, 10).forEach(unit => {
                const gradeClass = `grade-${unit.grade}`;
                html += `
                    <div class="col-md-6">
                        <div class="unit-card unit-passed">
                            <strong>${unit.unit_code}</strong> - ${unit.unit_name}<br>
                            <small>Year ${unit.year}, Semester ${unit.semester}</small><br>
                            <span class="${gradeClass}">Score: ${unit.score}% | Grade: ${unit.grade}</span>
                        </div>
                    </div>
                `;
            });
            
            if (data.passed_units.length > 10) {
                html += `<div class="col-12 text-muted mt-2">... and ${data.passed_units.length - 10} more units</div>`;
            }
            
            html += `</div>`;
        }
        
        // Grade Distribution Chart (Simple)
        html += `
            <div class="mt-4">
                <h6><i class="bi bi-bar-chart"></i> Grade Distribution:</h6>
                <div class="progress" style="height: 25px;">
                    <div class="progress-bar bg-success" style="width: ${data.grade_distribution.A}%">A: ${data.grade_distribution.A}%</div>
                    <div class="progress-bar bg-primary" style="width: ${data.grade_distribution.B}%">B: ${data.grade_distribution.B}%</div>
                    <div class="progress-bar bg-warning" style="width: ${data.grade_distribution.C}%">C: ${data.grade_distribution.C}%</div>
                    <div class="progress-bar bg-info" style="width: ${data.grade_distribution.D}%">D: ${data.grade_distribution.D}%</div>
                    <div class="progress-bar bg-danger" style="width: ${data.grade_distribution.F}%">F: ${data.grade_distribution.F}%</div>
                </div>
            </div>
        `;
        
        // Action Buttons
        html += `
            <div class="mt-4 text-center">
                <form method="POST" action="" style="display: inline-block;">
                    <input type="hidden" name="action" value="approve">
                    <input type="hidden" name="reg_number" value="${regNumber}">
                    <div class="mb-3">
                        <textarea name="remarks" class="form-control" rows="2" placeholder="Optional remarks for approval..." style="width: 400px;"></textarea>
                    </div>
                    <button type="submit" class="btn btn-success btn-lg" ${hasFailed ? 'disabled' : ''}>
                        <i class="bi bi-check-circle"></i> Approve & Forward to Finance
                    </button>
                </form>
                
                <form method="POST" action="" style="display: inline-block; margin-left: 15px;">
                    <input type="hidden" name="action" value="reject">
                    <input type="hidden" name="reg_number" value="${regNumber}">
                    <div class="mb-3">
                        <textarea name="remarks" class="form-control" rows="2" placeholder="Reason for rejection (required)" required style="width: 400px;"></textarea>
                    </div>
                    <button type="submit" class="btn btn-danger btn-lg">
                        <i class="bi bi-x-circle"></i> Reject - Return to Student
                    </button>
                </form>
            </div>
        `;
        
        document.getElementById('modalContent').innerHTML = html;
    }
</script>
</body>
</html>