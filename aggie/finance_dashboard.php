<?php
session_start();

// Check if finance admin is logged in (department_id = 4)
if (!isset($_SESSION['user_id']) || !isset($_SESSION['department_id']) || $_SESSION['department_id'] != 4) {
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

// Handle clearance action (Clear student with zero balance)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'clear_student') {
        $reg_number = $_POST['reg_number'];
        
        try {
            $stmt = $pdo->prepare("SELECT fees_expected, fees_paid, library_fine, sports_fine, store_fine, hostel_fine FROM finance_table WHERE reg_number = ?");
            $stmt->execute([$reg_number]);
            $finance = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($finance) {
                $total_fees = $finance['fees_expected'];
                $paid_fees = $finance['fees_paid'];
                $total_fines = ($finance['library_fine'] ?? 0) + ($finance['sports_fine'] ?? 0) + ($finance['store_fine'] ?? 0) + ($finance['hostel_fine'] ?? 0);
                $total_due = ($total_fees - $paid_fees) + $total_fines;
                
                if ($total_due <= 0) {
                    $stmt = $pdo->prepare("UPDATE clearance_requests SET finance_status = 'approved', status = 'with_registrar', current_department = 'registrar', updated_at = NOW() WHERE reg_number = ? AND finance_status = 'pending'");
                    $stmt->execute([$reg_number]);
                    $_SESSION['success'] = "Student $reg_number cleared by Finance Department! Forwarded to Registrar.";
                } else {
                    $_SESSION['error'] = "Cannot clear student. Outstanding balance: KES " . number_format($total_due);
                }
            } else {
                $_SESSION['error'] = "Student finance record not found.";
            }
        } catch(PDOException $e) {
            $_SESSION['error'] = "Database error: " . $e->getMessage();
        }
        
        header("Location: finance_dashboard.php");
        exit();
    }
    
    // Handle feedback submission
    if ($_POST['action'] === 'send_feedback') {
        $reg_number = $_POST['reg_number'];
        $feedback_text = $_POST['feedback_text'];
        $amount_required = $_POST['amount_required'] ?? 0;
        
        try {
            $stmt = $pdo->prepare("UPDATE clearance_requests SET finance_status = 'rejected', status = 'pending_payment', finance_remarks = CONCAT('Amount Required: KES ', ?, ' | Feedback: ', ?), updated_at = NOW() WHERE reg_number = ?");
            $stmt->execute([$amount_required, $feedback_text, $reg_number]);
            $_SESSION['success'] = "Feedback sent to student $reg_number. Student needs to pay KES " . number_format($amount_required);
        } catch(PDOException $e) {
            $_SESSION['error'] = "Error sending feedback: " . $e->getMessage();
        }
        
        header("Location: finance_dashboard.php");
        exit();
    }
}

$status_filter = $_GET['status'] ?? 'all';
$search = $_GET['search'] ?? '';

$query = "
    SELECT 
        s.reg_number, s.first_name, s.last_name, s.course, s.faculty, s.email,
        f.fees_expected as total_fees, f.fees_paid as paid_fees, f.last_payment_date, f.last_payment_amount,
        (f.fees_expected - f.fees_paid) as balance,
        f.library_fine, f.sports_fine, f.store_fine, f.hostel_fine,
        ((f.fees_expected - f.fees_paid) + COALESCE(f.library_fine, 0) + COALESCE(f.sports_fine, 0) + COALESCE(f.store_fine, 0) + COALESCE(f.hostel_fine, 0)) as total_due,
        cr.id as request_id, cr.initiated_at, cr.finance_status, cr.finance_remarks, cr.payment_status, cr.payment_amount, cr.status as clearance_status,
        DATEDIFF(NOW(), cr.initiated_at) as days_pending
    FROM students s
    INNER JOIN clearance_requests cr ON s.reg_number = cr.reg_number
    LEFT JOIN finance_table f ON s.reg_number = f.reg_number
    WHERE cr.status IN ('with_finance', 'pending_payment')
      AND (cr.finance_status IN ('pending', 'rejected') OR cr.payment_status = 'partial')
";

if ($status_filter === 'cleared') {
    $query .= " AND ((f.fees_expected - f.fees_paid) + COALESCE(f.library_fine, 0) + COALESCE(f.sports_fine, 0) + COALESCE(f.store_fine, 0) + COALESCE(f.hostel_fine, 0)) = 0";
} elseif ($status_filter === 'pending') {
    $query .= " AND ((f.fees_expected - f.fees_paid) + COALESCE(f.library_fine, 0) + COALESCE(f.sports_fine, 0) + COALESCE(f.store_fine, 0) + COALESCE(f.hostel_fine, 0)) > 0";
} elseif ($status_filter === 'feedback_sent') {
    $query .= " AND cr.finance_status = 'rejected'";
} elseif ($status_filter === 'partial_payment') {
    $query .= " AND cr.payment_status = 'partial'";
}

if (!empty($search)) {
    $query .= " AND (s.reg_number LIKE :search OR s.first_name LIKE :search OR s.last_name LIKE :search)";
}

$query .= " ORDER BY CASE WHEN cr.finance_status = 'rejected' THEN 1 ELSE 0 END DESC, total_due ASC, cr.initiated_at ASC";

$stmt = $pdo->prepare($query);
if (!empty($search)) {
    $search_term = "%$search%";
    $stmt->bindParam(':search', $search_term);
}
$stmt->execute();
$pending_students = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stats = ['total_pending' => 0, 'fully_paid' => 0, 'small_balance' => 0, 'high_balance' => 0, 'has_fines' => 0, 'feedback_sent' => 0, 'partial_payment' => 0];
foreach ($pending_students as $student) {
    $stats['total_pending']++;
    if ($student['total_due'] == 0) $stats['fully_paid']++;
    elseif ($student['total_due'] <= 50000) $stats['small_balance']++;
    else $stats['high_balance']++;
    if (($student['library_fine'] > 0) || ($student['sports_fine'] > 0) || ($student['store_fine'] > 0) || ($student['hostel_fine'] > 0)) $stats['has_fines']++;
    if ($student['finance_status'] == 'rejected') $stats['feedback_sent']++;
    if ($student['payment_status'] == 'partial') $stats['partial_payment']++;
}

$recent_query = "SELECT s.reg_number, s.first_name, s.last_name, s.course, ((f.fees_expected - f.fees_paid) + COALESCE(f.library_fine, 0) + COALESCE(f.sports_fine, 0) + COALESCE(f.store_fine, 0) + COALESCE(f.hostel_fine, 0)) as total_due, cr.updated_at FROM clearance_requests cr JOIN students s ON cr.reg_number = s.reg_number LEFT JOIN finance_table f ON s.reg_number = f.reg_number WHERE cr.finance_status = 'approved' ORDER BY cr.updated_at DESC LIMIT 10";
$stmt = $pdo->prepare($recent_query);
$stmt->execute();
$recently_cleared = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Finance Clearance Dashboard | Campus Clearance System</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: linear-gradient(135deg, #f5f7fa 0%, #e9ecef 100%); min-height: 100vh; }
        .navbar { background: rgba(255,255,255,0.95); backdrop-filter: blur(10px); padding: 1rem 2rem; box-shadow: 0 4px 20px rgba(0,0,0,0.08); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; }
        .logo { display: flex; align-items: center; gap: 12px; }
        .logo-icon { width: 40px; height: 40px; background: linear-gradient(135deg, #28a745, #20c997); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 20px; color: white; }
        .logo h1 { font-size: 1.5rem; font-weight: 700; background: linear-gradient(135deg, #28a745, #20c997); -webkit-background-clip: text; -webkit-text-fill-color: transparent; }
        .user-info { display: flex; align-items: center; gap: 1.5rem; }
        .user-name { font-weight: 600; color: #333; }
        .user-role { font-size: 0.75rem; color: #28a745; font-weight: 500; }
        .logout-btn { background: linear-gradient(135deg, #f56565, #ed64a6); color: white; padding: 8px 20px; border-radius: 10px; text-decoration: none; font-weight: 500; transition: all 0.3s; display: flex; align-items: center; gap: 8px; }
        .logout-btn:hover { transform: translateY(-2px); box-shadow: 0 5px 15px rgba(245,101,101,0.3); }
        .container { max-width: 1400px; margin: 2rem auto; padding: 0 2rem; }
        .dashboard-header { background: linear-gradient(135deg, #28a745, #20c997); border-radius: 24px; padding: 2rem; margin-bottom: 2rem; color: white; box-shadow: 0 10px 30px rgba(40,167,69,0.3); }
        .dashboard-header h1 { font-size: 2rem; font-weight: 700; margin-bottom: 0.5rem; display: flex; align-items: center; gap: 12px; }
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
        .stat-card { background: white; border-radius: 20px; padding: 1.5rem; text-align: center; box-shadow: 0 4px 15px rgba(0,0,0,0.05); position: relative; overflow: hidden; }
        .stat-card::before { content: ''; position: absolute; top: 0; left: 0; right: 0; height: 4px; background: linear-gradient(90deg, #28a745, #20c997); }
        .stat-icon { width: 50px; height: 50px; background: rgba(40,167,69,0.1); border-radius: 15px; display: flex; align-items: center; justify-content: center; font-size: 24px; color: #28a745; margin: 0 auto 1rem; }
        .stat-number { font-size: 2rem; font-weight: 800; color: #333; }
        .stat-label { color: #666; font-size: 0.7rem; text-transform: uppercase; letter-spacing: 0.5px; margin-top: 0.25rem; }
        .filters { background: white; border-radius: 20px; padding: 1.5rem; margin-bottom: 2rem; display: flex; gap: 1rem; flex-wrap: wrap; align-items: flex-end; }
        .filter-group { flex: 1; min-width: 200px; }
        .filter-group label { display: block; font-size: 0.7rem; font-weight: 600; color: #666; margin-bottom: 0.5rem; text-transform: uppercase; }
        .filter-group select, .filter-group input { width: 100%; padding: 10px 12px; border: 2px solid #e0e0e0; border-radius: 10px; font-size: 0.9rem; }
        .search-btn { background: linear-gradient(135deg, #28a745, #20c997); color: white; padding: 10px 25px; border: none; border-radius: 10px; font-weight: 600; cursor: pointer; }
        .table-container { background: white; border-radius: 24px; overflow: hidden; margin-bottom: 2rem; box-shadow: 0 4px 20px rgba(0,0,0,0.08); }
        .table-header { padding: 1.5rem 2rem; background: #f8f9fa; border-bottom: 2px solid #f0f0f0; display: flex; justify-content: space-between; align-items: center; }
        .table-header h2 { font-size: 1.2rem; font-weight: 700; color: #333; }
        .table-header span { background: #28a745; color: white; padding: 4px 12px; border-radius: 30px; font-size: 0.7rem; }
        table { width: 100%; border-collapse: collapse; min-width: 1000px; }
        th { background: #f8f9fa; padding: 1rem; text-align: left; font-size: 0.7rem; text-transform: uppercase; color: #666; }
        td { padding: 1rem; border-bottom: 1px solid #e0e0e0; font-size: 0.85rem; }
        tr:hover { background: #f8f9fa; }
        .student-name { font-weight: 700; color: #333; }
        .student-reg { font-size: 0.7rem; color: #28a745; margin-top: 2px; }
        .badge { padding: 4px 10px; border-radius: 20px; font-size: 0.7rem; font-weight: 600; display: inline-block; }
        .badge.fully-paid { background: #d4edda; color: #155724; }
        .badge.partial { background: #fff3cd; color: #856404; }
        .badge.high-balance { background: #f8d7da; color: #721c24; }
        .badge.has-fines { background: #ffe5e5; color: #dc3545; }
        .badge.feedback-sent { background: #cce5ff; color: #004085; }
        .badge.partial-payment { background: #fff3cd; color: #856404; }
        .amount.positive { color: #28a745; font-weight: 700; }
        .amount.negative { color: #dc3545; font-weight: 700; }
        .btn { padding: 6px 12px; border: none; border-radius: 8px; font-size: 0.7rem; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-block; margin: 2px; }
        .btn-clear { background: #28a745; color: white; }
        .btn-feedback { background: #ffc107; color: #333; }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); justify-content: center; align-items: center; z-index: 1000; }
        .modal-content { background: white; border-radius: 24px; padding: 2rem; width: 90%; max-width: 500px; }
        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; }
        .close { font-size: 1.5rem; cursor: pointer; color: #999; }
        .form-group { margin-bottom: 1rem; }
        .form-group label { display: block; font-size: 0.7rem; font-weight: 600; color: #666; margin-bottom: 0.5rem; text-transform: uppercase; }
        .form-group input, .form-group textarea { width: 100%; padding: 10px; border: 2px solid #e0e0e0; border-radius: 10px; }
        .form-group textarea { min-height: 100px; resize: vertical; }
        .modal-footer { display: flex; gap: 1rem; justify-content: flex-end; margin-top: 1.5rem; }
        .submit-btn { background: #28a745; color: white; padding: 10px 20px; border: none; border-radius: 10px; cursor: pointer; }
        .cancel-btn { background: #6c757d; color: white; padding: 10px 20px; border: none; border-radius: 10px; cursor: pointer; }
        .message { padding: 1rem; border-radius: 12px; margin-bottom: 1.5rem; }
        .message.success { background: #d4edda; color: #155724; border-left: 4px solid #28a745; }
        .message.error { background: #f8d7da; color: #721c24; border-left: 4px solid #dc3545; }
        .empty-state { text-align: center; padding: 4rem; color: #999; }
        .feedback-note { background: #fff3cd; border-left: 4px solid #ffc107; padding: 10px; margin-top: 8px; font-size: 0.75rem; border-radius: 8px; }
        .refresh-note { text-align: center; margin-top: 1rem; font-size: 0.7rem; color: #999; }
        @media (max-width: 768px) { .container { padding: 0 1rem; } .stats-grid { grid-template-columns: repeat(2, 1fr); } .filters { flex-direction: column; } }
    </style>
</head>
<body>
    <nav class="navbar">
        <div class="logo"><div class="logo-icon"><i class="fas fa-coins"></i></div><h1>ClearanceFinance</h1></div>
        <div class="user-info">
            <div class="user-details"><div class="user-name"><?php echo htmlspecialchars($_SESSION['name']); ?></div><div class="user-role">Financial Administrator</div></div>
            <a href="logout.php" class="logout-btn"><i class="fas fa-sign-out-alt"></i> Logout</a>
        </div>
    </nav>

    <div class="container">
        <div class="dashboard-header">
            <h1><i class="fas fa-chart-line"></i> Finance Clearance Dashboard</h1>
            <p>Students appear here after Academic and other departments. Clear only when total due is ZERO.</p>
        </div>

        <?php if (isset($_SESSION['success'])): ?>
            <div class="message success"><i class="fas fa-check-circle"></i> ✅ <?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
        <?php endif; ?>
        <?php if (isset($_SESSION['error'])): ?>
            <div class="message error"><i class="fas fa-exclamation-circle"></i> ❌ <?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
        <?php endif; ?>

        <div class="stats-grid">
            <div class="stat-card"><div class="stat-icon"><i class="fas fa-clock"></i></div><div class="stat-number"><?php echo $stats['total_pending']; ?></div><div class="stat-label">PENDING CLEARANCE</div></div>
            <div class="stat-card"><div class="stat-icon"><i class="fas fa-check-circle"></i></div><div class="stat-number"><?php echo $stats['fully_paid']; ?></div><div class="stat-label">FULLY PAID (DUE = 0)</div></div>
            <div class="stat-card"><div class="stat-icon"><i class="fas fa-exclamation-triangle"></i></div><div class="stat-number"><?php echo $stats['has_fines']; ?></div><div class="stat-label">HAS FINES</div></div>
            <div class="stat-card"><div class="stat-icon"><i class="fas fa-paper-plane"></i></div><div class="stat-number"><?php echo $stats['feedback_sent']; ?></div><div class="stat-label">FEEDBACK SENT</div></div>
            <div class="stat-card"><div class="stat-icon"><i class="fas fa-hand-holding-usd"></i></div><div class="stat-number"><?php echo $stats['partial_payment']; ?></div><div class="stat-label">PARTIAL PAYMENTS</div></div>
        </div>

        <div class="filters">
            <div class="filter-group"><label>Filter</label><select onchange="window.location.href='?status='+this.value+'&search=<?php echo urlencode($search); ?>'">
                <option value="all" <?php echo $status_filter=='all'?'selected':''; ?>>All Students</option>
                <option value="cleared" <?php echo $status_filter=='cleared'?'selected':''; ?>>Fully Paid (Due = 0)</option>
                <option value="pending" <?php echo $status_filter=='pending'?'selected':''; ?>>Has Balance</option>
                <option value="feedback_sent" <?php echo $status_filter=='feedback_sent'?'selected':''; ?>>Feedback Sent</option>
                <option value="partial_payment" <?php echo $status_filter=='partial_payment'?'selected':''; ?>>Partial Payments</option>
            </select></div>
            <form method="GET" style="display: flex; gap: 10px; flex:1;"><input type="hidden" name="status" value="<?php echo $status_filter; ?>"><div class="filter-group"><label>Search</label><input type="text" name="search" placeholder="Reg No. or Name..." value="<?php echo htmlspecialchars($search); ?>"></div><button type="submit" class="search-btn"><i class="fas fa-search"></i> Search</button></form>
        </div>

        <div class="table-container">
            <div class="table-header"><h2><i class="fas fa-users"></i> Students Awaiting Finance Clearance</h2><span><?php echo count($pending_students); ?> students</span></div>
            <?php if (count($pending_students) > 0): ?>
            <div style="overflow-x: auto;">
                <table>
                    <thead>
                        <tr><th>Student</th><th>Programme</th><th>Fees Paid</th><th>Balance</th><th>Fines</th><th>Total Due</th><th>Last Payment</th><th>Status</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($pending_students as $s): 
                        $has_fines = (($s['library_fine'] ?? 0) > 0) || (($s['sports_fine'] ?? 0) > 0) || (($s['store_fine'] ?? 0) > 0) || (($s['hostel_fine'] ?? 0) > 0);
                        $fully_paid = ($s['total_due'] == 0);
                        $feedback_sent = ($s['finance_status'] == 'rejected');
                        $partial_payment = ($s['payment_status'] == 'partial');
                        $badge_class = $fully_paid ? 'fully-paid' : ($feedback_sent ? 'feedback-sent' : ($partial_payment ? 'partial-payment' : ($has_fines ? 'has-fines' : 'partial')));
                        $badge_text = $fully_paid ? 'READY TO CLEAR' : ($feedback_sent ? 'Feedback Sent' : ($partial_payment ? 'Partial Payment' : ($has_fines ? 'Has Fines' : 'Has Balance')));
                    ?>
                        <tr>
                            <td><div class="student-name"><?php echo htmlspecialchars($s['first_name'] . ' ' . $s['last_name']); ?></div><div class="student-reg"><?php echo htmlspecialchars($s['reg_number']); ?></div></td>
                            <td><?php echo htmlspecialchars(substr($s['course'], 0, 30)); ?></td>
                            <td>KES <?php echo number_format($s['paid_fees']); ?></td>
                            <td class="amount <?php echo $s['balance'] > 0 ? 'negative' : 'positive'; ?>">KES <?php echo number_format($s['balance']); ?></td>
                            <td><?php if($has_fines): ?><span class="badge has-fines">Has Fines</span><?php else: ?><span class="text-success">No fines</span><?php endif; ?></td>
                            <td class="amount <?php echo $s['total_due'] == 0 ? 'positive' : 'negative'; ?>"><strong>KES <?php echo number_format($s['total_due']); ?></strong></td>
                            <td><?php if ($s['last_payment_date']): ?><small><?php echo date('d M Y', strtotime($s['last_payment_date'])); ?></small><br><small>KES <?php echo number_format($s['last_payment_amount']); ?></small><?php else: ?><small class="text-muted">No payments yet</small><?php endif; ?></td>
                            <td><span class="badge <?php echo $badge_class; ?>"><?php echo $badge_text; ?></span></td>
                            <td>
                                <?php if ($fully_paid): ?>
                                    <form method="POST" style="display: inline;"><input type="hidden" name="action" value="clear_student"><input type="hidden" name="reg_number" value="<?php echo $s['reg_number']; ?>"><button type="submit" class="btn btn-clear" onclick="return confirm('Clear <?php echo addslashes($s['first_name']); ?>? Total due: KES 0')"><i class="fas fa-check"></i> Clear</button></form>
                                <?php else: ?>
                                    <button class="btn btn-feedback" onclick="openFeedbackModal('<?php echo $s['reg_number']; ?>', '<?php echo addslashes($s['first_name'] . ' ' . $s['last_name']); ?>', <?php echo $s['total_due']; ?>)"><i class="fas fa-paper-plane"></i> Send Feedback</button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php if ($feedback_sent && !empty($s['finance_remarks'])): ?>
                        <tr class="feedback-row"><td colspan="9"><div class="feedback-note"><i class="fas fa-info-circle"></i> <strong>Feedback already sent:</strong> <?php echo htmlspecialchars($s['finance_remarks']); ?></div></td></tr>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="empty-state"><i class="fas fa-check-circle"></i><h3>No students pending finance clearance</h3></div>
            <?php endif; ?>
        </div>

        <?php if (count($recently_cleared) > 0): ?>
        <div class="table-container">
            <div class="table-header"><h2><i class="fas fa-history"></i> Recently Cleared Students</h2><span>Last 10</span></div>
            <div style="overflow-x: auto;">
                <table>
                    <thead><tr><th>Reg Number</th><th>Student Name</th><th>Course</th><th>Total Due</th><th>Cleared Date</th></tr></thead>
                    <tbody>
                        <?php foreach ($recently_cleared as $rc): ?>
                        <tr><td><strong><?php echo htmlspecialchars($rc['reg_number']); ?></strong></td><td><?php echo htmlspecialchars($rc['first_name'] . ' ' . $rc['last_name']); ?></td><td><?php echo htmlspecialchars($rc['course']); ?></td><td class="amount positive">KES <?php echo number_format($rc['total_due']); ?></td><td><?php echo date('d M Y, H:i', strtotime($rc['updated_at'])); ?></td></tr>
                        <?php endforeach; ?>
                    </tbody>
                94
            </div>
        </div>
        <?php endif; ?>

        <div class="refresh-note"><i class="fas fa-sync-alt fa-spin"></i> Auto-refreshes every 30 seconds</div>
    </div>

    <!-- Feedback Modal -->
    <div id="feedbackModal" class="modal">
        <div class="modal-content">
            <div class="modal-header"><h3><i class="fas fa-paper-plane"></i> Send Feedback to Student</h3><span class="close" onclick="closeFeedbackModal()">&times;</span></div>
            <form method="POST">
                <div class="modal-body">
                    <div style="background:#e9ecef;padding:12px;border-radius:12px;margin-bottom:1rem"><strong>Student:</strong> <span id="modalStudentName"></span><br><strong>Total Due:</strong> KES <span id="modalTotalDue"></span></div>
                    <input type="hidden" name="action" value="send_feedback"><input type="hidden" name="reg_number" id="modalRegNumber">
                    <div class="form-group"><label>Amount Required</label><input type="number" name="amount_required" id="modalAmount" class="form-control" required><small class="text-muted">Enter the exact amount the student needs to pay</small></div>
                    <div class="form-group"><label>Feedback Message</label><textarea name="feedback_text" id="modalFeedback" class="form-control" rows="4" required placeholder="Explain why the student cannot be cleared and what they need to do..."></textarea></div>
                    <div class="alert alert-warning small mt-2"><i class="fas fa-info-circle"></i> This feedback will be sent to the student dashboard. The student will be able to make payment.</div>
                </div>
                <div class="modal-footer"><button type="button" class="cancel-btn" onclick="closeFeedbackModal()">Cancel</button><button type="submit" class="submit-btn"><i class="fas fa-send"></i> Send Feedback</button></div>
            </form>
        </div>
    </div>

    <script>
        function openFeedbackModal(regNumber, studentName, totalDue) {
            document.getElementById('feedbackModal').style.display = 'flex';
            document.getElementById('modalRegNumber').value = regNumber;
            document.getElementById('modalStudentName').innerText = studentName;
            document.getElementById('modalTotalDue').innerText = totalDue.toLocaleString();
            document.getElementById('modalAmount').value = totalDue;
            document.getElementById('modalFeedback').value = '';
        }
        function closeFeedbackModal() { document.getElementById('feedbackModal').style.display = 'none'; }
        window.onclick = function(event) { if (event.target == document.getElementById('feedbackModal')) closeFeedbackModal(); }
        setTimeout(function() { location.reload(); }, 30000);
    </script>
</body>
</html>