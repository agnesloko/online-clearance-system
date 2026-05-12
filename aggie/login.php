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

// Handle login form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $role = $_POST['role'];
    
    // For student role - login with registration number
    if ($role === 'student') {
        $reg_no = trim($_POST['reg_no']);
        
        if (empty($reg_no)) {
            $error = "Registration number is required!";
        } else {
            $stmt = $pdo->prepare("SELECT * FROM students WHERE reg_number = ?");
            $stmt->execute([$reg_no]);
            $student = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($student) {
                $_SESSION['user_id'] = $student['id'];
                $_SESSION['reg_number'] = $student['reg_number'];
                $_SESSION['name'] = $student['first_name'] . ' ' . $student['last_name'];
                $_SESSION['role'] = 'student';
                $_SESSION['email'] = $student['email'];
                $_SESSION['course'] = $student['course'];
                $_SESSION['faculty'] = $student['faculty'];
                
                header("Location: student_dashboard.php");
                exit();
            } else {
                $error = "Registration number not found! Please check and try again.";
            }
        }
    } 
    // For staff role - login with email and password
    else if ($role === 'staff') {
        $email = trim($_POST['email']);
        $user_password = trim($_POST['password']);
        
        if (empty($email) || empty($user_password)) {
            $error = "Email and password are required!";
        } else {
            // Query user from users table
            $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? AND is_active = 1");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$user) {
                $error = "Invalid email or user not found!";
            } elseif ($user_password !== $user['password']) {
                $error = "Invalid password!";
            } else {
                // Set session variables
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['name'] = $user['full_name'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['department_id'] = $user['department_id'];
                
                // Redirect based on department_id
                switch($user['department_id']) {
                    case 1: // Academic
                        header("Location: academics_dashboard.php");
                        break;
                    case 2: // Library
                        header("Location: library_dashboard.php");
                        break;
                    case 3: // ICT
                        header("Location: ict_dashboard.php");
                        break;
                    case 4: // Finance
                        header("Location: finance_dashboard.php");
                        break;
                    case 5: // Admissions
                        header("Location: admissions_dashboard.php");
                        break;
                    case 6: // Registrar
                        header("Location: registrar_dashboard.php");
                        break;
                    case 7: // Sports
                        header("Location: sports_dashboard.php");
                        break;
                    case 8: // Accommodation (Hostel)
                        header("Location: accommodation_dashboard.php");
                        break;
                    case 9: // Store
                        header("Location: store_dashboard.php");
                        break;
                    default:
                        header("Location: staff_dashboard.php");
                }
                exit();
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - University Clearance System</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, sans-serif;
        }

        body {
            min-height: 100vh;
            background: linear-gradient(135deg, #1976D2 0%, #0D47A1 100%);
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .login-container {
            background: white;
            max-width: 450px;
            width: 100%;
            padding: 40px;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
        }

        .logo {
            text-align: center;
            margin-bottom: 30px;
        }

        .logo h1 {
            color: #333;
            font-size: 24px;
            margin-top: 10px;
        }

        .logo p {
            color: #666;
            font-size: 14px;
            margin-top: 5px;
        }

        .logo-icon {
            width: 70px;
            height: 70px;
            background: linear-gradient(135deg, #1976D2, #0D47A1);
            border-radius: 50%;
            margin: 0 auto 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 30px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #555;
            font-weight: 500;
            font-size: 14px;
        }

        .form-group select, 
        .form-group input {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 15px;
            transition: all 0.3s;
            background: white;
        }

        .form-group select {
            cursor: pointer;
            appearance: none;
            background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right 15px center;
            background-size: 15px;
        }

        .form-group select:focus,
        .form-group input:focus {
            border-color: #1976D2;
            outline: none;
            box-shadow: 0 0 0 3px rgba(25, 118, 210, 0.1);
        }

        .form-group input::placeholder {
            color: #999;
        }

        .login-btn {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, #1976D2, #0D47A1);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            margin-top: 10px;
        }

        .login-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(25, 118, 210, 0.4);
        }

        .error-message {
            background: #fee;
            color: #c33;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
            text-align: center;
            border: 1px solid #fcc;
        }

        .role-hint {
            font-size: 12px;
            color: #1976D2;
            margin-top: 5px;
        }

        .staff-fields {
            display: none;
            animation: slideDown 0.3s ease;
        }

        .student-fields {
            display: block;
            animation: slideDown 0.3s ease;
        }

        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .password-toggle {
            position: absolute;
            right: 15px;
            top: 40px;
            cursor: pointer;
            color: #999;
        }

        .position-relative {
            position: relative;
        }
        
        .staff-credentials {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 12px;
            margin-top: 20px;
            font-size: 12px;
            border: 1px solid #e0e0e0;
        }
        
        .staff-credentials h4 {
            font-size: 13px;
            margin-bottom: 8px;
            color: #1976D2;
        }
        
        .staff-credentials ul {
            margin-bottom: 0;
            padding-left: 20px;
        }
        
        .staff-credentials li {
            margin-bottom: 4px;
            color: #666;
        }
        
        .staff-credentials strong {
            color: #333;
        }
    </style>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <div class="login-container">
        <div class="logo">
            <div class="logo-icon">🎓</div>
            <h1>University Clearance System</h1>
            <p>Login to access your dashboard</p>
        </div>

        <?php if (isset($error)): ?>
            <div class="error-message">
                ❌ <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="" id="loginForm">
            <div class="form-group">
                <label for="role">Select Role</label>
                <select id="role" name="role" required onchange="toggleFields()">
                    <option value="" disabled selected>-- Choose your role --</option>
                    <option value="student">🎓 Student</option>
                    <option value="staff">👔 Staff</option>
                </select>
            </div>

            <!-- Student Fields -->
            <div id="studentFields" class="student-fields">
                <div class="form-group">
                    <label for="reg_no">Registration Number</label>
                    <input type="text" 
                           id="reg_no" 
                           name="reg_no" 
                           placeholder="e.g., G126/001/2022, EDS/001/2022" 
                           value="<?php echo isset($_POST['reg_no']) ? htmlspecialchars($_POST['reg_no']) : ''; ?>">
                    <div class="role-hint">
                        <i class="fas fa-info-circle"></i> Enter your registration number
                    </div>
                </div>
            </div>

            <!-- Staff Fields -->
            <div id="staffFields" class="staff-fields">
                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" 
                           id="email" 
                           name="email" 
                           placeholder="Enter your registered email address"
                           value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>">
                    <div class="role-hint">
                        <i class="fas fa-info-circle"></i> Use your staff email address
                    </div>
                </div>

                <div class="form-group position-relative">
                    <label for="password">Password</label>
                    <input type="password" 
                           id="password" 
                           name="password" 
                           placeholder="Enter your password">
                    <i class="fas fa-eye password-toggle" id="togglePassword"></i>
                </div>
                
                <div class="staff-credentials">
                    <h4><i class="fas fa-key"></i> Department Credentials:</h4>
                    <ul>
                        <li><strong>Academic:</strong> academic.officer@university.edu / acad123</li>
                        <li><strong>Library:</strong> library.officer@university.edu / lib123</li>
                        <li><strong>Finance:</strong> finance.officer@university.edu / fin123</li>
                        <li><strong>Admissions:</strong> admissions.officer@university.edu / adm123</li>
                        <li><strong>Registrar:</strong> registrar@university.edu / reg123</li>
                        <li><strong>Sports:</strong> sports.officer@university.edu / sports123</li>
                        <li><strong>Accommodation:</strong> accommodation.officer@university.edu / hostel123</li>
                        <li><strong>Store:</strong> store.officer@university.edu / store123</li>
                       
                    </ul>
                </div>
            </div>

            <button type="submit" class="login-btn">
                <i class="fas fa-sign-in-alt"></i> Login to Dashboard
            </button>
        </form>
    </div>

    <script>
        // Toggle password visibility
        const togglePassword = document.getElementById('togglePassword');
        const passwordInput = document.getElementById('password');
        
        if (togglePassword && passwordInput) {
            togglePassword.addEventListener('click', function() {
                const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
                passwordInput.setAttribute('type', type);
                this.classList.toggle('fa-eye');
                this.classList.toggle('fa-eye-slash');
            });
        }

        function toggleFields() {
            const role = document.getElementById('role').value;
            const studentFields = document.getElementById('studentFields');
            const staffFields = document.getElementById('staffFields');
            const regNoInput = document.getElementById('reg_no');
            const emailInput = document.getElementById('email');
            const passwordInput = document.getElementById('password');
            
            if (role === 'student') {
                // Show student fields, hide staff fields
                studentFields.style.display = 'block';
                staffFields.style.display = 'none';
                
                // Set required attributes
                if (regNoInput) regNoInput.required = true;
                if (emailInput) emailInput.required = false;
                if (passwordInput) passwordInput.required = false;
                
                // Clear staff fields
                if (emailInput) emailInput.value = '';
                if (passwordInput) passwordInput.value = '';
                
            } else if (role === 'staff') {
                // Show staff fields, hide student fields
                studentFields.style.display = 'none';
                staffFields.style.display = 'block';
                
                // Set required attributes
                if (regNoInput) regNoInput.required = false;
                if (emailInput) emailInput.required = true;
                if (passwordInput) passwordInput.required = true;
                
                // Clear student field
                if (regNoInput) regNoInput.value = '';
            }
        }

        // Auto-uppercase registration number for students
        const regNoInput = document.getElementById('reg_no');
        if (regNoInput) {
            regNoInput.addEventListener('input', function() {
                const role = document.getElementById('role').value;
                if (role === 'student') {
                    this.value = this.value.toUpperCase();
                }
            });
        }

        // Form validation
        const loginForm = document.getElementById('loginForm');
        if (loginForm) {
            loginForm.addEventListener('submit', function(e) {
                const role = document.getElementById('role').value;
                
                if (!role) {
                    e.preventDefault();
                    alert('Please select your role');
                    return;
                }
                
                if (role === 'student') {
                    const regNo = document.getElementById('reg_no').value.trim();
                    if (!regNo) {
                        e.preventDefault();
                        alert('Please enter your registration number');
                        return;
                    }
                    
                    // Basic registration number format check
                    const regNoPattern = /^[A-Z0-9\/]+$/;
                    if (!regNoPattern.test(regNo)) {
                        e.preventDefault();
                        alert('Please enter a valid registration number (e.g., G126/001/2022, EDS/001/2022)');
                        return;
                    }
                } 
                else if (role === 'staff') {
                    const email = document.getElementById('email').value.trim();
                    const password = document.getElementById('password').value.trim();
                    
                    if (!email) {
                        e.preventDefault();
                        alert('Please enter your email address');
                        return;
                    }
                    
                    if (!password) {
                        e.preventDefault();
                        alert('Please enter your password');
                        return;
                    }
                    
                    // Email format validation
                    const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                    if (!emailPattern.test(email)) {
                        e.preventDefault();
                        alert('Please enter a valid email address');
                        return;
                    }
                }
            });
        }

        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            const role = document.getElementById('role').value;
            if (role) {
                toggleFields();
            }
        });
    </script>
</body>
</html>