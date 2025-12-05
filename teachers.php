<?php
// teachers.php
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

// Helper function to get teacher classes
function get_teacher_classes($teacher_id, $conn) {
    $stmt = $conn->prepare("
        SELECT c.* 
        FROM classes c 
        WHERE c.teacher_id = ?
        ORDER BY c.class_name
    ");
    $stmt->bind_param("i", $teacher_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $classes = [];
    while ($row = $result->fetch_assoc()) {
        $classes[] = $row;
    }
    $stmt->close();
    return $classes;
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Handle Add/Edit Teacher
    if (isset($_POST['action'])) {
        $action = $_POST['action'];
        
        if ($action === 'add') {
            // Add new teacher
            $username = trim($_POST['username'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $full_name = trim($_POST['full_name'] ?? '');
            $password = $_POST['password'] ?? '';
            $specialty = trim($_POST['specialty'] ?? '');
            
            // Validate required fields
            if (empty($username) || empty($email) || empty($full_name) || empty($password)) {
                $error = "All required fields must be filled!";
            } elseif (strlen($password) < 6) {
                $error = "Password must be at least 6 characters!";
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
                            INSERT INTO users (username, email, password_hash, full_name, role) 
                            VALUES (?, ?, ?, ?, 'teacher')
                        ");
                        $stmt->bind_param("ssss", $username, $email, $password_hash, $full_name);
                        $stmt->execute();
                        $user_id = $conn->insert_id;
                        $stmt->close();
                        
                        // Insert into teachers table
                        $stmt = $conn->prepare("
                            INSERT INTO teachers (user_id, specialty) 
                            VALUES (?, ?)
                        ");
                        $stmt->bind_param("is", $user_id, $specialty);
                        $stmt->execute();
                        $stmt->close();
                        
                        $conn->commit();
                        $message = "Teacher added successfully!";
                    } catch (Exception $e) {
                        $conn->rollback();
                        $error = "Error adding teacher: " . $e->getMessage();
                    }
                }
            }
        } 
        elseif ($action === 'edit' && isset($_POST['teacher_id'])) {
            // Edit existing teacher
            $teacher_id = (int)$_POST['teacher_id'];
            $full_name = trim($_POST['full_name'] ?? '');
            $specialty = trim($_POST['specialty'] ?? '');
            $is_active = isset($_POST['is_active']) ? 1 : 0;
            
            // Get user_id for this teacher
            $stmt = $conn->prepare("SELECT user_id FROM teachers WHERE id = ?");
            $stmt->bind_param("i", $teacher_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $teacher = $result->fetch_assoc();
            $stmt->close();
            
            if (!$teacher) {
                $error = "Teacher not found!";
            } elseif (empty($full_name)) {
                $error = "Full name is required!";
            } else {
                // Update users table
                $stmt = $conn->prepare("
                    UPDATE users 
                    SET full_name = ?, is_active = ?
                    WHERE id = ?
                ");
                $stmt->bind_param("sii", $full_name, $is_active, $teacher['user_id']);
                $stmt->execute();
                $stmt->close();
                
                // Update teachers table
                $stmt = $conn->prepare("
                    UPDATE teachers 
                    SET specialty = ?
                    WHERE id = ?
                ");
                $stmt->bind_param("si", $specialty, $teacher_id);
                
                if ($stmt->execute()) {
                    $message = "Teacher updated successfully!";
                } else {
                    $error = "Error updating teacher: " . $conn->error;
                }
                $stmt->close();
            }
        } 
        elseif ($action === 'delete' && isset($_POST['teacher_id'])) {
            // Delete teacher
            $teacher_id = (int)$_POST['teacher_id'];
            
            // Get user_id first
            $stmt = $conn->prepare("SELECT user_id FROM teachers WHERE id = ?");
            $stmt->bind_param("i", $teacher_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $teacher = $result->fetch_assoc();
            $stmt->close();
            
            if (!$teacher) {
                $error = "Teacher not found!";
            } else {
                // Check if teacher has assigned classes
                $check_stmt = $conn->prepare("SELECT COUNT(*) as class_count FROM classes WHERE teacher_id = ?");
                $check_stmt->bind_param("i", $teacher_id);
                $check_stmt->execute();
                $check_result = $check_stmt->get_result();
                $class_count = $check_result->fetch_assoc()['class_count'];
                $check_stmt->close();
                
                if ($class_count > 0) {
                    $error = "Cannot delete teacher with assigned classes!";
                } else {
                    // Start transaction
                    $conn->begin_transaction();
                    
                    try {
                        // Delete teacher record
                        $stmt = $conn->prepare("DELETE FROM teachers WHERE id = ?");
                        $stmt->bind_param("i", $teacher_id);
                        $stmt->execute();
                        $stmt->close();
                        
                        // Delete user account
                        $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
                        $stmt->bind_param("i", $teacher['user_id']);
                        $stmt->execute();
                        $stmt->close();
                        
                        $conn->commit();
                        $message = "Teacher deleted successfully!";
                    } catch (Exception $e) {
                        $conn->rollback();
                        $error = "Error deleting teacher: " . $e->getMessage();
                    }
                }
            }
        }
        elseif ($action === 'assign_class' && isset($_POST['teacher_id']) && isset($_POST['class_id'])) {
            // Assign class to teacher
            $teacher_id = (int)$_POST['teacher_id'];
            $class_id = !empty($_POST['class_id']) ? (int)$_POST['class_id'] : NULL;
            
            // Check if class exists
            $check_stmt = $conn->prepare("SELECT id FROM classes WHERE id = ?");
            $check_stmt->bind_param("i", $class_id);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            $class_exists = $check_result->num_rows > 0;
            $check_stmt->close();
            
            if ($class_id && !$class_exists) {
                $error = "Selected class does not exist!";
            } else {
                $stmt = $conn->prepare("UPDATE classes SET teacher_id = ? WHERE id = ?");
                $stmt->bind_param("ii", $teacher_id, $class_id);
                
                if ($stmt->execute()) {
                    $message = "Class assigned to teacher successfully!";
                } else {
                    $error = "Error assigning class: " . $conn->error;
                }
                $stmt->close();
            }
        }
    }
}

// Get all teachers with user information
$teachers_query = "
    SELECT t.*, 
           u.username, 
           u.email, 
           u.full_name, 
           u.is_active,
           u.created_at as registered_date,
           (SELECT COUNT(*) FROM classes WHERE teacher_id = t.id) as class_count,
           (SELECT COUNT(DISTINCT s.id) FROM classes c 
            JOIN subjects s ON c.id = s.class_id 
            WHERE c.teacher_id = t.id) as subject_count
    FROM teachers t
    JOIN users u ON t.user_id = u.id
";

// Add filters if requested
$where_clauses = [];
$params = [];
$types = "";

// Search filter
if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search = "%" . $_GET['search'] . "%";
    $where_clauses[] = "(u.username LIKE ? OR u.full_name LIKE ? OR u.email LIKE ? OR t.specialty LIKE ?)";
    $params = array_merge($params, [$search, $search, $search, $search]);
    $types .= "ssss";
}

// Status filter
if (isset($_GET['status']) && in_array($_GET['status'], ['active', 'inactive'])) {
    $where_clauses[] = "u.is_active = ?";
    $params[] = ($_GET['status'] === 'active') ? 1 : 0;
    $types .= "i";
}

// Specialty filter
if (isset($_GET['specialty']) && !empty($_GET['specialty'])) {
    $where_clauses[] = "t.specialty LIKE ?";
    $params[] = "%" . $_GET['specialty'] . "%";
    $types .= "s";
}

// Build final query
if (!empty($where_clauses)) {
    $teachers_query .= " WHERE " . implode(" AND ", $where_clauses);
}
$teachers_query .= " ORDER BY u.full_name";

// Prepare and execute query
if (!empty($params)) {
    $stmt = $conn->prepare($teachers_query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
} else {
    $stmt = $conn->prepare($teachers_query);
    $stmt->execute();
}
$teachers_result = $stmt->get_result();

// Get all classes for dropdown
$classes_query = "
    SELECT c.id, c.class_name, u.full_name as teacher_name
    FROM classes c
    LEFT JOIN teachers t ON c.teacher_id = t.id
    LEFT JOIN users u ON t.user_id = u.id
    ORDER BY c.class_name
";
$classes_result = $conn->query($classes_query);

// Get unique specialties
$specialties_query = "SELECT DISTINCT specialty FROM teachers WHERE specialty IS NOT NULL AND specialty != '' ORDER BY specialty";
$specialties_result = $conn->query($specialties_query);

// Get edit teacher data if requested
$edit_teacher = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $edit_stmt = $conn->prepare("
        SELECT t.*, u.username, u.email, u.full_name, u.is_active
        FROM teachers t
        JOIN users u ON t.user_id = u.id
        WHERE t.id = ?
    ");
    $edit_stmt->bind_param("i", $edit_id);
    $edit_stmt->execute();
    $edit_result = $edit_stmt->get_result();
    $edit_teacher = $edit_result->fetch_assoc();
    $edit_stmt->close();
}

// Get assign class data if requested
$assign_teacher = null;
if (isset($_GET['assign']) && is_numeric($_GET['assign'])) {
    $assign_id = (int)$_GET['assign'];
    $assign_stmt = $conn->prepare("
        SELECT t.id, u.full_name, t.specialty
        FROM teachers t
        JOIN users u ON t.user_id = u.id
        WHERE t.id = ?
    ");
    $assign_stmt->bind_param("i", $assign_id);
    $assign_stmt->execute();
    $assign_result = $assign_stmt->get_result();
    $assign_teacher = $assign_result->fetch_assoc();
    $assign_stmt->close();
}

// Get teacher classes if requested
$teacher_classes = null;
if (isset($_GET['view_classes']) && is_numeric($_GET['view_classes'])) {
    $view_id = (int)$_GET['view_classes'];
    $teacher_classes = get_teacher_classes($view_id, $conn);
    $teacher_stmt = $conn->prepare("SELECT u.full_name FROM teachers t JOIN users u ON t.user_id = u.id WHERE t.id = ?");
    $teacher_stmt->bind_param("i", $view_id);
    $teacher_stmt->execute();
    $teacher_result = $teacher_stmt->get_result();
    $teacher_name = $teacher_result->fetch_assoc()['full_name'];
    $teacher_stmt->close();
}

// Get statistics
$stats_query = "
    SELECT 
        COUNT(*) as total_teachers,
        SUM(CASE WHEN u.is_active = 1 THEN 1 ELSE 0 END) as active_teachers,
        SUM((SELECT COUNT(*) FROM classes WHERE teacher_id = teachers.id)) as total_classes,
        COUNT(DISTINCT specialty) as total_specialties
    FROM teachers
    JOIN users u ON teachers.user_id = u.id
";
$stats_result = $conn->query($stats_query);
$stats = $stats_result->fetch_assoc();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Teachers - School Management System</title>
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
            border-bottom: 2px solid #2196F3;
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
            border-bottom: 2px solid #2196F3;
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
            border-color: #2196F3;
            box-shadow: 0 0 0 3px rgba(33, 150, 243, 0.1);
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
            background: linear-gradient(135deg, #2196F3 0%, #1976D2 100%);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(33, 150, 243, 0.4);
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
            color: #2196F3;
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
            background: linear-gradient(135deg, #2196F3 0%, #1976D2 100%);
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
            background-color: #bbdefb;
            color: #0d47a1;
        }

        .badge-inactive {
            background-color: #e2e3e5;
            color: #383d41;
        }

        .badge-specialty {
            background-color: #e3f2fd;
            color: #1565c0;
            border: 1px solid #90caf9;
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
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: linear-gradient(135deg, #2196F3 0%, #1976D2 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 1.5rem;
        }

        /* Teacher Card View (for mobile) */
        .teacher-cards {
            display: none;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 1rem;
        }

        .teacher-card {
            background: white;
            border-radius: 10px;
            padding: 1.5rem;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            border-left: 4px solid #2196F3;
            transition: transform 0.3s;
        }

        .teacher-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.15);
        }

        .teacher-card-header {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 1px solid #e2e8f0;
        }

        .teacher-card-info h3 {
            margin-bottom: 0.25rem;
            color: #4a5568;
        }

        .teacher-card-info p {
            color: #718096;
            font-size: 0.875rem;
        }

        .teacher-card-details {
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

            .teacher-cards {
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

            .teacher-card {
                padding: 1rem;
            }

            .teacher-card-details {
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

            .teacher-cards {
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
            color: #1976D2;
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

        /* Classes List */
        .classes-list {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 1rem;
            margin-top: 1rem;
        }

        .class-card {
            background: white;
            padding: 1rem;
            border-radius: 8px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            border-left: 3px solid #2196F3;
        }

        .class-card h4 {
            margin-bottom: 0.5rem;
            color: #4a5568;
        }

        .class-card p {
            color: #718096;
            font-size: 0.875rem;
        }

        /* Teacher Profile */
        .teacher-profile {
            background: white;
            padding: 2rem;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
        }

        .profile-header {
            display: flex;
            align-items: center;
            gap: 2rem;
            margin-bottom: 2rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid #e2e8f0;
        }

        .profile-avatar {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background: linear-gradient(135deg, #2196F3 0%, #1976D2 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.5rem;
            font-weight: bold;
        }

        .profile-info h2 {
            color: #4a5568;
            margin-bottom: 0.5rem;
        }

        .profile-info p {
            color: #718096;
            margin-bottom: 0.25rem;
        }

        .profile-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .profile-stat {
            text-align: center;
            padding: 1rem;
            background: #f8f9fa;
            border-radius: 8px;
        }

        .profile-stat .value {
            font-size: 1.5rem;
            font-weight: bold;
            color: #1976D2;
            display: block;
        }

        .profile-stat .label {
            font-size: 0.875rem;
            color: #718096;
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <h1>👨‍🏫 Manage Teachers</h1>
            <div class="header-info">
                <div class="nav-links">
                    <a href="dashboard.php">Dashboard</a>
                    <a href="students.php">Students</a>
                    <a href="classes.php">Classes</a>
                    <a href="subjects.php">Subjects</a>
                    <a href="scores.php">Scores</a>
                    <?php if ($_SESSION['role'] === 'admin'): ?>
                        <a href="users.php">Users</a>
                    <?php endif; ?>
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
                <h3>Total Teachers</h3>
                <div class="value"><?php echo $stats['total_teachers']; ?></div>
                <div class="subtext">Registered teachers</div>
            </div>
            <div class="stat-card">
                <h3>Active Teachers</h3>
                <div class="value"><?php echo $stats['active_teachers']; ?></div>
                <div class="subtext">Currently active</div>
            </div>
            <div class="stat-card">
                <h3>Classes Assigned</h3>
                <div class="value"><?php echo $stats['total_classes']; ?></div>
                <div class="subtext">Teacher assignments</div>
            </div>
            <div class="stat-card">
                <h3>Specialties</h3>
                <div class="value"><?php echo $stats['total_specialties']; ?></div>
                <div class="subtext">Different specialties</div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="quick-actions">
            <div class="action-card">
                <div>➕</div>
                <h3>Add New Teacher</h3>
                <p>Register a new teacher</p>
                <a href="#add-form" class="btn btn-primary btn-small">Add Now</a>
            </div>
            <div class="action-card">
                <div>📋</div>
                <h3>Export List</h3>
                <p>Download teacher data</p>
                <button onclick="exportTeachers()" class="btn btn-info btn-small">Export</button>
            </div>
            <div class="action-card">
                <div>📊</div>
                <h3>View Reports</h3>
                <p>Teacher performance</p>
                <a href="reports.php?type=teachers" class="btn btn-warning btn-small">View</a>
            </div>
            <div class="action-card">
                <div>🎓</div>
                <h3>Class Assignments</h3>
                <p>Manage class assignments</p>
                <a href="#assign-form" class="btn btn-success btn-small">Manage</a>
            </div>
        </div>

        <!-- View Teacher Classes Section -->
        <?php if (isset($teacher_classes)): ?>
            <div class="form-section">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                    <h2>🏫 Classes Taught by <?php echo htmlspecialchars($teacher_name); ?></h2>
                    <a href="teachers.php" class="btn btn-secondary btn-small">Back to Teachers</a>
                </div>
                
                <?php if (!empty($teacher_classes)): ?>
                    <div class="classes-list">
                        <?php foreach ($teacher_classes as $class): ?>
                            <div class="class-card">
                                <h4><?php echo htmlspecialchars($class['class_name']); ?></h4>
                                <p>Class ID: <?php echo $class['id']; ?></p>
                                <p>Created: <?php echo date('M d, Y', strtotime($class['created_at'])); ?></p>
                                <div style="margin-top: 0.5rem;">
                                    <a href="classes.php?edit=<?php echo $class['id']; ?>" class="btn btn-small btn-primary">Edit Class</a>
                                    <a href="class_details.php?id=<?php echo $class['id']; ?>" class="btn btn-small btn-info">View Details</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state" style="padding: 2rem;">
                        <div>🏫</div>
                        <h3>No Classes Assigned</h3>
                        <p>This teacher doesn't have any assigned classes yet.</p>
                        <a href="teachers.php?assign=<?php echo $_GET['view_classes']; ?>" class="btn btn-primary">Assign Classes</a>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="main-content">
            <!-- Filter Section -->
            <div class="filter-section">
                <h2>🔍 Filter Teachers</h2>
                <form method="GET" action="">
                    <div class="form-group">
                        <div class="search-box">
                            <span class="search-icon">🔍</span>
                            <input type="text" 
                                   name="search" 
                                   class="form-control" 
                                   placeholder="Search by name, username, email or specialty..."
                                   value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Specialty</label>
                        <select name="specialty" class="form-control">
                            <option value="">All Specialties</option>
                            <?php while ($specialty = $specialties_result->fetch_assoc()): ?>
                                <option value="<?php echo $specialty['specialty']; ?>"
                                    <?php if (isset($_GET['specialty']) && $_GET['specialty'] == $specialty['specialty']) echo 'selected'; ?>>
                                    <?php echo htmlspecialchars($specialty['specialty']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                        <?php $specialties_result->data_seek(0); // Reset pointer ?>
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
                        <a href="teachers.php" class="btn btn-secondary">Clear</a>
                    </div>
                    
                    <?php if (isset($_GET['search']) || isset($_GET['specialty']) || isset($_GET['status'])): ?>
                        <div class="filter-tags">
                            <?php if (isset($_GET['search']) && !empty($_GET['search'])): ?>
                                <span class="filter-tag">
                                    Search: <?php echo htmlspecialchars($_GET['search']); ?>
                                    <span class="remove" onclick="removeFilter('search')">×</span>
                                </span>
                            <?php endif; ?>
                            <?php if (isset($_GET['specialty']) && !empty($_GET['specialty'])): ?>
                                <span class="filter-tag">
                                    Specialty: <?php echo htmlspecialchars($_GET['specialty']); ?>
                                    <span class="remove" onclick="removeFilter('specialty')">×</span>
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
                <!-- Add/Edit Teacher Form -->
                <div class="form-section" id="add-form">
                    <h2><?php echo $edit_teacher ? '✏️ Edit Teacher' : '➕ Add New Teacher'; ?></h2>
                    <form method="POST" action="">
                        <input type="hidden" name="action" value="<?php echo $edit_teacher ? 'edit' : 'add'; ?>">
                        <?php if ($edit_teacher): ?>
                            <input type="hidden" name="teacher_id" value="<?php echo $edit_teacher['id']; ?>">
                        <?php endif; ?>
                        
                        <div class="form-row">
                            <?php if (!$edit_teacher): ?>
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
                                           <?php echo !$edit_teacher ? 'required' : ''; ?>
                                           placeholder="Enter password (min 6 characters)"
                                           minlength="6">
                                </div>
                            <?php endif; ?>
                            
                            <div class="form-group">
                                <label class="required">Full Name</label>
                                <input type="text" 
                                       name="full_name" 
                                       class="form-control" 
                                       required 
                                       placeholder="Enter full name"
                                       value="<?php echo $edit_teacher ? htmlspecialchars($edit_teacher['full_name']) : ''; ?>">
                            </div>
                            
                            <div class="form-group">
                                <label>Specialty</label>
                                <input type="text" 
                                       name="specialty" 
                                       class="form-control" 
                                       placeholder="e.g., Mathematics, Science, English"
                                       value="<?php echo $edit_teacher ? htmlspecialchars($edit_teacher['specialty']) : ''; ?>">
                            </div>
                            
                            <?php if ($edit_teacher): ?>
                                <div class="form-group">
                                    <label>Status</label>
                                    <div style="margin-top: 0.5rem;">
                                        <label style="display: flex; align-items: center; gap: 0.5rem;">
                                            <input type="checkbox" 
                                                   name="is_active" 
                                                   value="1" 
                                                   <?php echo $edit_teacher['is_active'] ? 'checked' : ''; ?>>
                                            Active Account
                                        </label>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="btn-group">
                            <button type="submit" class="btn btn-primary">
                                <?php echo $edit_teacher ? 'Update Teacher' : 'Add Teacher'; ?>
                            </button>
                            <?php if ($edit_teacher): ?>
                                <a href="teachers.php" class="btn btn-secondary">Cancel</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>

                <!-- Assign Class Form (if requested) -->
                <?php if ($assign_teacher): ?>
                    <div class="form-section" id="assign-form">
                        <h2>🎓 Assign Class to Teacher</h2>
                        <form method="POST" action="">
                            <input type="hidden" name="action" value="assign_class">
                            <input type="hidden" name="teacher_id" value="<?php echo $assign_teacher['id']; ?>">
                            
                            <div class="form-group">
                                <label>Teacher</label>
                                <input type="text" 
                                       class="form-control" 
                                       value="<?php echo htmlspecialchars($assign_teacher['full_name']); ?>" 
                                       readonly>
                                <?php if ($assign_teacher['specialty']): ?>
                                    <small class="text-muted">Specialty: <?php echo htmlspecialchars($assign_teacher['specialty']); ?></small>
                                <?php endif; ?>
                            </div>
                            
                            <div class="form-group">
                                <label>Select Class to Assign</label>
                                <select name="class_id" class="form-control">
                                    <option value="">-- Select Class --</option>
                                    <?php while ($class = $classes_result->fetch_assoc()): ?>
                                        <option value="<?php echo $class['id']; ?>">
                                            <?php echo htmlspecialchars($class['class_name']); ?>
                                            <?php if ($class['teacher_name']): ?>
                                                (Currently: <?php echo htmlspecialchars($class['teacher_name']); ?>)
                                            <?php else: ?>
                                                (No teacher assigned)
                                            <?php endif; ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                                <?php $classes_result->data_seek(0); // Reset pointer ?>
                            </div>
                            
                            <div class="btn-group">
                                <button type="submit" class="btn btn-primary">Assign Class</button>
                                <a href="teachers.php" class="btn btn-secondary">Cancel</a>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>

                <!-- Action Buttons for Teachers List -->
                <div class="action-buttons">
                    <h2 style="margin: 0;">👨‍🏫 Teachers List</h2>
                    <div class="btn-group">
                        <button onclick="printTeachers()" class="btn btn-small btn-secondary">Print</button>
                        <button onclick="exportTeachers()" class="btn btn-small btn-success">Export CSV</button>
                        <button onclick="viewTeacherStats()" class="btn btn-small btn-info">View Stats</button>
                    </div>
                </div>

                <!-- Teachers List -->
                <div class="form-section">
                    <div class="table-responsive">
                        <?php if ($teachers_result->num_rows > 0): ?>
                            <!-- Desktop Table -->
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Teacher</th>
                                        <th>Specialty</th>
                                        <th>Classes</th>
                                        <th>Subjects</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($teacher = $teachers_result->fetch_assoc()): ?>
                                        <tr>
                                            <td><?php echo $teacher['id']; ?></td>
                                            <td>
                                                <div style="display: flex; align-items: center; gap: 10px;">
                                                    <div class="avatar">
                                                        <?php echo strtoupper(substr($teacher['full_name'], 0, 1)); ?>
                                                    </div>
                                                    <div>
                                                        <strong><?php echo htmlspecialchars($teacher['full_name']); ?></strong>
                                                        <div style="font-size: 0.875rem; color: #666;">
                                                            <?php echo htmlspecialchars($teacher['email']); ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <?php if ($teacher['specialty']): ?>
                                                    <span class="badge badge-specialty"><?php echo htmlspecialchars($teacher['specialty']); ?></span>
                                                <?php else: ?>
                                                    <span class="badge badge-warning">Not Specified</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($teacher['class_count'] > 0): ?>
                                                    <div>
                                                        <span class="badge badge-primary"><?php echo $teacher['class_count']; ?> classes</span>
                                                        <div style="font-size: 0.875rem; margin-top: 0.25rem;">
                                                            <a href="teachers.php?view_classes=<?php echo $teacher['id']; ?>" 
                                                               class="text-primary" style="text-decoration: none;">
                                                                View Classes →
                                                            </a>
                                                        </div>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="badge badge-warning">No classes</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($teacher['subject_count'] > 0): ?>
                                                    <span class="badge badge-info"><?php echo $teacher['subject_count']; ?> subjects</span>
                                                <?php else: ?>
                                                    <span class="badge badge-inactive">No subjects</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($teacher['is_active']): ?>
                                                    <span class="status-active">Active</span>
                                                <?php else: ?>
                                                    <span class="status-inactive">Inactive</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="btn-group">
                                                    <a href="teachers.php?edit=<?php echo $teacher['id']; ?>" 
                                                       class="btn btn-small btn-primary">Edit</a>
                                                    <a href="teachers.php?assign=<?php echo $teacher['id']; ?>" 
                                                       class="btn btn-small btn-info">Assign Class</a>
                                                    <a href="teachers.php?view_classes=<?php echo $teacher['id']; ?>" 
                                                       class="btn btn-small btn-secondary">View Classes</a>
                                                    <form method="POST" action="" style="display: inline;">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="teacher_id" value="<?php echo $teacher['id']; ?>">
                                                        <button type="submit" 
                                                                class="btn btn-small btn-danger"
                                                                onclick="return confirm('Are you sure? This will delete the teacher account and all associated data.');">
                                                            Delete
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>

                            <!-- Mobile Cards -->
                            <div class="teacher-cards">
                                <?php $teachers_result->data_seek(0); // Reset pointer for cards ?>
                                <?php while ($teacher = $teachers_result->fetch_assoc()): ?>
                                    <div class="teacher-card">
                                        <div class="teacher-card-header">
                                            <div class="avatar">
                                                <?php echo strtoupper(substr($teacher['full_name'], 0, 1)); ?>
                                            </div>
                                            <div class="teacher-card-info">
                                                <h3><?php echo htmlspecialchars($teacher['full_name']); ?></h3>
                                                <p><?php echo htmlspecialchars($teacher['email']); ?></p>
                                            </div>
                                        </div>
                                        
                                        <div class="teacher-card-details">
                                            <div class="detail-item">
                                                <label>Username</label>
                                                <span><?php echo htmlspecialchars($teacher['username']); ?></span>
                                            </div>
                                            <div class="detail-item">
                                                <label>Specialty</label>
                                                <span>
                                                    <?php if ($teacher['specialty']): ?>
                                                        <?php echo htmlspecialchars($teacher['specialty']); ?>
                                                    <?php else: ?>
                                                        Not Specified
                                                    <?php endif; ?>
                                                </span>
                                            </div>
                                            <div class="detail-item">
                                                <label>Classes</label>
                                                <span>
                                                    <?php if ($teacher['class_count'] > 0): ?>
                                                        <?php echo $teacher['class_count']; ?> classes
                                                    <?php else: ?>
                                                        No classes
                                                    <?php endif; ?>
                                                </span>
                                            </div>
                                            <div class="detail-item">
                                                <label>Subjects</label>
                                                <span>
                                                    <?php if ($teacher['subject_count'] > 0): ?>
                                                        <?php echo $teacher['subject_count']; ?> subjects
                                                    <?php else: ?>
                                                        No subjects
                                                    <?php endif; ?>
                                                </span>
                                            </div>
                                            <div class="detail-item">
                                                <label>Status</label>
                                                <span class="<?php echo $teacher['is_active'] ? 'status-active' : 'status-inactive'; ?>">
                                                    <?php echo $teacher['is_active'] ? 'Active' : 'Inactive'; ?>
                                                </span>
                                            </div>
                                            <div class="detail-item">
                                                <label>Registered</label>
                                                <span><?php echo date('M d, Y', strtotime($teacher['registered_date'])); ?></span>
                                            </div>
                                        </div>
                                        
                                        <div class="btn-group">
                                            <a href="teachers.php?edit=<?php echo $teacher['id']; ?>" 
                                               class="btn btn-small btn-primary">Edit</a>
                                            <a href="teachers.php?assign=<?php echo $teacher['id']; ?>" 
                                               class="btn btn-small btn-info">Assign Class</a>
                                            <a href="teachers.php?view_classes=<?php echo $teacher['id']; ?>" 
                                               class="btn btn-small btn-secondary">Classes</a>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            </div>
                        <?php else: ?>
                            <div class="empty-state">
                                <div>👨‍🏫</div>
                                <h3>No Teachers Found</h3>
                                <p><?php echo isset($_GET['search']) ? 'Try a different search term' : 'Add your first teacher using the form above'; ?></p>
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

        // Export teachers function
        function exportTeachers() {
            // Get current filters
            const search = "<?php echo $_GET['search'] ?? ''; ?>";
            const specialty = "<?php echo $_GET['specialty'] ?? ''; ?>";
            const status = "<?php echo $_GET['status'] ?? ''; ?>";
            
            // Build export URL
            let exportUrl = 'export_teachers.php?';
            if (search) exportUrl += 'search=' + encodeURIComponent(search) + '&';
            if (specialty) exportUrl += 'specialty=' + encodeURIComponent(specialty) + '&';
            if (status) exportUrl += 'status=' + status;
            
            // Open in new tab
            window.open(exportUrl, '_blank');
        }

        // Print teachers
        function printTeachers() {
            window.print();
        }

        // View teacher statistics
        function viewTeacherStats() {
            const totalTeachers = <?php echo $stats['total_teachers']; ?>;
            const activeTeachers = <?php echo $stats['active_teachers']; ?>;
            const totalClasses = <?php echo $stats['total_classes']; ?>;
            const totalSpecialties = <?php echo $stats['total_specialties']; ?>;
            
            alert(`📊 Teacher Statistics:\n\n` +
                  `Total Teachers: ${totalTeachers}\n` +
                  `Active Teachers: ${activeTeachers}\n` +
                  `Classes Assigned: ${totalClasses}\n` +
                  `Different Specialties: ${totalSpecialties}`);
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
                    
                    if (!isValid) {
                        e.preventDefault();
                        alert('Please fill all required fields!');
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

            // Auto-suggest specialty based on common patterns
            const specialtyInput = document.querySelector('input[name="specialty"]');
            if (specialtyInput) {
                specialtyInput.addEventListener('input', function() {
                    const value = this.value.toLowerCase();
                    const datalist = document.getElementById('specialty-suggestions');
                    
                    if (!datalist) {
                        const datalist = document.createElement('datalist');
                        datalist.id = 'specialty-suggestions';
                        datalist.innerHTML = `
                            <option value="Mathematics">
                            <option value="Science">
                            <option value="Physics">
                            <option value="Chemistry">
                            <option value="Biology">
                            <option value="English">
                            <option value="History">
                            <option value="Geography">
                            <option value="Computer Science">
                            <option value="Physical Education">
                            <option value="Art">
                            <option value="Music">
                            <option value="Languages">
                        `;
                        this.parentNode.appendChild(datalist);
                        this.setAttribute('list', 'specialty-suggestions');
                    }
                });
            }
        });

        // Teacher performance calculator
        function calculateTeacherPerformance(teacherId) {
            // This would be implemented with AJAX in a real application
            alert('Teacher performance calculation would be implemented with actual data.');
        }

        // Quick teacher search
        function quickTeacherSearch() {
            const searchInput = document.querySelector('input[name="search"]');
            if (searchInput) {
                searchInput.focus();
            }
        }

        // Copy teacher info
        function copyTeacherInfo(teacherId, teacherName) {
            const info = `Teacher ID: ${teacherId}\nName: ${teacherName}`;
            navigator.clipboard.writeText(info).then(function() {
                alert('Teacher information copied to clipboard!');
            });
        }
    </script>
</body>
</html>
<?php 
// Close connections
$stmt->close();
$conn->close(); 
?>