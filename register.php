<?php
// register.php
require_once 'db.php';

// Check if user is already logged in
if (is_logged_in()) {
    header("Location: dashboard.php");
    exit();
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = sanitize_input($_POST['username']);
    $email = sanitize_input($_POST['email']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $full_name = sanitize_input($_POST['full_name']);
    $role = sanitize_input($_POST['role'] ?? 'student');
    
    // Validate input
    $errors = [];
    
    if (empty($username) || empty($email) || empty($password) || empty($confirm_password) || empty($full_name)) {
        $errors[] = "All fields are required!";
    }
    
    if (strlen($username) < 3) {
        $errors[] = "Username must be at least 3 characters!";
    }
    
    if (strlen($password) < 6) {
        $errors[] = "Password must be at least 6 characters!";
    }
    
    if ($password !== $confirm_password) {
        $errors[] = "Passwords do not match!";
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Invalid email format!";
    }
    
    // Check if username exists
    if (username_exists($username, $conn)) {
        $errors[] = "Username already taken!";
    }
    
    // Check if email exists
    if (email_exists($email, $conn)) {
        $errors[] = "Email already registered!";
    }
    
    if (empty($errors)) {
        // Hash password
        $password_hash = password_hash($password, PASSWORD_DEFAULT);
        
        // Insert user
        $stmt = $conn->prepare("INSERT INTO users (username, email, password_hash, full_name, role) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("sssss", $username, $email, $password_hash, $full_name, $role);
        
        if ($stmt->execute()) {
            $user_id = $stmt->insert_id;
            
            // Create role-specific record
            if ($role === 'student') {
                $index_number = 'STU' . str_pad($user_id, 5, '0', STR_PAD_LEFT);
                $class = sanitize_input($_POST['class'] ?? 'Not Assigned');
                $student_stmt = $conn->prepare("INSERT INTO students (user_id, index_number, class) VALUES (?, ?, ?)");
                $student_stmt->bind_param("iss", $user_id, $index_number, $class);
                $student_stmt->execute();
                $student_stmt->close();
            // } elseif ($role === 'teacher') {
            //     $specialty = sanitize_input($_POST['specialty'] ?? 'General');
            //     $teacher_stmt = $conn->prepare("INSERT INTO teachers (user_id, specialty) VALUES (?, ?)");
            //     $teacher_stmt->bind_param("is", $user_id, $specialty);
            //     $teacher_stmt->execute();
            //     $teacher_stmt->close();
            }
            
            $stmt->close();
            
            // Redirect to login with success message
            header("Location: login.php?registered=1");
            exit();
        } else {
            $error = "Registration failed. Please try again!";
        }
    } else {
        $error = implode("<br>", $errors);
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - School Management System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- <link rel="stylesheet" href="style.css"> -->
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }
        .register-container {
            width: 100%;
            max-width: 500px;
            animation: slideUp 0.5s ease;
        }
        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        .logo {
            text-align: center;
            margin-bottom: 30px;
            color: white;
        }
        .logo i {
            font-size: 4rem;
            margin-bottom: 10px;
        }
        .logo h1 {
            font-size: 1.8rem;
            margin: 0;
        }
        .register-card {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }
        .register-header {
            text-align: center;
            margin-bottom: 30px;
        }
        .register-header h2 {
            color: #2c3e50;
            margin: 0;
            font-size: 1.5rem;
        }
        .register-header p {
            color: #666;
            margin-top: 5px;
            font-size: 0.9rem;
        }
        .alert {
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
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
        .alert-danger {
            background: #fee;
            border: 1px solid #fcc;
            color: #c00;
        }
        .form-group {
            margin-bottom: 20px;
        }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #333;
            font-weight: 600;
            font-size: 0.9rem;
        }
        .input-with-icon {
            position: relative;
        }
        .input-with-icon i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #666;
        }
        .input-with-icon input,
        .input-with-icon select {
            width: 85%;
            padding: 12px 15px 12px 45px;
            border: 2px solid #ddd;
            border-radius: 8px;
            font-size: 1rem;
            transition: border-color 0.3s;
        }
        .input-with-icon input:focus,
        .input-with-icon select:focus {
            outline: none;
            border-color: #3498db;
        }
        .role-selection {
            display: flex;
            gap: 10px;
            margin-top: 10px;
        }
        .role-option {
            flex: 1;
            text-align: center;
            padding: 15px;
            border: 2px solid #ddd;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s;
        }
        .role-option:hover {
            border-color: #3498db;
            background: #f8f9fa;
        }
        .role-option.selected {
            border-color: #3498db;
            background: #3498db;
            color: white;
        }
        .role-option i {
            font-size: 1.5rem;
            margin-bottom: 8px;
        }
        .role-fields {
            display: none;
            margin-top: 20px;
            animation: fadeIn 0.5s ease;
        }
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        .btn-register {
            width: 100%;
            padding: 12px;
            background: linear-gradient(135deg, #2ecc71 0%, #27ae60 100%);
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            transition: transform 0.3s;
            margin-top: 10px;
        }
        .btn-register:hover {
            transform: translateY(-2px);
        }
        .register-footer {
            text-align: center;
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid #eee;
        }
        .register-footer p {
            color: #666;
            margin-bottom: 10px;
        }
        .btn-login {
            width: 100%;
            padding: 10px;
            background: #f8f9fa;
            color: #333;
            border: 2px solid #ddd;
            border-radius: 8px;
            font-size: 0.9rem;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: all 0.3s;
            text-decoration: none;
        }
        .btn-login:hover {
            background: #e9ecef;
            border-color: #3498db;
            color: #3498db;
        }
        .password-toggle {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: #666;
        }
        .form-navigation {
            display: flex;
            justify-content: space-between;
            margin-top: 20px;
        }
        .btn-secondary {
            padding: 10px 20px;
            background: #95a5a6;
            color: white;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .btn-secondary:hover {
            background: #7f8c8d;
        }
    </style>
</head>
<body>
    <div class="logo">
        <i class="fas fa-graduation-cap"></i>
        <h1>School Management System</h1>
    </div>

    <div class="register-container">
        <div class="register-card">
            <div class="register-header">
                <h2><i class="fas fa-user-plus"></i> Create Account</h2>
                <p>Join our school management system</p>
            </div>
            
            <?php if ($error): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-circle"></i>
                    <span><?php echo $error; ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="" id="registerForm">
                <div class="form-group">
                    <label for="username">Username *</label>
                    <div class="input-with-icon">
                        <i class="fas fa-user"></i>
                        <input type="text" 
                               id="username" 
                               name="username" 
                               required
                               placeholder="Choose a username (min. 6 chars)"
                               value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>"
                               minlength="3">
                    </div>
                </div>

                <div class="form-group">
                    <label for="email">Email Address *</label>
                    <div class="input-with-icon">
                        <i class="fas fa-envelope"></i>
                        <input type="email" 
                               id="email" 
                               name="email" 
                               required
                               placeholder="Enter your email"
                               value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label for="full_name">Full Name *</label>
                    <div class="input-with-icon">
                        <i class="fas fa-id-card"></i>
                        <input type="text" 
                               id="full_name" 
                               name="full_name" 
                               required
                               placeholder="Enter your full name"
                               value="<?php echo isset($_POST['full_name']) ? htmlspecialchars($_POST['full_name']) : ''; ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label for="password">Password *</label>
                    <div class="input-with-icon">
                        <i class="fas fa-lock"></i>
                        <input type="password" 
                               id="password" 
                               name="password" 
                               required
                               placeholder="Create password (min. 6 chars)"
                               minlength="6">
                        <span class="password-toggle" onclick="togglePassword('password')">
                            <!-- <i class="fas fa-eye"></i> -->
                        </span>
                    </div>
                </div>

                <div class="form-group">
                    <label for="confirm_password">Confirm Password *</label>
                    <div class="input-with-icon">
                        <i class="fas fa-lock"></i>
                        <input type="password" 
                               id="confirm_password" 
                               name="confirm_password" 
                               required
                               placeholder="Confirm your password">
                        <span class="password-toggle" onclick="togglePassword('confirm_password')">
                            <!-- <i class="fas fa-eye"></i> -->
                        </span>
                    </div>
                    <small id="passwordMatch" style="display: none; color: green;">
                        <i class="fas fa-check"></i> Passwords match
                    </small>
                </div>

                <div class="form-group">
                    <label>Select Role *</label>
                    <div class="role-selection">
                        <div class="role-option" data-role="student">
                            <i class="fas fa-user-graduate"></i>
                            <div>Student</div>
                        </div>
                        <!-- <div class="role-option" data-role="teacher">
                            <i class="fas fa-chalkboard-teacher"></i>
                            <div>Teacher</div>
                        </div>
                    </div> -->
                    <input type="hidden" id="role" name="role" value="student" required>
                </div>

                <div id="studentFields" class="role-fields">
                    <div class="form-group">
                        <label for="class">Class</label>
                        <div class="input-with-icon">
                            <i class="fas fa-users"></i>
                            <input type="text" 
                                   id="class" 
                                   name="class" 
                                   placeholder="e.g., Basic 1-JHS 3"
                                   value="<?php echo isset($_POST['class']) ? htmlspecialchars($_POST['class']) : ''; ?>">
                        </div>
                    </div>
                </div>

                <div id="teacherFields" class="role-fields">
                    <div class="form-group">
                        <label for="specialty">Specialty</label>
                        <div class="input-with-icon">
                            <i class="fas fa-book"></i>
                            <input type="text" 
                                   id="specialty" 
                                   name="specialty" 
                                   placeholder="e.g., Mathematics"
                                   value="<?php echo isset($_POST['specialty']) ? htmlspecialchars($_POST['specialty']) : ''; ?>">
                        </div>
                    </div>
                </div>

                <button type="submit" class="btn-register">
                    <i class="fas fa-user-plus"></i> Create Account
                </button>
            </form>

            <div class="register-footer">
                <p>Already have an account?</p>
                <a href="login.php" class="btn-login">
                    <i class="fas fa-sign-in-alt"></i> Login to Your Account
                </a>
            </div>
        </div>
    </div>

    <script>
        // Role selection
        document.querySelectorAll('.role-option').forEach(option => {
            option.addEventListener('click', function() {
                document.querySelectorAll('.role-option').forEach(o => o.classList.remove('selected'));
                this.classList.add('selected');
                document.getElementById('role').value = this.dataset.role;
                showRoleFields();
            });
        });

        function showRoleFields() {
            const role = document.getElementById('role').value;
            document.getElementById('studentFields').style.display = 'none';
            document.getElementById('teacherFields').style.display = 'none';
            
            if (role === 'student') {
                document.getElementById('studentFields').style.display = 'block';
            } else if (role === 'teacher') {
                document.getElementById('teacherFields').style.display = 'block';
            }
        }

        // Initialize with student selected
        document.querySelector('.role-option[data-role="student"]').classList.add('selected');
        showRoleFields();

        // Password toggle
        function togglePassword(fieldId) {
            const field = document.getElementById(fieldId);
            const icon = field.nextElementSibling.querySelector('i');
            
            if (field.type === 'password') {
                field.type = 'text';
                icon.className = 'fas fa-eye-slash';
            } else {
                field.type = 'password';
                icon.className = 'fas fa-eye';
            }
        }

        // Password confirmation check
        document.getElementById('confirm_password').addEventListener('input', function() {
            const password = document.getElementById('password').value;
            const confirm = this.value;
            const match = document.getElementById('passwordMatch');
            
            if (confirm === '') {
                match.style.display = 'none';
            } else if (password === confirm) {
                match.style.display = 'block';
            } else {
                match.style.display = 'none';
            }
        });

        // Form validation
        document.getElementById('registerForm').addEventListener('submit', function(e) {
            const username = document.getElementById('username').value;
            const password = document.getElementById('password').value;
            const confirm = document.getElementById('confirm_password').value;
            
            if (username.length < 6) {
                alert('Username must be at least 3 characters!');
                e.preventDefault();
                return false;
            }
            
            if (password.length < 8) {
                alert('Password must be at least 6 characters!');
                e.preventDefault();
                return false;
            }
            
            if (password !== confirm) {
                alert('Passwords do not match!');
                e.preventDefault();
                return false;
            }
            
            return true;
        });
    </script>
</body>
</html>