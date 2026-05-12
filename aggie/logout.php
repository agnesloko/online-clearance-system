<?php
session_start();

// Include database connection if you want to log logout time
$host = 'localhost';
$dbname = 'Clearance';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Log logout time if user was logged in (optional)
    if (isset($_SESSION['user_id'])) {
        $stmt = $pdo->prepare("
            INSERT INTO user_logs (user_id, action, ip_address, timestamp) 
            VALUES (?, 'logout', ?, NOW())
        ");
        $stmt->execute([$_SESSION['user_id'], $_SERVER['REMOTE_ADDR']]);
    }
} catch(PDOException $e) {
    // Silently fail - don't interrupt logout process
}

// Get user role for redirect message (optional)
$role = $_SESSION['role'] ?? 'guest';

// Clear all session variables
$_SESSION = array();

// Delete the session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Destroy the session
session_destroy();

// Redirect based on role or just to login
$redirect_url = "login.php";

// You can add role-specific logout messages
switch($role) {
    case 'admin':
        $redirect_url = "login.php?logout=admin";
        break;
    case 'student':
        $redirect_url = "login.php?logout=student";
        break;
    case 'financial_admin':
        $redirect_url = "login.php?logout=finance";
        break;
    case 'ict':
        $redirect_url = "login.php?logout=ict";
        break;
    case 'librarian':
        $redirect_url = "login.php?logout=librarian";
        break;
    default:
        $redirect_url = "login.php?logout=success";
}

header("Location: " . $redirect_url);
exit();
?>