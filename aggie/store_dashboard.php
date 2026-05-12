<?php
session_start();

// Check if user is logged in and has store role (department_id = 9)
if (!isset($_SESSION['user_id']) || !isset($_SESSION['department_id']) || $_SESSION['department_id'] != 9) {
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

// Handle item return
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'return_item') {
        $borrowing_id = $_POST['borrowing_id'];
        $reg_number = $_POST['reg_number'];
        
        try {
            $stmt = $pdo->prepare("SELECT * FROM store_borrowings WHERE id = ?");
            $stmt->execute([$borrowing_id]);
            $borrowing = $stmt->fetch();
            
            if ($borrowing) {
                $return_date = date('Y-m-d');
                $due_date = $borrowing['due_date'];
                $fine = 0;
                
                if ($return_date > $due_date) {
                    $days_overdue = (strtotime($return_date) - strtotime($due_date)) / (60 * 60 * 24);
                    $fine = $days_overdue * 10;
                }
                
                $stmt = $pdo->prepare("
                    UPDATE store_borrowings 
                    SET returned_date = ?, status = 'returned', fine_amount = ?
                    WHERE id = ?
                ");
                $stmt->execute([$return_date, $fine, $borrowing_id]);
                
                $stmt = $pdo->prepare("
                    UPDATE finance_table 
                    SET store_fine = store_fine + ?
                    WHERE reg_number = ?
                ");
                $stmt->execute([$fine, $reg_number]);
                
                $_SESSION['success'] = "Item returned successfully! Fine of KES " . number_format($fine, 2) . " added to finance record.";
            }
        } catch(PDOException $e) {
            $_SESSION['error'] = "Database error: " . $e->getMessage();
        }
        
        header("Location: store_dashboard.php");
        exit();
    }
    
    if ($_POST['action'] === 'clear_student') {
        $reg_number = $_POST['reg_number'];
        
        try {
            $stmt = $pdo->prepare("
                SELECT COUNT(*) as overdue_count 
                FROM store_borrowings 
                WHERE reg_number = ? AND status = 'overdue' AND fine_amount > 0
            ");
            $stmt->execute([$reg_number]);
            $result = $stmt->fetch();
            
            if ($result['overdue_count'] > 0) {
                $_SESSION['error'] = "Cannot clear student. There are still overdue items/fines pending.";
            } else {
                $stmt = $pdo->prepare("
                    UPDATE clearance_requests 
                    SET store_status = 'approved',
                        updated_at = NOW()
                    WHERE reg_number = ? AND store_status = 'pending'
                ");
                $stmt->execute([$reg_number]);
                
                $_SESSION['success'] = "Student $reg_number cleared by Store Department!";
            }
        } catch(PDOException $e) {
            $_SESSION['error'] = "Database error: " . $e->getMessage();
        }
        
        header("Location: store_dashboard.php");
        exit();
    }
}

// Get all clearance requests that need store review
$stmt = $pdo->prepare("
    SELECT cr.*, s.first_name, s.last_name, s.course, s.faculty, s.email, s.phone
    FROM clearance_requests cr
    JOIN students s ON cr.reg_number = s.reg_number
    WHERE cr.store_status = 'pending'
    ORDER BY cr.initiated_at DESC
");
$stmt->execute();
$pending_clearances = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$stmt = $pdo->prepare("
    SELECT 
        COUNT(DISTINCT sb.reg_number) as total_students_with_items,
        COUNT(CASE WHEN sb.status = 'overdue' AND sb.fine_amount > 0 THEN 1 END) as overdue_items,
        SUM(CASE WHEN sb.status = 'overdue' THEN sb.fine_amount ELSE 0 END) as total_fines,
        COUNT(CASE WHEN sb.status = 'returned' THEN 1 END) as returned_items,
        COUNT(CASE WHEN sb.status = 'borrowed' THEN 1 END) as borrowed_items
    FROM store_borrowings sb
");
$stmt->execute();
$store_stats = $stmt->fetch(PDO::FETCH_ASSOC);

// Get all students with store items
$stmt = $pdo->prepare("
    SELECT DISTINCT sb.reg_number, s.first_name, s.last_name, s.course,
           COUNT(sb.id) as total_items,
           SUM(CASE WHEN sb.status = 'overdue' AND sb.fine_amount > 0 THEN 1 ELSE 0 END) as overdue_count,
           SUM(sb.fine_amount) as total_fine
    FROM store_borrowings sb
    JOIN students s ON sb.reg_number = s.reg_number
    GROUP BY sb.reg_number, s.first_name, s.last_name, s.course
    ORDER BY s.course, sb.reg_number
");
$stmt->execute();
$students_with_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get recently processed clearances
$stmt = $pdo->prepare("
    SELECT cr.*, s.first_name, s.last_name, s.course
    FROM clearance_requests cr
    JOIN students s ON cr.reg_number = s.reg_number
    WHERE cr.store_status = 'approved'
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
    <title>Store Department Dashboard | Campus Clearance System</title>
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
            color: var(--primary-blue);
        }
        
        .stat-value {
            font-size: 2rem;
            font-weight: bold;
            color: var(--dark-blue);
        }
        
        .stat-label {
            color: #666;
            font-size: 0.9rem;
        }
        
        .btn-action {
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 12px;
            margin: 2px;
        }
        
        .badge-overdue {
            background: var(--danger-red);
            color: white;
            padding: 5px 12px;
            border-radius: 20px;
        }
        
        .badge-returned {
            background: var(--success-green);
            color: white;
            padding: 5px 12px;
            border-radius: 20px;
        }
        
        .badge-borrowed {
            background: var(--warning-orange);
            color: white;
            padding: 5px 12px;
            border-radius: 20px;
        }
        
        .item-card {
            background: #f8f9fa;
            border-left: 4px solid var(--warning-orange);
            padding: 12px;
            margin-bottom: 10px;
            border-radius: 8px;
            transition: all 0.3s;
        }
        
        .item-card:hover {
            transform: translateX(5px);
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .item-returned {
            border-left-color: var(--success-green);
            background: #f0fff4;
        }
        
        .item-overdue {
            border-left-color: var(--danger-red);
            background: #fff5f5;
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
        
        .table-custom {
            border-radius: 10px;
            overflow: hidden;
        }
        
        .table-custom thead {
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            color: white;
        }
        
        .search-box {
            position: relative;
            margin-bottom: 20px;
        }
        
        .search-box i {
            position: absolute;
            left: 15px;
            top: 12px;
            color: #999;
        }
        
        .search-box input {
            padding-left: 40px;
            border-radius: 25px;
        }
        
        .info-box {
            background: #e3f2fd;
            border-left: 4px solid var(--primary-blue);
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark">
    <div class="container">
        <a class="navbar-brand" href="#">
            <i class="bi bi-shop"></i> Store Department Dashboard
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
            <div class="card text-white" style="background: linear-gradient(135deg, var(--primary-blue), var(--dark-blue));">
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col-md-8">
                            <h2><i class="bi bi-person-badge"></i> Welcome, <?php echo htmlspecialchars($_SESSION['name']); ?>!</h2>
                            <p class="mb-0"><i class="bi bi-shop"></i> Store Department - Manage store items and student clearances</p>
                        </div>
                        <div class="col-md-4 text-end">
                            <p class="mb-0"><i class="bi bi-calendar"></i> Today: <?php echo date('F j, Y'); ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Info Box -->
    <div class="info-box">
        <i class="bi bi-info-circle-fill" style="color: var(--primary-blue);"></i>
        <strong>Note:</strong> Most students have no store items. Only a few students who borrowed items from the store need clearance.
    </div>
    
    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-icon"><i class="bi bi-people"></i></div>
                <div class="stat-value"><?php echo $store_stats['total_students_with_items'] ?? 0; ?></div>
                <div class="stat-label">Students with Store Items</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-icon"><i class="bi bi-box-seam"></i></div>
                <div class="stat-value"><?php echo $store_stats['borrowed_items'] ?? 0; ?></div>
                <div class="stat-label">Items Borrowed</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-icon"><i class="bi bi-exclamation-triangle"></i></div>
                <div class="stat-value"><?php echo $store_stats['overdue_items'] ?? 0; ?></div>
                <div class="stat-label">Overdue Items</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-icon"><i class="bi bi-currency-dollar"></i></div>
                <div class="stat-value">KES <?php echo number_format($store_stats['total_fines'] ?? 0, 2); ?></div>
                <div class="stat-label">Total Fines</div>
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
            <i class="bi bi-bell-fill"></i> Pending Store Clearance Reviews
            <span class="badge bg-warning ms-2"><?php echo count($pending_clearances); ?> Students</span>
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
                                <th>Initiated Date</th>
                                <th>Store Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($pending_clearances as $clearance): 
                                $stmt = $pdo->prepare("SELECT COUNT(*) FROM store_borrowings WHERE reg_number = ?");
                                $stmt->execute([$clearance['reg_number']]);
                                $has_items = $stmt->fetchColumn() > 0;
                                
                                if (!$has_items):
                                    $status_badge = '<span class="badge bg-success">No Items</span>';
                                else:
                                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM store_borrowings WHERE reg_number = ? AND status = 'overdue' AND fine_amount > 0");
                                    $stmt->execute([$clearance['reg_number']]);
                                    $has_overdue = $stmt->fetchColumn() > 0;
                                    
                                    if ($has_overdue):
                                        $status_badge = '<span class="badge bg-danger">Has Overdue Items</span>';
                                    else:
                                        $status_badge = '<span class="badge bg-success">All Items Returned</span>';
                                    endif;
                                endif;
                            ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($clearance['reg_number']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($clearance['first_name'] . ' ' . $clearance['last_name']); ?></td>
                                    <td><?php echo htmlspecialchars($clearance['course']); ?></td>
                                    <td><?php echo date('d M Y', strtotime($clearance['initiated_at'])); ?></td>
                                    <td><?php echo $status_badge; ?></td>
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
                    <p class="mt-3 text-muted">No pending store clearance reviews at the moment.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- All Students with Store Items -->
    <div class="card mt-4">
        <div class="card-header">
            <i class="bi bi-shop"></i> Students with Store Items
        </div>
        <div class="card-body">
            <?php if(count($students_with_items) > 0): ?>
                <div class="search-box">
                    <i class="bi bi-search"></i>
                    <input type="text" id="searchInput" class="form-control" placeholder="Search by name or registration number...">
                </div>
                
                <div class="table-responsive">
                    <table class="table table-hover" id="storeTable">
                        <thead>
                            <tr>
                                <th>Reg Number</th>
                                <th>Student Name</th>
                                <th>Course</th>
                                <th>Total Items</th>
                                <th>Overdue Items</th>
                                <th>Total Fine</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($students_with_items as $student): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($student['reg_number']); ?></strong></td>
                                <td><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></td>
                                <td><?php echo htmlspecialchars($student['course']); ?></td>
                                <td><?php echo $student['total_items']; ?></td>
                                <td>
                                    <?php if($student['overdue_count'] > 0): ?>
                                        <span class="text-danger"><?php echo $student['overdue_count']; ?></span>
                                    <?php else: ?>
                                        <span class="text-success">0</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if($student['total_fine'] > 0): ?>
                                        <span class="text-danger">KES <?php echo number_format($student['total_fine'], 2); ?></span>
                                    <?php else: ?>
                                        <span class="text-success">KES 0.00</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if($student['overdue_count'] > 0): ?>
                                        <span class="badge bg-danger">Pending Return</span>
                                    <?php else: ?>
                                        <span class="badge bg-success">All Returned</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="text-center py-5">
                    <i class="bi bi-inbox" style="font-size: 48px; color: #ccc;"></i>
                    <p class="mt-3 text-muted">No students have store items. All clearances can be processed automatically.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Recently Processed -->
    <div class="card mt-4">
        <div class="card-header">
            <i class="bi bi-clock-history"></i> Recently Processed Clearances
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
                            <td><span class="badge bg-success"><i class="bi bi-check-circle"></i> Cleared</span></td>
                            <td><?php echo date('d M Y, H:i', strtotime($processed['updated_at'])); ?></td>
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

<!-- Review Modal -->
<div class="modal fade" id="reviewModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, var(--primary-blue), var(--dark-blue)); color: white;">
                <h5 class="modal-title">
                    <i class="bi bi-shop"></i> Store Items Review - <span id="modalStudentName"></span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="modalContent">
                <div class="text-center py-5">
                    <div class="spinner-border text-primary" role="status"></div>
                    <p>Loading student store records...</p>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    const searchInput = document.getElementById('searchInput');
    if (searchInput) {
        searchInput.addEventListener('keyup', function() {
            const searchValue = this.value.toLowerCase();
            const tableRows = document.querySelectorAll('#storeTable tbody tr');
            tableRows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(searchValue) ? '' : 'none';
            });
        });
    }
    
    async function viewStudent(regNumber, studentName) {
        document.getElementById('modalStudentName').innerHTML = studentName + ' (' + regNumber + ')';
        document.getElementById('modalContent').innerHTML = '<div class="text-center py-5"><div class="spinner-border text-primary" role="status"></div><p>Loading student store records...</p></div>';
        const modal = new bootstrap.Modal(document.getElementById('reviewModal'));
        modal.show();
        
        try {
            const response = await fetch(`api/get_student_store.php?reg_number=${regNumber}`);
            const data = await response.json();
            if (data.error) {
                document.getElementById('modalContent').innerHTML = '<div class="alert alert-danger">' + data.error + '</div>';
                return;
            }
            renderStoreReview(data, regNumber);
        } catch (error) {
            document.getElementById('modalContent').innerHTML = '<div class="alert alert-danger">Error loading data: ' + error.message + '</div>';
        }
    }
    
    function renderStoreReview(data, regNumber) {
        let html = '<div class="alert alert-info"><strong><i class="bi bi-info-circle"></i> Store Items:</strong> ' + (data.has_borrowings ? 'Student has borrowed items from the store' : 'Student has no store items. Automatically cleared.') + '</div>';
        
        if (data.has_borrowings && data.items && data.items.length > 0) {
            html += '<h6><i class="bi bi-box-seam"></i> Borrowed Items:</h6>';
            data.items.forEach(item => {
                const isOverdue = item.status === 'overdue' && item.fine_amount > 0;
                const itemClass = isOverdue ? 'item-overdue' : (item.status === 'returned' ? 'item-returned' : '');
                
                html += '<div class="item-card ' + itemClass + '" style="border-left-color: ' + (isOverdue ? '#F44336' : (item.status === 'returned' ? '#4CAF50' : '#FF9800')) + '">';
                html += '<div class="row align-items-center">';
                html += '<div class="col-md-5"><strong>' + item.item_name + '</strong><br><small><i class="bi bi-upc-scan"></i> Code: ' + item.item_code + '</small><br><small><i class="bi bi-calendar"></i> Borrowed: ' + item.borrowed_date + ' | Due: ' + item.due_date + '</small></div>';
                html += '<div class="col-md-3">';
                if (item.status === 'returned') {
                    html += '<span class="badge bg-success"><i class="bi bi-check-circle"></i> Returned</span>';
                } else if (item.status === 'overdue') {
                    html += '<span class="badge bg-danger"><i class="bi bi-exclamation-triangle"></i> Overdue</span>';
                } else {
                    html += '<span class="badge bg-warning"><i class="bi bi-clock"></i> Borrowed</span>';
                }
                if (item.fine_amount > 0) {
                    html += '<br><small class="text-danger"><i class="bi bi-currency-dollar"></i> Fine: KES ' + parseFloat(item.fine_amount).toLocaleString() + '</small>';
                }
                html += '</div>';
                html += '<div class="col-md-4 text-end">';
                if (item.status !== 'returned') {
                    html += '<form method="POST" style="display: inline;"><input type="hidden" name="action" value="return_item"><input type="hidden" name="borrowing_id" value="' + item.id + '"><input type="hidden" name="reg_number" value="' + regNumber + '"><button type="submit" class="btn btn-sm btn-success" onclick="return confirm(\'Return this item? Fine may apply if overdue.\')"><i class="bi bi-arrow-return-left"></i> Return Item</button></form>';
                } else {
                    html += '<span class="text-success"><i class="bi bi-check-circle"></i> Returned on ' + item.returned_date + '</span>';
                }
                html += '</div></div></div>';
            });
            
            const hasOverdue = data.items.some(item => item.status === 'overdue' && item.fine_amount > 0);
            if (hasOverdue) {
                html += '<div class="alert alert-danger mt-3"><i class="bi bi-exclamation-triangle"></i><strong>Cannot Clear Student:</strong> There are overdue items/fines pending. Please return all items first.</div>';
            } else {
                html += '<div class="alert alert-success mt-3"><i class="bi bi-check-circle"></i><strong>All Items Returned/Cleared!</strong> Student is eligible for clearance.</div>';
                html += '<form method="POST" class="text-center mt-3"><input type="hidden" name="action" value="clear_student"><input type="hidden" name="reg_number" value="' + regNumber + '"><button type="submit" class="btn btn-success btn-lg" onclick="return confirm(\'Clear this student for store department?\')"><i class="bi bi-check-circle"></i> Clear Student</button></form>';
            }
        } else {
            html += '<div class="alert alert-success"><i class="bi bi-check-circle"></i><strong>Student has no store items borrowed.</strong> They are automatically cleared.</div>';
            html += '<form method="POST" class="text-center mt-3"><input type="hidden" name="action" value="clear_student"><input type="hidden" name="reg_number" value="' + regNumber + '"><button type="submit" class="btn btn-success btn-lg"><i class="bi bi-check-circle"></i> Clear Student</button></form>';
        }
        
        document.getElementById('modalContent').innerHTML = html;
    }
</script>
</body>
</html>