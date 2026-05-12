<?php
session_start();

// Check if user is logged in and has proper role
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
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

// Handle pushing student to academic department
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'push_to_academic') {
        $reg_number = $_POST['reg_number'];
        
        try {
            $stmt = $pdo->prepare("
                UPDATE clearance_requests 
                SET status = 'with_academic', 
                    current_department = 'academic',
                    admissions_status = 'approved',
                    admissions_remarks = 'Student verified by Admissions Office',
                    updated_at = NOW()
                WHERE reg_number = ? AND status = 'with_admissions'
            ");
            $stmt->execute([$reg_number]);
            
            if ($stmt->rowCount() > 0) {
                $_SESSION['success'] = "Student $reg_number has been pushed to Academic Department.";
            } else {
                $_SESSION['error'] = "Failed to push student. Clearance request not found or already processed.";
            }
        } catch(PDOException $e) {
            $_SESSION['error'] = "Database error: " . $e->getMessage();
        }
        
        header("Location: admissions_dashboard.php");
        exit();
    }
    
    if ($_POST['action'] === 'reject_student') {
        $reg_number = $_POST['reg_number'];
        $remarks = $_POST['remarks'];
        
        try {
            $stmt = $pdo->prepare("
                UPDATE clearance_requests 
                SET status = 'rejected', 
                    current_department = NULL,
                    admissions_status = 'rejected',
                    admissions_remarks = ?,
                    updated_at = NOW()
                WHERE reg_number = ? AND status = 'with_admissions'
            ");
            $stmt->execute([$remarks, $reg_number]);
            
            if ($stmt->rowCount() > 0) {
                $_SESSION['success'] = "Student $reg_number has been rejected.";
            } else {
                $_SESSION['error'] = "Failed to reject student.";
            }
        } catch(PDOException $e) {
            $_SESSION['error'] = "Database error: " . $e->getMessage();
        }
        
        header("Location: admissions_dashboard.php");
        exit();
    }
}

// Get filter parameters
$filter_school = isset($_GET['school']) ? $_GET['school'] : '';
$filter_course = isset($_GET['course']) ? $_GET['course'] : '';
$filter_status = isset($_GET['status']) ? $_GET['status'] : '';

// Build query for students
$student_query = "SELECT * FROM students WHERE 1=1";
$student_params = [];

if (!empty($filter_school)) {
    $student_query .= " AND faculty = ?";
    $student_params[] = $filter_school;
}

if (!empty($filter_course)) {
    $student_query .= " AND course = ?";
    $student_params[] = $filter_course;
}

$student_query .= " ORDER BY reg_number";
$stmt = $pdo->prepare($student_query);
$stmt->execute($student_params);
$all_students = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get clearance requests that are with admissions
$clearance_query = "
    SELECT cr.*, s.first_name, s.last_name, s.course, s.faculty, s.email, s.phone
    FROM clearance_requests cr
    JOIN students s ON cr.reg_number = s.reg_number
    WHERE cr.status = 'with_admissions'
    ORDER BY cr.initiated_at DESC
";
$stmt = $pdo->prepare($clearance_query);
$stmt->execute();
$pending_clearances = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all unique schools and courses for filters
$stmt = $pdo->prepare("SELECT DISTINCT faculty FROM students ORDER BY faculty");
$stmt->execute();
$schools = $stmt->fetchAll(PDO::FETCH_COLUMN);

$stmt = $pdo->prepare("SELECT DISTINCT course FROM students ORDER BY course");
$stmt->execute();
$courses = $stmt->fetchAll(PDO::FETCH_COLUMN);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admissions Dashboard | Campus Clearance System</title>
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
        }
        
        .stat-icon {
            font-size: 2.5rem;
            color: var(--primary-blue);
            margin-bottom: 10px;
        }
        
        .stat-value {
            font-size: 2rem;
            font-weight: bold;
            color: var(--dark-blue);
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
        
        .filter-section {
            background: white;
            padding: 20px;
            border-radius: 15px;
            margin-bottom: 20px;
        }
        
        .alert-custom {
            border-radius: 10px;
            margin-bottom: 20px;
        }
        
        .modal-content {
            border-radius: 15px;
        }
        
        footer {
            background: var(--dark-blue);
            color: white;
            padding: 20px 0;
            margin-top: 50px;
        }
        
        .status-badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }
        
        .status-admitted {
            background: #28a745;
            color: white;
        }
        
        .status-graduating {
            background: #17a2b8;
            color: white;
        }
        
        .search-box {
            position: relative;
        }
        
        .search-box i {
            position: absolute;
            left: 15px;
            top: 12px;
            color: #999;
        }
        
        .search-box input {
            padding-left: 40px;
        }
    </style>
</head>
<body>

<!-- Navigation -->
<nav class="navbar navbar-expand-lg navbar-dark">
    <div class="container">
        <a class="navbar-brand" href="#">
            <i class="bi bi-mortarboard"></i> Admissions Office Dashboard
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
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
                            <p class="mb-0">Admissions Office - Manage student clearance requests</p>
                        </div>
                        <div class="col-md-4 text-end">
                            <p class="mb-0">Today: <?php echo date('F j, Y'); ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Stats Cards -->
    <div class="row mb-4">
        <div class="col-md-4">
            <div class="stat-card">
                <div class="stat-icon"><i class="bi bi-people"></i></div>
                <div class="stat-value"><?php echo count($all_students); ?></div>
                <div class="stat-label">Total Students Admitted</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card">
                <div class="stat-icon"><i class="bi bi-clock-history"></i></div>
                <div class="stat-value"><?php echo count($pending_clearances); ?></div>
                <div class="stat-label">Pending Clearance Requests</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card">
                <div class="stat-icon"><i class="bi bi-check-circle"></i></div>
                <div class="stat-value"><?php echo count($all_students) - count($pending_clearances); ?></div>
                <div class="stat-label">Processed Students</div>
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
    
    <!-- Pending Clearance Requests Section -->
    <div class="card">
        <div class="card-header">
            <i class="bi bi-bell-fill"></i> Pending Clearance Requests
            <span class="badge bg-warning ms-2"><?php echo count($pending_clearances); ?> New</span>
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
                                        <button class="btn btn-sm btn-success btn-action" onclick="verifyStudent('<?php echo $clearance['reg_number']; ?>', '<?php echo addslashes($clearance['first_name'] . ' ' . $clearance['last_name']); ?>')">
                                            <i class="bi bi-check-lg"></i> Verify & Push
                                        </button>
                                        <button class="btn btn-sm btn-danger btn-action" onclick="rejectStudent('<?php echo $clearance['reg_number']; ?>', '<?php echo addslashes($clearance['first_name'] . ' ' . $clearance['last_name']); ?>')">
                                            <i class="bi bi-x-lg"></i> Reject
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="text-center py-5">
                    <i class="bi bi-inbox" style="font-size: 48px; color: #ccc;"></i>
                    <p class="mt-3 text-muted">No pending clearance requests at the moment.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- All Students Section with Filters -->
    <div class="card mt-4">
        <div class="card-header">
            <i class="bi bi-people-fill"></i> All Admitted Students
        </div>
        <div class="card-body">
            <!-- Filter Section -->
            <div class="filter-section">
                <form method="GET" action="" class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Filter by School</label>
                        <select name="school" class="form-select" onchange="this.form.submit()">
                            <option value="">All Schools</option>
                            <?php foreach($schools as $school): ?>
                                <option value="<?php echo htmlspecialchars($school); ?>" <?php echo $filter_school == $school ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($school); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Filter by Course</label>
                        <select name="course" class="form-select" onchange="this.form.submit()">
                            <option value="">All Courses</option>
                            <?php foreach($courses as $course): ?>
                                <option value="<?php echo htmlspecialchars($course); ?>" <?php echo $filter_course == $course ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($course); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">&nbsp;</label>
                        <div>
                            <a href="admissions_dashboard.php" class="btn btn-secondary">
                                <i class="bi bi-arrow-repeat"></i> Reset Filters
                            </a>
                        </div>
                    </div>
                </form>
            </div>
            
            <!-- Search Box -->
            <div class="search-box mb-3">
                <i class="bi bi-search"></i>
                <input type="text" id="searchInput" class="form-control" placeholder="Search by name, registration number, or email...">
            </div>
            
            <!-- Students Table -->
            <div class="table-responsive">
                <table class="table table-hover" id="studentsTable">
                    <thead>
                        <tr>
                            <th>Reg Number</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Course</th>
                            <th>Faculty</th>
                            <th>Status</th>
                            <th>Clearance Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($all_students as $student): 
                            // Check if student has initiated clearance
                            $stmt = $pdo->prepare("SELECT status FROM clearance_requests WHERE reg_number = ? ORDER BY initiated_at DESC LIMIT 1");
                            $stmt->execute([$student['reg_number']]);
                            $clearance_status = $stmt->fetch(PDO::FETCH_ASSOC);
                            $clearance_status_text = $clearance_status ? $clearance_status['status'] : 'Not Initiated';
                        ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($student['reg_number']); ?></strong></td>
                                <td><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></td>
                                <td><?php echo htmlspecialchars($student['email']); ?></td>
                                <td><?php echo htmlspecialchars($student['course']); ?></td>
                                <td><?php echo htmlspecialchars($student['faculty']); ?></td>
                                <td>
                                    <span class="status-badge <?php echo $student['status'] == 'graduating' ? 'status-graduating' : 'status-admitted'; ?>">
                                        <?php echo ucfirst($student['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if($clearance_status_text == 'completed'): ?>
                                        <span class="badge bg-success">✓ Completed</span>
                                    <?php elseif($clearance_status_text == 'with_admissions'): ?>
                                        <span class="badge bg-warning text-dark">⏳ With Admissions</span>
                                    <?php elseif($clearance_status_text == 'with_academic'): ?>
                                        <span class="badge bg-info">📚 With Academic</span>
                                    <?php elseif($clearance_status_text == 'rejected'): ?>
                                        <span class="badge bg-danger">✗ Rejected</span>
                                    <?php elseif($clearance_status_text != 'Not Initiated'): ?>
                                        <span class="badge bg-primary">🔄 In Progress</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Not Initiated</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<footer>
    <div class="container text-center">
        <p>&copy; 2024 Campus Clearance System. All rights reserved.</p>
    </div>
</footer>

<!-- Verify Modal -->
<div class="modal fade" id="verifyModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Verify Student & Push to Academic</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
                <div class="modal-body">
                    <input type="hidden" name="action" value="push_to_academic">
                    <input type="hidden" name="reg_number" id="verifyRegNumber">
                    <p>Are you sure you want to verify <strong id="verifyStudentName"></strong> and push their clearance request to the Academic Department?</p>
                    <div class="alert alert-info">
                        <i class="bi bi-info-circle"></i> This will:
                        <ul class="mb-0 mt-2">
                            <li>Confirm student admission records</li>
                            <li>Forward request to Academic Department for unit verification</li>
                            <li>Student will be notified of progress</li>
                        </ul>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success">Confirm & Push</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Reject Modal -->
<div class="modal fade" id="rejectModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Reject Clearance Request</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
                <div class="modal-body">
                    <input type="hidden" name="action" value="reject_student">
                    <input type="hidden" name="reg_number" id="rejectRegNumber">
                    <p>Are you sure you want to reject clearance request for <strong id="rejectStudentName"></strong>?</p>
                    <div class="mb-3">
                        <label class="form-label">Reason for Rejection</label>
                        <textarea class="form-control" name="remarks" rows="3" required placeholder="Please provide reason for rejection..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Reject Request</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Search functionality
    document.getElementById('searchInput').addEventListener('keyup', function() {
        const searchValue = this.value.toLowerCase();
        const tableRows = document.querySelectorAll('#studentsTable tbody tr');
        
        tableRows.forEach(row => {
            const text = row.textContent.toLowerCase();
            row.style.display = text.includes(searchValue) ? '' : 'none';
        });
    });
    
    // Verify modal functions
    function verifyStudent(regNumber, studentName) {
        document.getElementById('verifyRegNumber').value = regNumber;
        document.getElementById('verifyStudentName').textContent = studentName;
        new bootstrap.Modal(document.getElementById('verifyModal')).show();
    }
    
    // Reject modal functions
    function rejectStudent(regNumber, studentName) {
        document.getElementById('rejectRegNumber').value = regNumber;
        document.getElementById('rejectStudentName').textContent = studentName;
        new bootstrap.Modal(document.getElementById('rejectModal')).show();
    }
    
    // Auto-refresh every 30 seconds to check for new requests
    setTimeout(function() {
        location.reload();
    }, 30000);
</script>
</body>
</html>