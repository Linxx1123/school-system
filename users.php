<?php
// users.php
require_once 'db.php';

// Check if user is logged in
if (!is_logged_in()) {
    header("Location: login.php");
    exit();
}

// Only admin can access this page
if ($_SESSION['role'] !== 'admin') {
    header("Location: dashboard.php");
    exit();
}

$message = '';
$error = '';

// Helper function to get user role details
function get_user_role_details($user_id, $conn) {
    $details = [];
    
    // Check if user is a student
    $stmt = $conn->prepare("SELECT * FROM students WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($student = $result->fetch_assoc()) {
        $details['type'] = 'student';
        $details['data'] = $student;
    }
    $stmt->close();
    
    // Check if user is a teacher
    if (empty($details)) {
        $stmt = $conn->prepare("SELECT * FROM teachers WHERE user_id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($teacher = $result->fetch_assoc()) {
            $details['type'] = 'teacher';
            $details['data'] = $teacher;
        }
        $stmt->close();
    }
    
    // Check if user is an admin (no additional table)
    if (empty($details)) {
        $stmt = $conn->prepare("SELECT role FROM users WHERE id = ? AND role = 'admin'");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            $details['type'] = 'admin';
            $details['data'] = [];
        }
        $stmt->close();
    }
    
    return $details;
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Handle Add/Edit User
    if (isset($_POST['action'])) {
        $action = $_POST['action'];
        
        if ($action === 'add') {
            // Add new user
            $username = trim($_POST['username'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $full_name = trim($_POST['full_name'] ?? '');
            $password = $_POST['password'] ?? '';
            $role = $_POST['role'] ?? 'student';
            $is_active = isset($_POST['is_active']) ? 1 : 0;
            
            // Validate required fields
            if (empty($username) || empty($email) || empty($full_name) || empty($password)) {
                $error = "All required fields must be filled!";
            } elseif (strlen($password) < 6) {
                $error = "Password must be at least 6 characters!";
            } elseif (!in_array($role, ['admin', 'teacher', 'student', 'parent'])) {
                $error = "Invalid role selected!";
            } else {
                // Check if username exists
                if (username_exists($username, $conn)) {
                    $error = "Username already exists!";
                }
                // Check if email exists
                elseif (email_exists($email, $conn)) {
                    $error = "Email already exists!";
                }
                
                if (!$error) {
                    // Hash password
                    $password_hash = password_hash($password, PASSWORD_DEFAULT);
                    
                    // Start transaction
                    $conn->begin_transaction();
                    
                    try {
                        // Insert into users table
                        $stmt = $conn->prepare("
                            INSERT INTO users (username, email, password_hash, full_name, role, is_active) 
                            VALUES (?, ?, ?, ?, ?, ?)
                        ");
                        $stmt->bind_param("sssssi", $username, $email, $password_hash, $full_name, $role, $is_active);
                        $stmt->execute();
                        $user_id = $conn->insert_id;
                        $stmt->close();
                        
                        // Insert into role-specific table if needed
                        if ($role === 'student') {
                            $index_number = trim($_POST['index_number'] ?? '');
                            $class_id = !empty($_POST['class_id']) ? (int)$_POST['class_id'] : NULL;
                            
                            $stmt = $conn->prepare("
                                INSERT INTO students (user_id, index_number, class_id) 
                                VALUES (?, ?, ?)
                            ");
                            $stmt->bind_param("isi", $user_id, $index_number, $class_id);
                            $stmt->execute();
                            $stmt->close();
                        } elseif ($role === 'teacher') {
                            $specialty = trim($_POST['specialty'] ?? '');
                            
                            $stmt = $conn->prepare("
                                INSERT INTO teachers (user_id, specialty) 
                                VALUES (?, ?)
                            ");
                            $stmt->bind_param("is", $user_id, $specialty);
                            $stmt->execute();
                            $stmt->close();
                        }
                        
                        $conn->commit();
                        $message = "User added successfully!";
                    } catch (Exception $e) {
                        $conn->rollback();
                        $error = "Error adding user: " . $e->getMessage();
                    }
                }
            }
        } 
        elseif ($action === 'edit' && isset($_POST['user_id'])) {
            // Edit existing user
            $user_id = (int)$_POST['user_id'];
            $full_name = trim($_POST['full_name'] ?? '');
            $role = $_POST['role'] ?? 'student';
            $is_active = isset($_POST['is_active']) ? 1 : 0;
            
            // Get current role details
            $current_role = '';
            $stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($user = $result->fetch_assoc()) {
                $current_role = $user['role'];
            }
            $stmt->close();
            
            if (!$current_role) {
                $error = "User not found!";
            } elseif (empty($full_name)) {
                $error = "Full name is required!";
            } elseif (!in_array($role, ['admin', 'teacher', 'student', 'parent'])) {
                $error = "Invalid role selected!";
            } else {
                // Update users table
                $stmt = $conn->prepare("
                    UPDATE users 
                    SET full_name = ?, role = ?, is_active = ?
                    WHERE id = ?
                ");
                $stmt->bind_param("ssii", $full_name, $role, $is_active, $user_id);
                $stmt->execute();
                $stmt->close();
                
                // Handle role-specific updates
                if ($role === 'student' && $current_role !== 'student') {
                    // User changed to student - add to students table
                    $index_number = trim($_POST['index_number'] ?? '');
                    $class_id = !empty($_POST['class_id']) ? (int)$_POST['class_id'] : NULL;
                    
                    // Check if already exists in students table
                    $check_stmt = $conn->prepare("SELECT id FROM students WHERE user_id = ?");
                    $check_stmt->bind_param("i", $user_id);
                    $check_stmt->execute();
                    $check_result = $check_stmt->get_result();
                    
                    if ($check_result->num_rows > 0) {
                        // Update existing student record
                        $stmt = $conn->prepare("UPDATE students SET index_number = ?, class_id = ? WHERE user_id = ?");
                        $stmt->bind_param("sii", $index_number, $class_id, $user_id);
                        $stmt->execute();
                        $stmt->close();
                    } else {
                        // Insert new student record
                        $stmt = $conn->prepare("INSERT INTO students (user_id, index_number, class_id) VALUES (?, ?, ?)");
                        $stmt->bind_param("isi", $user_id, $index_number, $class_id);
                        $stmt->execute();
                        $stmt->close();
                    }
                    $check_stmt->close();
                    
                    // Remove from teachers table if exists
                    $delete_stmt = $conn->prepare("DELETE FROM teachers WHERE user_id = ?");
                    $delete_stmt->bind_param("i", $user_id);
                    $delete_stmt->execute();
                    $delete_stmt->close();
                    
                } elseif ($role === 'teacher' && $current_role !== 'teacher') {
                    // User changed to teacher - add to teachers table
                    $specialty = trim($_POST['specialty'] ?? '');
                    
                    // Check if already exists in teachers table
                    $check_stmt = $conn->prepare("SELECT id FROM teachers WHERE user_id = ?");
                    $check_stmt->bind_param("i", $user_id);
                    $check_stmt->execute();
                    $check_result = $check_stmt->get_result();
                    
                    if ($check_result->num_rows > 0) {
                        // Update existing teacher record
                        $stmt = $conn->prepare("UPDATE teachers SET specialty = ? WHERE user_id = ?");
                        $stmt->bind_param("si", $specialty, $user_id);
                        $stmt->execute();
                        $stmt->close();
                    } else {
                        // Insert new teacher record
                        $stmt = $conn->prepare("INSERT INTO teachers (user_id, specialty) VALUES (?, ?)");
                        $stmt->bind_param("is", $user_id, $specialty);
                        $stmt->execute();
                        $stmt->close();
                    }
                    $check_stmt->close();
                    
                    // Remove from students table if exists
                    $delete_stmt = $conn->prepare("DELETE FROM students WHERE user_id = ?");
                    $delete_stmt->bind_param("i", $user_id);
                    $delete_stmt->execute();
                    $delete_stmt->close();
                    
                } elseif ($role === 'admin' || $role === 'parent') {
                    // Remove from role-specific tables
                    $delete_stmt = $conn->prepare("DELETE FROM students WHERE user_id = ?");
                    $delete_stmt->bind_param("i", $user_id);
                    $delete_stmt->execute();
                    $delete_stmt->close();
                    
                    $delete_stmt = $conn->prepare("DELETE FROM teachers WHERE user_id = ?");
                    $delete_stmt->bind_param("i", $user_id);
                    $delete_stmt->execute();
                    $delete_stmt->close();
                }
                
                $message = "User updated successfully!";
            }
        } 
        elseif ($action === 'delete' && isset($_POST['user_id'])) {
            // Delete user
            $user_id = (int)$_POST['user_id'];
            
            // Prevent self-deletion
            if ($user_id == $_SESSION['user_id']) {
                $error = "You cannot delete your own account!";
            } else {
                // Start transaction
                $conn->begin_transaction();
                
                try {
                    // Delete from role-specific tables first
                    $stmt = $conn->prepare("DELETE FROM students WHERE user_id = ?");
                    $stmt->bind_param("i", $user_id);
                    $stmt->execute();
                    $stmt->close();
                    
                    $stmt = $conn->prepare("DELETE FROM teachers WHERE user_id = ?");
                    $stmt->bind_param("i", $user_id);
                    $stmt->execute();
                    $stmt->close();
                    
                    // Delete from users table
                    $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
                    $stmt->bind_param("i", $user_id);
                    
                    if ($stmt->execute()) {
                        $conn->commit();
                        $message = "User deleted successfully!";
                    } else {
                        $error = "Error deleting user: " . $conn->error;
                    }
                    $stmt->close();
                } catch (Exception $e) {
                    $conn->rollback();
                    $error = "Error deleting user: " . $e->getMessage();
                }
            }
        }
        elseif ($action === 'reset_password' && isset($_POST['user_id'])) {
            // Reset user password
            $user_id = (int)$_POST['user_id'];
            $new_password = $_POST['new_password'] ?? '';
            
            if (strlen($new_password) < 6) {
                $error = "Password must be at least 6 characters!";
            } else {
                $password_hash = password_hash($new_password, PASSWORD_DEFAULT);
                
                $stmt = $conn->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
                $stmt->bind_param("si", $password_hash, $user_id);
                
                if ($stmt->execute()) {
                    $message = "Password reset successfully!";
                } else {
                    $error = "Error resetting password: " . $conn->error;
                }
                $stmt->close();
            }
        }
    }
}

// Get all users with additional information
$users_query = "
    SELECT u.*,
           s.id as student_id,
           s.index_number,
           s.class_id,
           t.id as teacher_id,
           t.specialty,
           c.class_name,
           (SELECT COUNT(*) FROM login_logs WHERE username = u.username AND status = 'SUCCESS') as login_count,
           (SELECT MAX(attempt_time) FROM login_logs WHERE username = u.username AND status = 'SUCCESS') as last_login
    FROM users u
    LEFT JOIN students s ON u.id = s.user_id
    LEFT JOIN teachers t ON u.id = t.user_id
    LEFT JOIN classes c ON s.class_id = c.id
";

// Add filters if requested
$where_clauses = [];
$params = [];
$types = "";

// Search filter
if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search = "%" . $_GET['search'] . "%";
    $where_clauses[] = "(u.username LIKE ? OR u.full_name LIKE ? OR u.email LIKE ?)";
    $params = array_merge($params, [$search, $search, $search]);
    $types .= "sss";
}

// Role filter
if (isset($_GET['role']) && !empty($_GET['role']) && in_array($_GET['role'], ['admin', 'teacher', 'student', 'parent'])) {
    $where_clauses[] = "u.role = ?";
    $params[] = $_GET['role'];
    $types .= "s";
}

// Status filter
if (isset($_GET['status']) && in_array($_GET['status'], ['active', 'inactive'])) {
    $where_clauses[] = "u.is_active = ?";
    $params[] = ($_GET['status'] === 'active') ? 1 : 0;
    $types .= "i";
}

// Build final query
if (!empty($where_clauses)) {
    $users_query .= " WHERE " . implode(" AND ", $where_clauses);
}
$users_query .= " ORDER BY u.created_at DESC";

// Prepare and execute query
if (!empty($params)) {
    $stmt = $conn->prepare($users_query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
} else {
    $stmt = $conn->prepare($users_query);
    $stmt->execute();
}
$users_result = $stmt->get_result();

// Get all classes for dropdown
$classes_query = "SELECT id, class_name FROM classes ORDER BY class_name";
$classes_result = $conn->query($classes_query);

// Get edit user data if requested
$edit_user = null;
$edit_user_details = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $edit_stmt = $conn->prepare("
        SELECT u.*,
               s.index_number,
               s.class_id,
               t.specialty
        FROM users u
        LEFT JOIN students s ON u.id = s.user_id
        LEFT JOIN teachers t ON u.id = t.user_id
        WHERE u.id = ?
    ");
    $edit_stmt->bind_param("i", $edit_id);
    $edit_stmt->execute();
    $edit_result = $edit_stmt->get_result();
    $edit_user = $edit_result->fetch_assoc();
    $edit_stmt->close();
}

// Get reset password data if requested
$reset_user = null;
if (isset($_GET['reset']) && is_numeric($_GET['reset'])) {
    $reset_id = (int)$_GET['reset'];
    $reset_stmt = $conn->prepare("SELECT id, username, full_name FROM users WHERE id = ?");
    $reset_stmt->bind_param("i", $reset_id);
    $reset_stmt->execute();
    $reset_result = $reset_stmt->get_result();
    $reset_user = $reset_result->fetch_assoc();
    $reset_stmt->close();
}

// Get statistics
$stats_query = "
    SELECT 
        COUNT(*) as total_users,
        SUM(CASE WHEN u.is_active = 1 THEN 1 ELSE 0 END) as active_users,
        SUM(CASE WHEN u.role = 'admin' THEN 1 ELSE 0 END) as admin_users,
        SUM(CASE WHEN u.role = 'teacher' THEN 1 ELSE 0 END) as teacher_users,
        SUM(CASE WHEN u.role = 'student' THEN 1 ELSE 0 END) as student_users,
        SUM(CASE WHEN u.role = 'parent' THEN 1 ELSE 0 END) as parent_users
    FROM users u
";
$stats_result = $conn->query($stats_query);
$stats = $stats_result->fetch_assoc();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users - School Management System</title>
    <style>
        /* Base Styles */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, sans-serif;
            line-height: 1.6;
            color: #333;
            background-color: #f5f5f5;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
        }

        /* Header */
        .header {
            background: linear-gradient(135deg, #3027b0ff 0%, #3c3ab7ff 100%);
            color: white;
            padding: 1.5rem;
            border-radius: 10px;
            margin-bottom: 2rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        .header h1 {
            font-size: 1.8rem;
            margin-bottom: 0.5rem;
        }

        .header-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .nav-links {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .nav-links a {
            color: white;
            text-decoration: none;
            padding: 0.5rem 1rem;
            border-radius: 5px;
            background: rgba(255, 255, 255, 0.2);
            transition: background 0.3s;
        }

        .nav-links a:hover {
            background: rgba(255, 255, 255, 0.3);
        }

        /* Messages */
        .message {
            padding: 1rem;
            margin-bottom: 1.5rem;
            border-radius: 8px;
            animation: slideIn 0.3s ease-out;
        }

        .success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Main Content Layout */
        .main-content {
            display: grid;
            grid-template-columns: 1fr;
            gap: 2rem;
        }

        @media (min-width: 992px) {
            .main-content {
                grid-template-columns: 350px 1fr;
            }
        }

        /* Filter Section */
        .filter-section {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            height: fit-content;
            position: sticky;
            top: 20px;
        }

        .filter-section h2 {
            color: #4a5568;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #6A11CB;
            font-size: 1.3rem;
        }

        /* Form Styles */
        .form-section {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
        }

        .form-section h2 {
            color: #4a5568;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #6A11CB;
        }

        .form-group {
            margin-bottom: 1rem;
        }

        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            color: #4a5568;
            font-weight: 500;
        }

        .form-group label.required::after {
            content: " *";
            color: #e53e3e;
        }

        .form-control {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            font-size: 1rem;
            transition: border-color 0.3s, box-shadow 0.3s;
        }

        .form-control:focus {
            outline: none;
            border-color: #6A11CB;
            box-shadow: 0 0 0 3px rgba(106, 17, 203, 0.1);
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        @media (min-width: 768px) {
            .form-row {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        /* Role-specific fields */
        .role-fields {
            background: #f8f9fa;
            padding: 1rem;
            border-radius: 6px;
            margin-top: 1rem;
            border-left: 3px solid #6A11CB;
        }

        /* Buttons */
        .btn {
            display: inline-block;
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 6px;
            font-size: 1rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            text-align: center;
        }

        .btn-primary {
            background: linear-gradient(135deg, #6A11CB 0%, #2575FC 100%);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(106, 17, 203, 0.4);
        }

        .btn-secondary {
            background: #6c757d;
            color: white;
        }

        .btn-secondary:hover {
            background: #5a6268;
        }

        .btn-danger {
            background: #dc3545;
            color: white;
        }

        .btn-danger:hover {
            background: #c82333;
        }

        .btn-info {
            background: #17a2b8;
            color: white;
        }

        .btn-info:hover {
            background: #138496;
        }

        .btn-warning {
            background: #ffc107;
            color: #212529;
        }

        .btn-warning:hover {
            background: #e0a800;
        }

        .btn-success {
            background: #28a745;
            color: white;
        }

        .btn-success:hover {
            background: #218838;
        }

        .btn-small {
            padding: 0.375rem 0.75rem;
            font-size: 0.875rem;
        }

        .btn-group {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        .btn-full {
            width: 100%;
            margin-top: 1rem;
        }

        /* Quick Actions */
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .action-card {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            text-align: center;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s;
        }

        .action-card:hover {
            transform: translateY(-5px);
        }

        .action-card i {
            font-size: 2rem;
            margin-bottom: 1rem;
            color: #6A11CB;
        }

        .action-card h3 {
            margin-bottom: 0.5rem;
            color: #4a5568;
        }

        /* Table Styles */
        .table-responsive {
            overflow-x: auto;
            margin-bottom: 2rem;
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
        }

        .data-table th {
            background: linear-gradient(135deg, #6A11CB 0%, #2575FC 100%);
            color: white;
            padding: 1rem;
            text-align: left;
            font-weight: 500;
            position: sticky;
            top: 0;
        }

        .data-table td {
            padding: 1rem;
            border-bottom: 1px solid #e2e8f0;
        }

        .data-table tr:last-child td {
            border-bottom: none;
        }

        .data-table tr:hover {
            background-color: #f8f9fa;
        }

        /* Badges */
        .badge {
            display: inline-block;
            padding: 0.25rem 0.5rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        .badge-success {
            background-color: #d4edda;
            color: #155724;
        }

        .badge-warning {
            background-color: #fff3cd;
            color: #856404;
        }

        .badge-danger {
            background-color: #f8d7da;
            color: #721c24;
        }

        .badge-info {
            background-color: #d1ecf1;
            color: #0c5460;
        }

        .badge-primary {
            background-color: #d1ecf1;
            color: #0c5460;
        }

        .badge-inactive {
            background-color: #e2e3e5;
            color: #383d41;
        }

        .badge-admin {
            background-color: #6f42c1;
            color: white;
        }

        .badge-teacher {
            background-color: #20c997;
            color: white;
        }

        .badge-student {
            background-color: #fd7e14;
            color: white;
        }

        .badge-parent {
            background-color: #17a2b8;
            color: white;
        }

        /* Role Indicators */
        .role-admin {
            color: #6f42c1;
            font-weight: 600;
        }

        .role-teacher {
            color: #20c997;
            font-weight: 600;
        }

        .role-student {
            color: #fd7e14;
            font-weight: 600;
        }

        .role-parent {
            color: #17a2b8;
            font-weight: 600;
        }

        /* Status Indicators */
        .status-active {
            color: #28a745;
            font-weight: 600;
        }

        .status-inactive {
            color: #dc3545;
            font-weight: 600;
        }

        .avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #6A11CB 0%, #2575FC 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 1.2rem;
        }

        /* User Card View (for mobile) */
        .user-cards {
            display: none;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 1rem;
        }

        .user-card {
            background: white;
            border-radius: 10px;
            padding: 1.5rem;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            border-left: 4px solid #6A11CB;
            transition: transform 0.3s;
        }

        .user-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.15);
        }

        .user-card-header {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 1px solid #e2e8f0;
        }

        .user-card-info h3 {
            margin-bottom: 0.25rem;
            color: #4a5568;
        }

        .user-card-info p {
            color: #718096;
            font-size: 0.875rem;
        }

        .user-card-details {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 0.75rem;
            margin-bottom: 1rem;
        }

        .detail-item label {
            display: block;
            color: #718096;
            font-size: 0.75rem;
            margin-bottom: 0.25rem;
        }

        .detail-item span {
            font-weight: 500;
            color: #4a5568;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .container {
                padding: 10px;
            }

            .header h1 {
                font-size: 1.5rem;
            }

            .nav-links {
                flex-direction: column;
                gap: 0.5rem;
            }

            .form-section {
                padding: 1rem;
            }

            .data-table {
                display: none;
            }

            .user-cards {
                display: grid;
            }

            .action-card {
                padding: 1rem;
            }

            .filter-section {
                position: static;
            }

            .form-row {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 480px) {
            .header h1 {
                font-size: 1.2rem;
            }

            .form-control,
            .btn {
                padding: 0.5rem;
            }

            .user-card {
                padding: 1rem;
            }

            .user-card-details {
                grid-template-columns: 1fr;
            }

            .quick-actions {
                grid-template-columns: 1fr;
            }
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: #6c757d;
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            color: #dee2e6;
        }

        /* Print Styles */
        @media print {
            .nav-links,
            .form-section,
            .btn-group,
            .filter-section,
            .quick-actions,
            .action-buttons {
                display: none;
            }

            .data-table {
                box-shadow: none;
                border: 1px solid #ddd;
            }

            .user-cards {
                display: none;
            }
        }

        /* Search and Filter */
        .search-box {
            position: relative;
            margin-bottom: 1rem;
        }

        .search-box input {
            padding-left: 2.5rem;
        }

        .search-icon {
            position: absolute;
            left: 0.75rem;
            top: 50%;
            transform: translateY(-50%);
            color: #718096;
        }

        .filter-tags {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin-top: 1rem;
        }

        .filter-tag {
            background: #e2e8f0;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.875rem;
            color: #4a5568;
        }

        .filter-tag .remove {
            margin-left: 0.5rem;
            cursor: pointer;
            color: #e53e3e;
        }

        /* Statistics */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            text-align: center;
        }

        .stat-card h3 {
            color: #4a5568;
            margin-bottom: 0.5rem;
            font-size: 0.875rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .stat-card .value {
            font-size: 2rem;
            font-weight: bold;
            color: #2575FC;
        }

        .stat-card .subtext {
            color: #718096;
            font-size: 0.875rem;
            margin-top: 0.5rem;
        }

        /* Action Buttons Container */
        .action-buttons {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        /* Password Strength Meter */
        .password-strength {
            height: 4px;
            background-color: #e2e8f0;
            border-radius: 2px;
            margin-top: 0.5rem;
            overflow: hidden;
        }

        .password-strength-bar {
            height: 100%;
            transition: width 0.3s, background-color 0.3s;
        }

        .strength-weak { background-color: #dc3545; width: 25%; }
        .strength-fair { background-color: #ffc107; width: 50%; }
        .strength-good { background-color: #28a745; width: 75%; }
        .strength-strong { background-color: #20c997; width: 100%; }

        /* Login Activity */
        .login-activity {
            font-size: 0.875rem;
            color: #718096;
        }

        /* Role Transition Warning */
        .role-warning {
            background-color: #fff3cd;
            border: 1px solid #ffeaa7;
            color: #856404;
            padding: 0.75rem;
            border-radius: 6px;
            margin-top: 1rem;
            font-size: 0.875rem;
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <h1>👥 Manage Users</h1>
            <div class="header-info">
                <div class="nav-links">
                    <a href="dashboard.php">Dashboard</a>
                    <a href="students.php">Students</a>
                    <a href="teachers.php">Teachers</a>
                    <a href="classes.php">Classes</a>
                    <a href="subjects.php">Subjects</a>
                    <a href="scores.php">Scores</a>
                    <a href="logout.php">Logout</a>
                </div>
            </div>
        </div>

        <!-- Messages -->
        <?php if ($message): ?>
            <div class="message success"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="message error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <h3>Total Users</h3>
                <div class="value"><?php echo $stats['total_users']; ?></div>
                <div class="subtext">All system users</div>
            </div>
            <div class="stat-card">
                <h3>Active Users</h3>
                <div class="value"><?php echo $stats['active_users']; ?></div>
                <div class="subtext">Currently active</div>
            </div>
            <div class="stat-card">
                <h3>Students</h3>
                <div class="value"><?php echo $stats['student_users']; ?></div>
                <div class="subtext">Student accounts</div>
            </div>
            <div class="stat-card">
                <h3>Teachers</h3>
                <div class="value"><?php echo $stats['teacher_users']; ?></div>
                <div class="subtext">Teaching staff</div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="quick-actions">
            <div class="action-card">
                <div>➕</div>
                <h3>Add New User</h3>
                <p>Register a new user</p>
                <a href="#add-form" class="btn btn-primary btn-small">Add Now</a>
            </div>
            <div class="action-card">
                <div>📋</div>
                <h3>Export List</h3>
                <p>Download user data</p>
                <button onclick="exportUsers()" class="btn btn-info btn-small">Export</button>
            </div>
            <div class="action-card">
                <div>📊</div>
                <h3>View Reports</h3>
                <p>User activity reports</p>
                <a href="reports.php?type=users" class="btn btn-warning btn-small">View</a>
            </div>
            <div class="action-card">
                <div>🔐</div>
                <h3>Reset Passwords</h3>
                <p>Manage user passwords</p>
                <button onclick="quickPasswordReset()" class="btn btn-success btn-small">Reset</button>
            </div>
        </div>

        <!-- Reset Password Form -->
        <?php if ($reset_user): ?>
            <div class="form-section" id="reset-form">
                <h2>🔐 Reset Password</h2>
                <form method="POST" action="">
                    <input type="hidden" name="action" value="reset_password">
                    <input type="hidden" name="user_id" value="<?php echo $reset_user['id']; ?>">
                    
                    <div class="form-group">
                        <label>User</label>
                        <input type="text" 
                               class="form-control" 
                               value="<?php echo htmlspecialchars($reset_user['full_name'] . ' (' . $reset_user['username'] . ')'); ?>" 
                               readonly>
                    </div>
                    
                    <div class="form-group">
                        <label class="required">New Password</label>
                        <input type="password" 
                               name="new_password" 
                               class="form-control" 
                               required 
                               placeholder="Enter new password"
                               minlength="6"
                               oninput="checkPasswordStrength(this.value)">
                        <div class="password-strength">
                            <div class="password-strength-bar" id="password-strength-bar"></div>
                        </div>
                        <small class="text-muted">Password must be at least 6 characters long</small>
                    </div>
                    
                    <div class="form-group">
                        <label class="required">Confirm Password</label>
                        <input type="password" 
                               name="confirm_password" 
                               class="form-control" 
                               required 
                               placeholder="Confirm new password">
                    </div>
                    
                    <div class="btn-group">
                        <button type="submit" class="btn btn-primary">Reset Password</button>
                        <a href="users.php" class="btn btn-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <div class="main-content">
            <!-- Filter Section -->
            <div class="filter-section">
                <h2>🔍 Filter Users</h2>
                <form method="GET" action="">
                    <div class="form-group">
                        <div class="search-box">
                            <span class="search-icon">🔍</span>
                            <input type="text" 
                                   name="search" 
                                   class="form-control" 
                                   placeholder="Search by name, username or email..."
                                   value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Role</label>
                        <select name="role" class="form-control">
                            <option value="">All Roles</option>
                            <option value="admin" <?php if (isset($_GET['role']) && $_GET['role'] === 'admin') echo 'selected'; ?>>Administrator</option>
                            <option value="teacher" <?php if (isset($_GET['role']) && $_GET['role'] === 'teacher') echo 'selected'; ?>>Teacher</option>
                            <option value="student" <?php if (isset($_GET['role']) && $_GET['role'] === 'student') echo 'selected'; ?>>Student</option>
                            <option value="parent" <?php if (isset($_GET['role']) && $_GET['role'] === 'parent') echo 'selected'; ?>>Parent</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status" class="form-control">
                            <option value="">All Status</option>
                            <option value="active" <?php if (isset($_GET['status']) && $_GET['status'] === 'active') echo 'selected'; ?>>Active</option>
                            <option value="inactive" <?php if (isset($_GET['status']) && $_GET['status'] === 'inactive') echo 'selected'; ?>>Inactive</option>
                        </select>
                    </div>
                    
                    <div class="btn-group">
                        <button type="submit" class="btn btn-primary">Apply Filters</button>
                        <a href="users.php" class="btn btn-secondary">Clear</a>
                    </div>
                    
                    <?php if (isset($_GET['search']) || isset($_GET['role']) || isset($_GET['status'])): ?>
                        <div class="filter-tags">
                            <?php if (isset($_GET['search']) && !empty($_GET['search'])): ?>
                                <span class="filter-tag">
                                    Search: <?php echo htmlspecialchars($_GET['search']); ?>
                                    <span class="remove" onclick="removeFilter('search')">×</span>
                                </span>
                            <?php endif; ?>
                            <?php if (isset($_GET['role']) && !empty($_GET['role'])): ?>
                                <span class="filter-tag">
                                    Role: <?php echo ucfirst($_GET['role']); ?>
                                    <span class="remove" onclick="removeFilter('role')">×</span>
                                </span>
                            <?php endif; ?>
                            <?php if (isset($_GET['status'])): ?>
                                <span class="filter-tag">
                                    Status: <?php echo ucfirst($_GET['status']); ?>
                                    <span class="remove" onclick="removeFilter('status')">×</span>
                                </span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </form>
            </div>

            <!-- Main Content Area -->
            <div>
                <!-- Add/Edit User Form -->
                <div class="form-section" id="add-form">
                    <h2><?php echo $edit_user ? '✏️ Edit User' : '➕ Add New User'; ?></h2>
                    <form method="POST" action="">
                        <input type="hidden" name="action" value="<?php echo $edit_user ? 'edit' : 'add'; ?>">
                        <?php if ($edit_user): ?>
                            <input type="hidden" name="user_id" value="<?php echo $edit_user['id']; ?>">
                        <?php endif; ?>
                        
                        <div class="form-row">
                            <?php if (!$edit_user): ?>
                                <div class="form-group">
                                    <label class="required">Username</label>
                                    <input type="text" 
                                           name="username" 
                                           class="form-control" 
                                           required 
                                           placeholder="Enter username"
                                           maxlength="50">
                                </div>
                                
                                <div class="form-group">
                                    <label class="required">Email</label>
                                    <input type="email" 
                                           name="email" 
                                           class="form-control" 
                                           required 
                                           placeholder="Enter email address">
                                </div>
                                
                                <div class="form-group">
                                    <label class="required">Password</label>
                                    <input type="password" 
                                           name="password" 
                                           class="form-control" 
                                           <?php echo !$edit_user ? 'required' : ''; ?>
                                           placeholder="Enter password (min 6 characters)"
                                           minlength="6"
                                           oninput="checkPasswordStrength(this.value)">
                                    <div class="password-strength">
                                        <div class="password-strength-bar" id="password-strength-bar"></div>
                                    </div>
                                </div>
                            <?php endif; ?>
                            
                            <div class="form-group">
                                <label class="required">Full Name</label>
                                <input type="text" 
                                       name="full_name" 
                                       class="form-control" 
                                       required 
                                       placeholder="Enter full name"
                                       value="<?php echo $edit_user ? htmlspecialchars($edit_user['full_name']) : ''; ?>">
                            </div>
                            
                            <div class="form-group">
                                <label class="required">Role</label>
                                <select name="role" class="form-control" required onchange="showRoleFields(this.value)">
                                    <option value="">-- Select Role --</option>
                                    <option value="admin" <?php if ($edit_user && $edit_user['role'] === 'admin') echo 'selected'; ?>>Administrator</option>
                                    <option value="teacher" <?php if ($edit_user && $edit_user['role'] === 'teacher') echo 'selected'; ?>>Teacher</option>
                                    <option value="student" <?php if ($edit_user && $edit_user['role'] === 'student') echo 'selected'; ?>>Student</option>
                                    <option value="parent" <?php if ($edit_user && $edit_user['role'] === 'parent') echo 'selected'; ?>>Parent</option>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label>Status</label>
                                <div style="margin-top: 0.5rem;">
                                    <label style="display: flex; align-items: center; gap: 0.5rem;">
                                        <input type="checkbox" 
                                               name="is_active" 
                                               value="1" 
                                               <?php echo ($edit_user && $edit_user['is_active']) ? 'checked' : (!isset($edit_user) ? 'checked' : ''); ?>>
                                        Active Account
                                    </label>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Role-specific fields -->
                        <div id="role-fields" style="display: <?php echo ($edit_user && ($edit_user['role'] === 'student' || $edit_user['role'] === 'teacher')) ? 'block' : 'none'; ?>;">
                            <div class="role-fields">
                                <!-- Student Fields -->
                                <div id="student-fields" style="display: <?php echo ($edit_user && $edit_user['role'] === 'student') ? 'block' : 'none'; ?>;">
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label>Index Number</label>
                                            <input type="text" 
                                                   name="index_number" 
                                                   class="form-control" 
                                                   placeholder="Enter index number"
                                                   value="<?php echo $edit_user ? htmlspecialchars($edit_user['index_number'] ?? '') : ''; ?>">
                                        </div>
                                        
                                        <div class="form-group">
                                            <label>Class</label>
                                            <select name="class_id" class="form-control">
                                                <option value="">-- Select Class --</option>
                                                <?php while ($class = $classes_result->fetch_assoc()): ?>
                                                    <option value="<?php echo $class['id']; ?>"
                                                        <?php if ($edit_user && isset($edit_user['class_id']) && $edit_user['class_id'] == $class['id']) echo 'selected'; ?>>
                                                        <?php echo htmlspecialchars($class['class_name']); ?>
                                                    </option>
                                                <?php endwhile; ?>
                                            </select>
                                            <?php $classes_result->data_seek(0); // Reset pointer ?>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Teacher Fields -->
                                <div id="teacher-fields" style="display: <?php echo ($edit_user && $edit_user['role'] === 'teacher') ? 'block' : 'none'; ?>;">
                                    <div class="form-group">
                                        <label>Specialty</label>
                                        <input type="text" 
                                               name="specialty" 
                                               class="form-control" 
                                               placeholder="e.g., Mathematics, Science, English"
                                               value="<?php echo $edit_user ? htmlspecialchars($edit_user['specialty'] ?? '') : ''; ?>">
                                    </div>
                                </div>
                                
                                <!-- Role Change Warning -->
                                <?php if ($edit_user && $edit_user['role']): ?>
                                    <div id="role-change-warning" style="display: none;" class="role-warning">
                                        <strong>⚠️ Warning:</strong> Changing the user's role will remove their existing role-specific data.
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <div class="btn-group">
                            <button type="submit" class="btn btn-primary">
                                <?php echo $edit_user ? 'Update User' : 'Add User'; ?>
                            </button>
                            <?php if ($edit_user): ?>
                                <a href="users.php?reset=<?php echo $edit_user['id']; ?>" class="btn btn-warning">Reset Password</a>
                                <a href="users.php" class="btn btn-secondary">Cancel</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>

                <!-- Action Buttons for Users List -->
                <div class="action-buttons">
                    <h2 style="margin: 0;">👥 Users List</h2>
                    <div class="btn-group">
                        <button onclick="printUsers()" class="btn btn-small btn-secondary">Print</button>
                        <button onclick="exportUsers()" class="btn btn-small btn-success">Export CSV</button>
                        <button onclick="viewUserStats()" class="btn btn-small btn-info">View Stats</button>
                    </div>
                </div>

                <!-- Users List -->
                <div class="form-section">
                    <div class="table-responsive">
                        <?php if ($users_result->num_rows > 0): ?>
                            <!-- Desktop Table -->
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>User</th>
                                        <th>Username</th>
                                        <th>Role</th>
                                        <th>Details</th>
                                        <th>Status</th>
                                        <th>Last Login</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($user = $users_result->fetch_assoc()): 
                                        $role_class = 'role-' . $user['role'];
                                        $role_badge = 'badge-' . $user['role'];
                                    ?>
                                        <tr>
                                            <td><?php echo $user['id']; ?></td>
                                            <td>
                                                <div style="display: flex; align-items: center; gap: 10px;">
                                                    <div class="avatar">
                                                        <?php echo strtoupper(substr($user['full_name'], 0, 1)); ?>
                                                    </div>
                                                    <div>
                                                        <strong><?php echo htmlspecialchars($user['full_name']); ?></strong>
                                                        <div style="font-size: 0.875rem; color: #666;">
                                                            <?php echo htmlspecialchars($user['email']); ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td><?php echo htmlspecialchars($user['username']); ?></td>
                                            <td>
                                                <span class="badge <?php echo $role_badge; ?>">
                                                    <?php echo ucfirst($user['role']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($user['role'] === 'student' && $user['index_number']): ?>
                                                    <div style="font-size: 0.875rem;">
                                                        <div>Index: <?php echo htmlspecialchars($user['index_number']); ?></div>
                                                        <?php if ($user['class_name']): ?>
                                                            <div>Class: <?php echo htmlspecialchars($user['class_name']); ?></div>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php elseif ($user['role'] === 'teacher' && $user['specialty']): ?>
                                                    <div style="font-size: 0.875rem;">
                                                        Specialty: <?php echo htmlspecialchars($user['specialty']); ?>
                                                    </div>
                                                <?php elseif ($user['role'] === 'admin'): ?>
                                                    <div style="font-size: 0.875rem;">System Administrator</div>
                                                <?php else: ?>
                                                    <span class="badge badge-inactive">No details</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($user['is_active']): ?>
                                                    <span class="status-active">Active</span>
                                                <?php else: ?>
                                                    <span class="status-inactive">Inactive</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($user['last_login']): ?>
                                                    <div class="login-activity">
                                                        <?php echo date('M d, Y H:i', strtotime($user['last_login'])); ?>
                                                        <?php if ($user['login_count'] > 0): ?>
                                                            <div style="font-size: 0.75rem; color: #718096;">
                                                                <?php echo $user['login_count']; ?> logins
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="badge badge-inactive">Never</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="btn-group">
                                                    <a href="users.php?edit=<?php echo $user['id']; ?>" 
                                                       class="btn btn-small btn-primary">Edit</a>
                                                    <a href="users.php?reset=<?php echo $user['id']; ?>" 
                                                       class="btn btn-small btn-warning">Reset Password</a>
                                                    <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                                        <form method="POST" action="" style="display: inline;">
                                                            <input type="hidden" name="action" value="delete">
                                                            <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                                            <button type="submit" 
                                                                    class="btn btn-small btn-danger"
                                                                    onclick="return confirm('Are you sure? This will permanently delete the user account and all associated data.');">
                                                                Delete
                                                            </button>
                                                        </form>
                                                    <?php else: ?>
                                                        <span class="badge badge-info">Current User</span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>

                            <!-- Mobile Cards -->
                            <div class="user-cards">
                                <?php $users_result->data_seek(0); // Reset pointer for cards ?>
                                <?php while ($user = $users_result->fetch_assoc()): ?>
                                    <div class="user-card">
                                        <div class="user-card-header">
                                            <div class="avatar">
                                                <?php echo strtoupper(substr($user['full_name'], 0, 1)); ?>
                                            </div>
                                            <div class="user-card-info">
                                                <h3><?php echo htmlspecialchars($user['full_name']); ?></h3>
                                                <p><?php echo htmlspecialchars($user['email']); ?></p>
                                            </div>
                                        </div>
                                        
                                        <div class="user-card-details">
                                            <div class="detail-item">
                                                <label>Username</label>
                                                <span><?php echo htmlspecialchars($user['username']); ?></span>
                                            </div>
                                            <div class="detail-item">
                                                <label>Role</label>
                                                <span class="role-<?php echo $user['role']; ?>">
                                                    <?php echo ucfirst($user['role']); ?>
                                                </span>
                                            </div>
                                            <div class="detail-item">
                                                <label>Status</label>
                                                <span class="<?php echo $user['is_active'] ? 'status-active' : 'status-inactive'; ?>">
                                                    <?php echo $user['is_active'] ? 'Active' : 'Inactive'; ?>
                                                </span>
                                            </div>
                                            <?php if ($user['role'] === 'student' && $user['index_number']): ?>
                                                <div class="detail-item">
                                                    <label>Index Number</label>
                                                    <span><?php echo htmlspecialchars($user['index_number']); ?></span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if ($user['role'] === 'teacher' && $user['specialty']): ?>
                                                <div class="detail-item">
                                                    <label>Specialty</label>
                                                    <span><?php echo htmlspecialchars($user['specialty']); ?></span>
                                                </div>
                                            <?php endif; ?>
                                            <div class="detail-item">
                                                <label>Last Login</label>
                                                <span>
                                                    <?php if ($user['last_login']): ?>
                                                        <?php echo date('M d, Y', strtotime($user['last_login'])); ?>
                                                    <?php else: ?>
                                                        Never
                                                    <?php endif; ?>
                                                </span>
                                            </div>
                                        </div>
                                        
                                        <div class="btn-group">
                                            <a href="users.php?edit=<?php echo $user['id']; ?>" 
                                               class="btn btn-small btn-primary">Edit</a>
                                            <a href="users.php?reset=<?php echo $user['id']; ?>" 
                                               class="btn btn-small btn-warning">Reset PW</a>
                                            <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                                <form method="POST" action="" style="display: inline;">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                                    <button type="submit" 
                                                            class="btn btn-small btn-danger"
                                                            onclick="return confirm('Are you sure? This will permanently delete the user account.');">
                                                        Delete
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            </div>
                        <?php else: ?>
                            <div class="empty-state">
                                <div>👥</div>
                                <h3>No Users Found</h3>
                                <p><?php echo isset($_GET['search']) ? 'Try a different search term' : 'Add your first user using the form above'; ?></p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Auto-hide messages after 5 seconds
        setTimeout(function() {
            var messages = document.querySelectorAll('.message');
            messages.forEach(function(message) {
                message.style.opacity = '0';
                message.style.transition = 'opacity 0.5s';
                setTimeout(function() {
                    message.style.display = 'none';
                }, 500);
            });
        }, 5000);

        // Remove filter
        function removeFilter(filterName) {
            const url = new URL(window.location);
            url.searchParams.delete(filterName);
            window.location.href = url.toString();
        }

        // Export users function
        function exportUsers() {
            // Get current filters
            const search = "<?php echo $_GET['search'] ?? ''; ?>";
            const role = "<?php echo $_GET['role'] ?? ''; ?>";
            const status = "<?php echo $_GET['status'] ?? ''; ?>";
            
            // Build export URL
            let exportUrl = 'export_users.php?';
            if (search) exportUrl += 'search=' + encodeURIComponent(search) + '&';
            if (role) exportUrl += 'role=' + role + '&';
            if (status) exportUrl += 'status=' + status;
            
            // Open in new tab
            window.open(exportUrl, '_blank');
        }

        // Print users
        function printUsers() {
            window.print();
        }

        // View user statistics
        function viewUserStats() {
            const totalUsers = <?php echo $stats['total_users']; ?>;
            const activeUsers = <?php echo $stats['active_users']; ?>;
            const adminUsers = <?php echo $stats['admin_users']; ?>;
            const teacherUsers = <?php echo $stats['teacher_users']; ?>;
            const studentUsers = <?php echo $stats['student_users']; ?>;
            const parentUsers = <?php echo $stats['parent_users']; ?>;
            
            alert(`📊 User Statistics:\n\n` +
                  `Total Users: ${totalUsers}\n` +
                  `Active Users: ${activeUsers}\n` +
                  `Admins: ${adminUsers}\n` +
                  `Teachers: ${teacherUsers}\n` +
                  `Students: ${studentUsers}\n` +
                  `Parents: ${parentUsers}`);
        }

        // Show role-specific fields
        function showRoleFields(role) {
            const roleFields = document.getElementById('role-fields');
            const studentFields = document.getElementById('student-fields');
            const teacherFields = document.getElementById('teacher-fields');
            const roleWarning = document.getElementById('role-change-warning');
            
            // Show/hide role fields container
            if (role === 'student' || role === 'teacher') {
                roleFields.style.display = 'block';
            } else {
                roleFields.style.display = 'none';
            }
            
            // Show/hide specific fields
            if (studentFields) {
                studentFields.style.display = role === 'student' ? 'block' : 'none';
            }
            if (teacherFields) {
                teacherFields.style.display = role === 'teacher' ? 'block' : 'none';
            }
            
            // Show role change warning if editing
            if (roleWarning) {
                const currentRole = "<?php echo $edit_user['role'] ?? ''; ?>";
                if (currentRole && role !== currentRole) {
                    roleWarning.style.display = 'block';
                } else {
                    roleWarning.style.display = 'none';
                }
            }
        }

        // Password strength checker
        function checkPasswordStrength(password) {
            const strengthBar = document.getElementById('password-strength-bar');
            if (!strengthBar) return;
            
            let strength = 0;
            
            // Length check
            if (password.length >= 6) strength++;
            if (password.length >= 8) strength++;
            
            // Complexity checks
            if (/[a-z]/.test(password)) strength++;
            if (/[A-Z]/.test(password)) strength++;
            if (/[0-9]/.test(password)) strength++;
            if (/[^a-zA-Z0-9]/.test(password)) strength++;
            
            // Update strength bar
            if (password.length === 0) {
                strengthBar.className = 'password-strength-bar';
                strengthBar.style.width = '0%';
            } else if (strength <= 2) {
                strengthBar.className = 'password-strength-bar strength-weak';
            } else if (strength <= 4) {
                strengthBar.className = 'password-strength-bar strength-fair';
            } else if (strength <= 6) {
                strengthBar.className = 'password-strength-bar strength-good';
            } else {
                strengthBar.className = 'password-strength-bar strength-strong';
            }
        }

        // Form validation
        document.addEventListener('DOMContentLoaded', function() {
            const forms = document.querySelectorAll('form');
            forms.forEach(function(form) {
                form.addEventListener('submit', function(e) {
                    const requiredFields = form.querySelectorAll('[required]');
                    let isValid = true;
                    
                    requiredFields.forEach(function(field) {
                        if (!field.value.trim()) {
                            isValid = false;
                            field.style.borderColor = '#e53e3e';
                        } else {
                            field.style.borderColor = '';
                        }
                    });
                    
                    // Password confirmation check for reset form
                    const password = form.querySelector('input[name="new_password"]');
                    const confirmPassword = form.querySelector('input[name="confirm_password"]');
                    if (password && confirmPassword) {
                        if (password.value !== confirmPassword.value) {
                            isValid = false;
                            confirmPassword.style.borderColor = '#e53e3e';
                            alert('Passwords do not match!');
                        }
                    }
                    
                    if (!isValid) {
                        e.preventDefault();
                        alert('Please fill all required fields correctly!');
                    }
                });
            });

            // Auto-generate username from name
            const fullNameInput = document.querySelector('input[name="full_name"]');
            const usernameInput = document.querySelector('input[name="username"]');
            
            if (fullNameInput && usernameInput && !usernameInput.value) {
                fullNameInput.addEventListener('blur', function() {
                    if (this.value && !usernameInput.value) {
                        const username = this.value.toLowerCase()
                            .replace(/[^a-z0-9]/g, '')
                            .substring(0, 20);
                        usernameInput.value = username;
                    }
                });
            }

            // Initialize role fields if editing
            const roleSelect = document.querySelector('select[name="role"]');
            if (roleSelect && roleSelect.value) {
                showRoleFields(roleSelect.value);
            }
        });

        // Quick password reset
        function quickPasswordReset() {
            const selectedUser = prompt('Enter username or user ID to reset password:');
            if (selectedUser) {
                // This would be implemented with AJAX in a real application
                alert('Password reset feature would be implemented here.');
            }
        }

        // Copy user info
        function copyUserInfo(userId, userName, userEmail) {
            const info = `User ID: ${userId}\nName: ${userName}\nEmail: ${userEmail}`;
            navigator.clipboard.writeText(info).then(function() {
                alert('User information copied to clipboard!');
            });
        }

        // Toggle user status
        function toggleUserStatus(userId, currentStatus) {
            if (confirm('Are you sure you want to change this user\'s status?')) {
                fetch('toggle_user_status.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'user_id=' + userId + '&status=' + (currentStatus === 'active' ? 'inactive' : 'active')
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        location.reload();
                    } else {
                        alert('Error: ' + data.message);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('An error occurred. Please try again.');
                });
            }
        }
    </script>
</body>
</html>
<?php 
// Close connections
$stmt->close();
$conn->close(); 
?>