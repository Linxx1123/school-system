<?php
// edit_profile.php
require_once 'db.php';

// Check if user is logged in
if (!is_logged_in()) {
    header("Location: login.php");
    exit();
}

// Get user info
$user_id = $_SESSION['user_id'];
$username = $_SESSION['username'];
$full_name = $_SESSION['full_name'];
$role = $_SESSION['role'];

// Get user data
$user_info = get_user_info($user_id, $conn);
$user_data = [];

if ($role === 'student') {
    $user_data = get_student_info($user_id, $conn);
} elseif ($role === 'teacher') {
    $user_data = get_teacher_info($user_id, $conn);
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = sanitize_input($_POST['full_name']);
    $email = sanitize_input($_POST['email']);
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    // Get role-specific fields
    $class = sanitize_input($_POST['class'] ?? '');
    $specialty = sanitize_input($_POST['specialty'] ?? '');
    
    $errors = [];
    
    // Validate full name
    if (empty($full_name)) {
        $errors[] = "Full name is required";
    }
    
    // Validate email
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Valid email is required";
    }
    
    // Check if email is already taken by another user
    $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
    $stmt->bind_param("si", $email, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $errors[] = "Email is already registered by another user";
    }
    $stmt->close();
    
    // Password change validation
    if (!empty($current_password) || !empty($new_password) || !empty($confirm_password)) {
        if (empty($current_password)) {
            $errors[] = "Current password is required to change password";
        } elseif (!password_verify($current_password, $user_info['password_hash'])) {
            $errors[] = "Current password is incorrect";
        } elseif (strlen($new_password) < 6) {
            $errors[] = "New password must be at least 6 characters";
        } elseif ($new_password !== $confirm_password) {
            $errors[] = "New passwords do not match";
        }
    }
    
    if (empty($errors)) {
        // Start transaction
        $conn->begin_transaction();
        
        try {
            // Update user table
            if (!empty($new_password)) {
                $password_hash = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE users SET full_name = ?, email = ?, password_hash = ? WHERE id = ?");
                $stmt->bind_param("sssi", $full_name, $email, $password_hash, $user_id);
            } else {
                $stmt = $conn->prepare("UPDATE users SET full_name = ?, email = ? WHERE id = ?");
                $stmt->bind_param("ssi", $full_name, $email, $user_id);
            }
            
            if ($stmt->execute()) {
                // Update role-specific table
                if ($role === 'student' && !empty($user_data)) {
                    $stmt2 = $conn->prepare("UPDATE students SET class = ? WHERE user_id = ?");
                    $stmt2->bind_param("si", $class, $user_id);
                    $stmt2->execute();
                    $stmt2->close();
                } elseif ($role === 'teacher' && !empty($user_data)) {
                    $stmt2 = $conn->prepare("UPDATE teachers SET specialty = ? WHERE user_id = ?");
                    $stmt2->bind_param("si", $specialty, $user_id);
                    $stmt2->execute();
                    $stmt2->close();
                }
                
                // Update session variables
                $_SESSION['full_name'] = $full_name;
                
                $conn->commit();
                $success = "Profile updated successfully!";
                
                // Refresh user data
                $user_info = get_user_info($user_id, $conn);
                if ($role === 'student') {
                    $user_data = get_student_info($user_id, $conn);
                } elseif ($role === 'teacher') {
                    $user_data = get_teacher_info($user_id, $conn);
                }
                
            } else {
                throw new Exception("Failed to update profile");
            }
            
            $stmt->close();
            
        } catch (Exception $e) {
            $conn->rollback();
            $error = $e->getMessage();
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
    <title>Edit Profile - School Management System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="style.css">
    <style>
        .profile-header {
            background: linear-gradient(135deg, #3498db 0%, #2980b9 100%);
            color: white;
            padding: 2rem;
            border-radius: 10px;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 20px;
        }
        
        .profile-avatar {
            width: 100px;
            height: 100px;
            background: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3rem;
            color: #3498db;
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }
        
        .profile-info h1 {
            margin: 0 0 10px 0;
            color: white;
        }
        
        .profile-info p {
            margin: 0;
            opacity: 0.9;
        }
        
        .form-tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 2rem;
            border-bottom: 2px solid #eee;
            padding-bottom: 10px;
        }
        
        .tab-btn {
            padding: 10px 20px;
            background: none;
            border: none;
            border-radius: 5px;
            font-weight: 600;
            cursor: pointer;
            color: #666;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
        }
        
        .tab-btn.active {
            background: #3498db;
            color: white;
        }
        
        .tab-btn:hover:not(.active) {
            background: #f8f9fa;
        }
        
        .tab-content {
            display: none;
            animation: fadeIn 0.5s ease;
        }
        
        .tab-content.active {
            display: block;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        .form-section {
            background: white;
            border-radius: 10px;
            padding: 2rem;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            margin-bottom: 2rem;
        }
        
        .form-section h3 {
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid #eee;
            color: #2c3e50;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .password-requirements {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            margin-top: 20px;
            border-left: 4px solid #3498db;
        }
        
        .password-requirements h4 {
            margin: 0 0 10px 0;
            color: #2c3e50;
            font-size: 0.9rem;
        }
        
        .password-requirements ul {
            margin: 0;
            padding-left: 20px;
            font-size: 0.9rem;
            color: #666;
        }
        
        .form-actions {
            display: flex;
            gap: 15px;
            justify-content: flex-end;
            margin-top: 2rem;
            padding-top: 2rem;
            border-top: 2px solid #eee;
        }
        
        .avatar-upload {
            display: flex;
            align-items: center;
            gap: 20px;
            margin-bottom: 2rem;
        }
        
        .avatar-preview {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            overflow: hidden;
            border: 3px solid #3498db;
            background: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .avatar-preview i {
            font-size: 4rem;
            color: #3498db;
        }
        
        .avatar-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .upload-controls {
            flex: 1;
        }
        
        .upload-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            background: #3498db;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            margin-right: 10px;
        }
        
        .remove-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            background: #e74c3c;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
        }
        
        .file-input {
            display: none;
        }
        
        .current-info {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            margin-top: 10px;
            font-size: 0.9rem;
            color: #666;
        }
        
        .current-info strong {
            color: #2c3e50;
        }
    </style>
</head>
<body>
    <header>
        <div class="container header-container">
            <div class="logo">
                <i class="fas fa-graduation-cap"></i>
                <span>School Management System</span>
            </div>
            <nav class="nav-links">
                <div class="user-info">
                    <i class="fas fa-user-circle"></i>
                    <span><?php echo htmlspecialchars($full_name); ?> 
                    <span class="role-badge role-<?php echo $role; ?>">
                        <i class="fas fa-user-tag"></i>
                        <?php echo ucfirst($role); ?>
                    </span></span>
                </div>
                <a href="dashboard.php">
                    <i class="fas fa-home"></i> Dashboard
                </a>
                <a href="logout.php">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </nav>
        </div>
    </header>

    <main>
        <div class="container">
            <div class="profile-header">
                <div class="profile-avatar">
                    <i class="fas fa-user"></i>
                </div>
                <div class="profile-info">
                    <h1><i class="fas fa-user-edit"></i> Edit Profile</h1>
                    <p>Update your personal information and settings</p>
                </div>
            </div>
            
            <?php if ($error): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-circle"></i>
                    <span><?php echo $error; ?></span>
                </div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i>
                    <span><?php echo $success; ?></span>
                </div>
            <?php endif; ?>

            <div class="form-tabs">
                <button class="tab-btn active" data-tab="personal">
                    <i class="fas fa-user"></i> Personal Info
                </button>
                <button class="tab-btn" data-tab="security">
                    <i class="fas fa-shield-alt"></i> Security
                </button>
                <button class="tab-btn" data-tab="role-info">
                    <i class="fas fa-id-card"></i> Role Information
                </button>
            </div>

            <form method="POST" action="" enctype="multipart/form-data" id="profileForm">
                <!-- Personal Information Tab -->
                <div class="tab-content active" id="personal-tab">
                    <div class="form-section">
                        <h3><i class="fas fa-user-circle"></i> Basic Information</h3>
                        
                        <div class="form-group">
                            <label for="full_name">
                                <i class="fas fa-id-card"></i> Full Name *
                            </label>
                            <input type="text" 
                                   id="full_name" 
                                   name="full_name" 
                                   class="form-control" 
                                   required
                                   value="<?php echo htmlspecialchars($user_info['full_name'] ?? ''); ?>"
                                   placeholder="Enter your full name">
                        </div>

                        <div class="form-group">
                            <label for="email">
                                <i class="fas fa-envelope"></i> Email Address *
                            </label>
                            <input type="email" 
                                   id="email" 
                                   name="email" 
                                   class="form-control" 
                                   required
                                   value="<?php echo htmlspecialchars($user_info['email'] ?? ''); ?>"
                                   placeholder="Enter your email address">
                        </div>

                        <div class="form-group">
                            <label for="username">
                                <i class="fas fa-user"></i> Username
                            </label>
                            <input type="text" 
                                   id="username" 
                                   class="form-control" 
                                   value="<?php echo htmlspecialchars($user_info['username'] ?? ''); ?>"
                                   readonly
                                   style="background: #f8f9fa;">
                            <div class="current-info">
                                <i class="fas fa-info-circle"></i> Username cannot be changed
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Security Tab -->
                <div class="tab-content" id="security-tab">
                    <div class="form-section">
                        <h3><i class="fas fa-lock"></i> Change Password</h3>
                        
                        <div class="form-group">
                            <label for="current_password">
                                <i class="fas fa-key"></i> Current Password
                            </label>
                            <div class="input-with-icon">
                                <i class="fas fa-lock"></i>
                                <input type="password" 
                                       id="current_password" 
                                       name="current_password" 
                                       class="form-control" 
                                       placeholder="Enter current password">
                                <button type="button" class="password-toggle" data-target="current_password">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="new_password">
                                <i class="fas fa-key"></i> New Password
                            </label>
                            <div class="input-with-icon">
                                <i class="fas fa-lock"></i>
                                <input type="password" 
                                       id="new_password" 
                                       name="new_password" 
                                       class="form-control" 
                                       placeholder="Enter new password">
                                <button type="button" class="password-toggle" data-target="new_password">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="confirm_password">
                                <i class="fas fa-key"></i> Confirm New Password
                            </label>
                            <div class="input-with-icon">
                                <i class="fas fa-lock"></i>
                                <input type="password" 
                                       id="confirm_password" 
                                       name="confirm_password" 
                                       class="form-control" 
                                       placeholder="Confirm new password">
                                <button type="button" class="password-toggle" data-target="confirm_password">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="password-requirements">
                            <h4><i class="fas fa-info-circle"></i> Password Requirements:</h4>
                            <ul>
                                <li>At least 6 characters long</li>
                                <li>Include uppercase and lowercase letters</li>
                                <li>Include numbers and special characters</li>
                                <li>Not similar to your personal information</li>
                            </ul>
                        </div>
                    </div>
                </div>

                <!-- Role Information Tab -->
                <div class="tab-content" id="role-info-tab">
                    <div class="form-section">
                        <?php if ($role === 'student'): ?>
                            <h3><i class="fas fa-user-graduate"></i> Student Information</h3>
                            
                            <div class="form-group">
                                <label for="class">
                                    <i class="fas fa-users"></i> Class
                                </label>
                                <input type="text" 
                                       id="class" 
                                       name="class" 
                                       class="form-control" 
                                       value="<?php echo htmlspecialchars($user_data['class'] ?? ''); ?>"
                                       placeholder="e.g., Grade 10-A">
                                <div class="current-info">
                                    Current: <strong><?php echo htmlspecialchars($user_data['class'] ?? 'Not set'); ?></strong>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="index_number">
                                    <i class="fas fa-hashtag"></i> Index Number
                                </label>
                                <input type="text" 
                                       id="index_number" 
                                       class="form-control" 
                                       value="<?php echo htmlspecialchars($user_data['index_number'] ?? ''); ?>"
                                       readonly
                                       style="background: #f8f9fa;">
                                <div class="current-info">
                                    <i class="fas fa-info-circle"></i> Index number is automatically assigned and cannot be changed
                                </div>
                            </div>
                            
                        <?php elseif ($role === 'teacher'): ?>
                            <h3><i class="fas fa-chalkboard-teacher"></i> Teacher Information</h3>
                            
                            <div class="form-group">
                                <label for="specialty">
                                    <i class="fas fa-book"></i> Specialty / Subject
                                </label>
                                <input type="text" 
                                       id="specialty" 
                                       name="specialty" 
                                       class="form-control" 
                                       value="<?php echo htmlspecialchars($user_data['specialty'] ?? ''); ?>"
                                       placeholder="e.g., Mathematics, Science, English">
                                <div class="current-info">
                                    Current: <strong><?php echo htmlspecialchars($user_data['specialty'] ?? 'Not set'); ?></strong>
                                </div>
                            </div>
                            
                        <?php endif; ?>
                    </div>
                </div>

                <div class="form-actions">
                    <a href="dashboard.php" class="btn btn-secondary">
                        <i class="fas fa-times"></i> Cancel
                    </a>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Save Changes
                    </button>
                </div>
            </form>
        </div>
    </main>

    <footer>
        <div class="container">
            <p>&copy; <?php echo date('Y'); ?> School Management System. All rights reserved.</p>
            <p style="font-size: 0.9rem; margin-top: 0.5rem; opacity: 0.8;">
                <i class="fas fa-user-edit"></i> Profile Management
            </p>
        </div>
    </footer>

    <script>
        // Tab switching
        document.querySelectorAll('.tab-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                const tabId = this.dataset.tab;
                
                // Remove active class from all tabs
                document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
                document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
                
                // Add active class to current tab
                this.classList.add('active');
                document.getElementById(`${tabId}-tab`).classList.add('active');
            });
        });

        // Password toggle
        document.querySelectorAll('.password-toggle').forEach(btn => {
            btn.addEventListener('click', function() {
                const targetId = this.dataset.target;
                const input = document.getElementById(targetId);
                const icon = this.querySelector('i');
                
                if (input.type === 'password') {
                    input.type = 'text';
                    icon.className = 'fas fa-eye-slash';
                } else {
                    input.type = 'password';
                    icon.className = 'fas fa-eye';
                }
            });
        });

        // Form validation
        document.getElementById('profileForm').addEventListener('submit', function(e) {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            
            if (newPassword && newPassword.length < 6) {
                alert('New password must be at least 6 characters long!');
                e.preventDefault();
                return false;
            }
            
            if (newPassword && newPassword !== confirmPassword) {
                alert('New passwords do not match!');
                e.preventDefault();
                return false;
            }
            
            return true;
        });

        // Show/hide password fields based on current password
        document.getElementById('current_password').addEventListener('input', function() {
            const newPassword = document.getElementById('new_password');
            const confirmPassword = document.getElementById('confirm_password');
            
            if (this.value.trim()) {
                newPassword.required = true;
                confirmPassword.required = true;
            } else {
                newPassword.required = false;
                confirmPassword.required = false;
                newPassword.value = '';
                confirmPassword.value = '';
            }
        });
    </script>
</body>
</html>