<?php
// students.php
require_once 'db.php';

// Check if user is logged in
if (!is_logged_in()) {
    header("Location: login.php");
    exit();
}

// Only admin, teachers, and students can access this page
$allowed_roles = ['admin', 'teacher', 'student'];
if (!in_array($_SESSION['role'], $allowed_roles)) {
    header("Location: dashboard.php");
    exit();
}

$message = '';
$error = '';

// Helper function to check if class exists in database (rename to avoid conflict)
function class_exists_in_db($class_id, $conn) {
    $stmt = $conn->prepare("SELECT id FROM classes WHERE id = ?");
    $stmt->bind_param("i", $class_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $exists = $result->num_rows > 0;
    $stmt->close();
    return $exists;
}

// Helper function to check if index number exists
function index_number_exists($index_number, $exclude_id = null, $conn) {
    if ($exclude_id) {
        $stmt = $conn->prepare("SELECT id FROM students WHERE index_number = ? AND id != ?");
        $stmt->bind_param("si", $index_number, $exclude_id);
    } else {
        $stmt = $conn->prepare("SELECT id FROM students WHERE index_number = ?");
        $stmt->bind_param("s", $index_number);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $exists = $result->num_rows > 0;
    $stmt->close();
    return $exists;
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Handle Add/Edit Student
    if (isset($_POST['action'])) {
        $action = $_POST['action'];
        
        if ($action === 'add') {
            // Add new student
            $username = trim($_POST['username'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $full_name = trim($_POST['full_name'] ?? '');
            $password = $_POST['password'] ?? '';
            $index_number = trim($_POST['index_number'] ?? '');
            $class_id = !empty($_POST['class_id']) ? (int)$_POST['class_id'] : NULL;
            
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
                // Check if index number exists (if provided)
                elseif ($index_number && index_number_exists($index_number, null, $conn)) {
                    $error = "Index number already exists!";
                }
                // Check if class exists (if provided)
                elseif ($class_id && !class_exists_in_db($class_id, $conn)) {
                    $error = "Selected class does not exist!";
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
                            VALUES (?, ?, ?, ?, 'student')
                        ");
                        $stmt->bind_param("ssss", $username, $email, $password_hash, $full_name);
                        $stmt->execute();
                        $user_id = $conn->insert_id;
                        $stmt->close();
                        
                        // Insert into students table
                        $stmt = $conn->prepare("
                            INSERT INTO students (user_id, index_number, class_id) 
                            VALUES (?, ?, ?)
                        ");
                        $stmt->bind_param("isi", $user_id, $index_number, $class_id);
                        $stmt->execute();
                        $stmt->close();
                        
                        $conn->commit();
                        $message = "Student added successfully!";
                    } catch (Exception $e) {
                        $conn->rollback();
                        $error = "Error adding student: " . $e->getMessage();
                    }
                }
            }
        } 
        elseif ($action === 'edit' && isset($_POST['student_id'])) {
            // Edit existing student
            $student_id = (int)$_POST['student_id'];
            $full_name = trim($_POST['full_name'] ?? '');
            $index_number = trim($_POST['index_number'] ?? '');
            $class_id = !empty($_POST['class_id']) ? (int)$_POST['class_id'] : NULL;
            $is_active = isset($_POST['is_active']) ? 1 : 0;
            
            // Get user_id for this student
            $stmt = $conn->prepare("SELECT user_id FROM students WHERE id = ?");
            $stmt->bind_param("i", $student_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $student = $result->fetch_assoc();
            $stmt->close();
            
            if (!$student) {
                $error = "Student not found!";
            } elseif (empty($full_name)) {
                $error = "Full name is required!";
            } elseif ($index_number && index_number_exists($index_number, $student_id, $conn)) {
                $error = "Index number already exists!";
            } elseif ($class_id && !class_exists_in_db($class_id, $conn)) {
                $error = "Selected class does not exist!";
            } else {
                // Update users table
                $stmt = $conn->prepare("
                    UPDATE users 
                    SET full_name = ?, is_active = ?
                    WHERE id = ?
                ");
                $stmt->bind_param("sii", $full_name, $is_active, $student['user_id']);
                $stmt->execute();
                $stmt->close();
                
                // Update students table
                $stmt = $conn->prepare("
                    UPDATE students 
                    SET index_number = ?, class_id = ?
                    WHERE id = ?
                ");
                $stmt->bind_param("sii", $index_number, $class_id, $student_id);
                
                if ($stmt->execute()) {
                    $message = "Student updated successfully!";
                } else {
                    $error = "Error updating student: " . $conn->error;
                }
                $stmt->close();
            }
        } 
        elseif ($action === 'delete' && isset($_POST['student_id'])) {
            // Delete student
            $student_id = (int)$_POST['student_id'];
            
            // Get user_id first
            $stmt = $conn->prepare("SELECT user_id FROM students WHERE id = ?");
            $stmt->bind_param("i", $student_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $student = $result->fetch_assoc();
            $stmt->close();
            
            if (!$student) {
                $error = "Student not found!";
            } else {
                // Check if student has scores
                $check_stmt = $conn->prepare("SELECT COUNT(*) as score_count FROM scores WHERE student_id = ?");
                $check_stmt->bind_param("i", $student_id);
                $check_stmt->execute();
                $check_result = $check_stmt->get_result();
                $score_count = $check_result->fetch_assoc()['score_count'];
                $check_stmt->close();
                
                if ($score_count > 0) {
                    $error = "Cannot delete student with recorded scores!";
                } else {
                    // Start transaction
                    $conn->begin_transaction();
                    
                    try {
                        // Delete student record
                        $stmt = $conn->prepare("DELETE FROM students WHERE id = ?");
                        $stmt->bind_param("i", $student_id);
                        $stmt->execute();
                        $stmt->close();
                        
                        // Delete user account
                        $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
                        $stmt->bind_param("i", $student['user_id']);
                        $stmt->execute();
                        $stmt->close();
                        
                        $conn->commit();
                        $message = "Student deleted successfully!";
                    } catch (Exception $e) {
                        $conn->rollback();
                        $error = "Error deleting student: " . $e->getMessage();
                    }
                }
            }
        } 
        elseif ($action === 'assign_class' && isset($_POST['student_id']) && isset($_POST['class_id'])) {
            // Assign student to class
            $student_id = (int)$_POST['student_id'];
            $class_id = !empty($_POST['class_id']) ? (int)$_POST['class_id'] : NULL;
            
            if ($class_id && !class_exists_in_db($class_id, $conn)) {
                $error = "Selected class does not exist!";
            } else {
                $stmt = $conn->prepare("UPDATE students SET class_id = ? WHERE id = ?");
                $stmt->bind_param("ii", $class_id, $student_id);
                
                if ($stmt->execute()) {
                    $message = "Class assigned successfully!";
                } else {
                    $error = "Error assigning class: " . $conn->error;
                }
                $stmt->close();
            }
        }
    }
}

// Get all students with user and class information
$students_query = "
    SELECT s.*, 
           u.username, 
           u.email, 
           u.full_name, 
           u.is_active,
           u.created_at as registered_date,
           c.class_name,
           (SELECT COUNT(*) FROM scores WHERE student_id = s.id) as score_count,
           (SELECT AVG(score) FROM scores WHERE student_id = s.id) as average_score
    FROM students s
    JOIN users u ON s.user_id = u.id
    LEFT JOIN classes c ON s.class_id = c.id
";

// Add filters if requested
$where_clauses = [];
$params = [];
$types = "";

// Search filter
if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search = "%" . $_GET['search'] . "%";
    $where_clauses[] = "(u.username LIKE ? OR u.full_name LIKE ? OR u.email LIKE ? OR s.index_number LIKE ?)";
    $params = array_merge($params, [$search, $search, $search, $search]);
    $types .= "ssss";
}

// Class filter
if (isset($_GET['class_id']) && !empty($_GET['class_id'])) {
    $where_clauses[] = "s.class_id = ?";
    $params[] = $_GET['class_id'];
    $types .= "i";
}

// Status filter
if (isset($_GET['status']) && in_array($_GET['status'], ['active', 'inactive'])) {
    $where_clauses[] = "u.is_active = ?";
    $params[] = ($_GET['status'] === 'active') ? 1 : 0;
    $types .= "i";
}

// Build final query
if (!empty($where_clauses)) {
    $students_query .= " WHERE " . implode(" AND ", $where_clauses);
}
$students_query .= " ORDER BY u.full_name"; // FIXED: Ensure proper spacing before ORDER BY

// Prepare and execute query
if (!empty($params)) {
    $stmt = $conn->prepare($students_query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
} else {
    $stmt = $conn->prepare($students_query);
    $stmt->execute();
}
$students_result = $stmt->get_result();

// Get all classes for dropdown
$classes_query = "SELECT id, class_name FROM classes ORDER BY class_name";
$classes_result = $conn->query($classes_query);

// Get edit student data if requested
$edit_student = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $edit_stmt = $conn->prepare("
        SELECT s.*, u.username, u.email, u.full_name, u.is_active
        FROM students s
        JOIN users u ON s.user_id = u.id
        WHERE s.id = ?
    ");
    $edit_stmt->bind_param("i", $edit_id);
    $edit_stmt->execute();
    $edit_result = $edit_stmt->get_result();
    $edit_student = $edit_result->fetch_assoc();
    $edit_stmt->close();
}

// Get assign class data if requested
$assign_student = null;
if (isset($_GET['assign']) && is_numeric($_GET['assign'])) {
    $assign_id = (int)$_GET['assign'];
    $assign_stmt = $conn->prepare("
        SELECT s.id, u.full_name, s.class_id
        FROM students s
        JOIN users u ON s.user_id = u.id
        WHERE s.id = ?
    ");
    $assign_stmt->bind_param("i", $assign_id);
    $assign_stmt->execute();
    $assign_result = $assign_stmt->get_result();
    $assign_student = $assign_result->fetch_assoc();
    $assign_stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Students - School Management System</title>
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
            color: #0a0549ff;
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
            border-bottom: 2px solid #0a0549ff;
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
            border-bottom: 2px solid #0a0549ff;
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
            border-color: #0a0549ff;
            box-shadow: 0 0 0 3px rgba(87, 90, 224, 0.1);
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
            background: linear-gradient(135deg, #0a0549ff 0%, #0a0549ff 100%);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(76, 175, 80, 0.4);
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
            color: #0a0549ff;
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
            background: linear-gradient(135deg, #0a0549ff 0%, #0a0549ff 100%);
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
            color: #140661ff;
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

        /* Status Indicators */
        .status-active {
            color: #0a0549ff;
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
            background: linear-gradient(135deg, #0a0549ff 0%, #0a0549ff 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 1.2rem;
        }

        /* Student Card View (for mobile) */
        .student-cards {
            display: none;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 1rem;
        }

        .student-card {
            background: white;
            border-radius: 10px;
            padding: 1.5rem;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            border-left: 4px solid  #140661ff;
        }

        .student-card-header {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .student-card-info h3 {
            margin-bottom: 0.25rem;
            color: #4a5568;
        }

        .student-card-info p {
            color: #718096;
            font-size: 0.875rem;
        }

        .student-card-details {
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

            .student-cards {
                display: grid;
            }

            .action-card {
                padding: 1rem;
            }

            .filter-section {
                position: static;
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

            .student-card {
                padding: 1rem;
            }

            .student-card-details {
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
            .quick-actions {
                display: none;
            }

            .data-table {
                box-shadow: none;
                border: 1px solid #ddd;
            }

            .student-cards {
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
            color: #140661ff;
        }

        .stat-card .subtext {
            color: #718096;
            font-size: 0.875rem;
            margin-top: 0.5rem;
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <h1>👨‍🎓 Manage Students</h1>
            <div class="header-info">
                <div class="nav-links">
                    <a href="dashboard.php">Dashboard</a>
                    <a href="classes.php">Classes</a>
                    <a href="teachers.php">Teachers</a>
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
        <?php
        // Get statistics
        $stats_stmt = $conn->prepare("
            SELECT 
                COUNT(*) as total_students,
                SUM(CASE WHEN u.is_active = 1 THEN 1 ELSE 0 END) as active_students,
                SUM(CASE WHEN s.class_id IS NOT NULL THEN 1 ELSE 0 END) as assigned_students,
                (SELECT COUNT(DISTINCT class_id) FROM students WHERE class_id IS NOT NULL) as classes_with_students
            FROM students s
            JOIN users u ON s.user_id = u.id
        ");
        $stats_stmt->execute();
        $stats_result = $stats_stmt->get_result();
        $stats = $stats_result->fetch_assoc();
        $stats_stmt->close();
        ?>
        
        <div class="stats-grid">
            <div class="stat-card">
                <h3>Total Students</h3>
                <div class="value"><?php echo $stats['total_students']; ?></div>
                <div class="subtext">Registered students</div>
            </div>
            <div class="stat-card">
                <h3>Active Students</h3>
                <div class="value"><?php echo $stats['active_students']; ?></div>
                <div class="subtext">Currently active</div>
            </div>
            <div class="stat-card">
                <h3>Assigned to Classes</h3>
                <div class="value"><?php echo $stats['assigned_students']; ?></div>
                <div class="subtext">Have class assignments</div>
            </div>
            <div class="stat-card">
                <h3>Classes with Students</h3>
                <div class="value"><?php echo $stats['classes_with_students']; ?></div>
                <div class="subtext">Active classes</div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="quick-actions">
            <div class="action-card">
                <div>➕</div>
                <h3>Add New Student</h3>
                <p>Register a new student</p>
                <a href="#add-form" class="btn btn-primary btn-small">Add Now</a>
            </div>
            <div class="action-card">
                <div>📋</div>
                <h3>Export List</h3>
                <p>Download student data</p>
                <button onclick="exportData()" class="btn btn-info btn-small">Export</button>
            </div>
            <div class="action-card">
                <div>📊</div>
                <h3>View Reports</h3>
                <p>Student performance</p>
                <a href="reports.php?type=students" class="btn btn-warning btn-small">View</a>
            </div>
            <div class="action-card">
                <div>🎓</div>
                <h3>Class Assignments</h3>
                <p>Manage class assignments</p>
                <a href="#assign-form" class="btn btn-secondary btn-small">Manage</a>
            </div>
        </div>

        <div class="main-content">
            <!-- Filter Section -->
            <div class="filter-section">
                <h2>🔍 Filter Students</h2>
                <form method="GET" action="">
                    <div class="form-group">
                        <div class="search-box">
                            <span class="search-icon">🔍</span>
                            <input type="text" 
                                   name="search" 
                                   class="form-control" 
                                   placeholder="Search by name, username, email or index..."
                                   value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Class</label>
                        <select name="class_id" class="form-control">
                            <option value="">All Classes</option>
                            <?php while ($class = $classes_result->fetch_assoc()): ?>
                                <option value="<?php echo $class['id']; ?>"
                                    <?php if (isset($_GET['class_id']) && $_GET['class_id'] == $class['id']) echo 'selected'; ?>>
                                    <?php echo htmlspecialchars($class['class_name']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                        <?php $classes_result->data_seek(0); // Reset pointer ?>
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
                        <a href="students.php" class="btn btn-secondary">Clear</a>
                    </div>
                    
                    <?php if (isset($_GET['search']) || isset($_GET['class_id']) || isset($_GET['status'])): ?>
                        <div class="filter-tags">
                            <?php if (isset($_GET['search']) && !empty($_GET['search'])): ?>
                                <span class="filter-tag">
                                    Search: <?php echo htmlspecialchars($_GET['search']); ?>
                                    <span class="remove" onclick="removeFilter('search')">×</span>
                                </span>
                            <?php endif; ?>
                            <?php if (isset($_GET['class_id']) && !empty($_GET['class_id'])): 
                                $class_stmt = $conn->prepare("SELECT class_name FROM classes WHERE id = ?");
                                $class_stmt->bind_param("i", $_GET['class_id']);
                                $class_stmt->execute();
                                $class_result = $class_stmt->get_result();
                                $class_name = $class_result->fetch_assoc()['class_name'] ?? 'Unknown';
                                $class_stmt->close();
                            ?>
                                <span class="filter-tag">
                                    Class: <?php echo htmlspecialchars($class_name); ?>
                                    <span class="remove" onclick="removeFilter('class_id')">×</span>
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
                <!-- Add/Edit Student Form -->
                <div class="form-section" id="add-form">
                    <h2><?php echo $edit_student ? '✏️ Edit Student' : '➕ Add New Student'; ?></h2>
                    <form method="POST" action="">
                        <input type="hidden" name="action" value="<?php echo $edit_student ? 'edit' : 'add'; ?>">
                        <?php if ($edit_student): ?>
                            <input type="hidden" name="student_id" value="<?php echo $edit_student['id']; ?>">
                        <?php endif; ?>
                        
                        <div class="form-row">
                            <?php if (!$edit_student): ?>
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
                                           <?php echo !$edit_student ? 'required' : ''; ?>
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
                                       value="<?php echo $edit_student ? htmlspecialchars($edit_student['full_name']) : ''; ?>">
                            </div>
                            
                            <div class="form-group">
                                <label>Index Number</label>
                                <input type="text" 
                                       name="index_number" 
                                       class="form-control" 
                                       placeholder="Enter index number"
                                       value="<?php echo $edit_student ? htmlspecialchars($edit_student['index_number']) : ''; ?>">
                            </div>
                            
                            <div class="form-group">
                                <label>Class</label>
                                <select name="class_id" class="form-control">
                                    <option value="">-- Select Class --</option>
                                    <?php while ($class = $classes_result->fetch_assoc()): ?>
                                        <option value="<?php echo $class['id']; ?>"
                                            <?php if (($edit_student && $edit_student['class_id'] == $class['id']) || 
                                                      ($assign_student && $assign_student['class_id'] == $class['id'])) echo 'selected'; ?>>
                                            <?php echo htmlspecialchars($class['class_name']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                                <?php $classes_result->data_seek(0); // Reset pointer ?>
                            </div>
                            
                            <?php if ($edit_student): ?>
                                <div class="form-group">
                                    <label>Status</label>
                                    <div style="margin-top: 0.5rem;">
                                        <label style="display: flex; align-items: center; gap: 0.5rem;">
                                            <input type="checkbox" 
                                                   name="is_active" 
                                                   value="1" 
                                                   <?php echo $edit_student['is_active'] ? 'checked' : ''; ?>>
                                            Active Account
                                        </label>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="btn-group">
                            <button type="submit" class="btn btn-primary">
                                <?php echo $edit_student ? 'Update Student' : 'Add Student'; ?>
                            </button>
                            <?php if ($edit_student): ?>
                                <a href="students.php" class="btn btn-secondary">Cancel</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>

                <!-- Assign Class Form (if requested) -->
                <?php if ($assign_student): ?>
                    <div class="form-section" id="assign-form">
                        <h2>🎓 Assign Class to Student</h2>
                        <form method="POST" action="">
                            <input type="hidden" name="action" value="assign_class">
                            <input type="hidden" name="student_id" value="<?php echo $assign_student['id']; ?>">
                            
                            <div class="form-group">
                                <label>Student</label>
                                <input type="text" 
                                       class="form-control" 
                                       value="<?php echo htmlspecialchars($assign_student['full_name']); ?>" 
                                       readonly>
                            </div>
                            
                            <div class="form-group">
                                <label>Select Class</label>
                                <select name="class_id" class="form-control">
                                    <option value="">-- No Class --</option>
                                    <?php while ($class = $classes_result->fetch_assoc()): ?>
                                        <option value="<?php echo $class['id']; ?>"
                                            <?php if ($assign_student['class_id'] == $class['id']) echo 'selected'; ?>>
                                            <?php echo htmlspecialchars($class['class_name']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                                <?php $classes_result->data_seek(0); // Reset pointer ?>
                            </div>
                            
                            <div class="btn-group">
                                <button type="submit" class="btn btn-primary">Assign Class</button>
                                <a href="students.php" class="btn btn-secondary">Cancel</a>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>

                <!-- Students List -->
                <div class="form-section">
                    <h2>📋 Students List</h2>
                    <div class="table-responsive">
                        <?php if ($students_result->num_rows > 0): ?>
                            <!-- Desktop Table -->
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Student</th>
                                        <th>Username</th>
                                        <th>Index No.</th>
                                        <th>Class</th>
                                        <th>Scores</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($student = $students_result->fetch_assoc()): ?>
                                        <tr>
                                            <td><?php echo $student['id']; ?></td>
                                            <td>
                                                <div style="display: flex; align-items: center; gap: 10px;">
                                                    <div class="avatar">
                                                        <?php echo strtoupper(substr($student['full_name'], 0, 1)); ?>
                                                    </div>
                                                    <div>
                                                        <strong><?php echo htmlspecialchars($student['full_name']); ?></strong>
                                                        <div style="font-size: 0.875rem; color: #666;">
                                                            <?php echo htmlspecialchars($student['email']); ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td><?php echo htmlspecialchars($student['username']); ?></td>
                                            <td>
                                                <?php if ($student['index_number']): ?>
                                                    <span class="badge badge-primary"><?php echo htmlspecialchars($student['index_number']); ?></span>
                                                <?php else: ?>
                                                    <span class="badge badge-warning">Not Set</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($student['class_name']): ?>
                                                    <span class="badge badge-info"><?php echo htmlspecialchars($student['class_name']); ?></span>
                                                <?php else: ?>
                                                    <span class="badge badge-warning">Not Assigned</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($student['score_count'] > 0): ?>
                                                    <div>
                                                        <span class="badge badge-success"><?php echo $student['score_count']; ?> scores</span>
                                                        <?php if ($student['average_score']): ?>
                                                            <div style="font-size: 0.875rem; margin-top: 0.25rem;">
                                                                Avg: <strong><?php echo number_format($student['average_score'], 1); ?></strong>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="badge badge-inactive">No scores</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($student['is_active']): ?>
                                                    <span class="status-active">Active</span>
                                                <?php else: ?>
                                                    <span class="status-inactive">Inactive</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="btn-group">
                                                    <a href="students.php?edit=<?php echo $student['id']; ?>" 
                                                       class="btn btn-small btn-primary">Edit</a>
                                                    <a href="students.php?assign=<?php echo $student['id']; ?>" 
                                                       class="btn btn-small btn-info">Assign Class</a>
                                                    <a href="student_profile.php?id=<?php echo $student['id']; ?>" 
                                                       class="btn btn-small btn-secondary">View</a>
                                                    <form method="POST" action="" style="display: inline;">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="student_id" value="<?php echo $student['id']; ?>">
                                                        <button type="submit" 
                                                                class="btn btn-small btn-danger"
                                                                onclick="return confirm('Are you sure? This will delete the student account and all associated data.');">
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
                            <div class="student-cards">
                                <?php $students_result->data_seek(0); // Reset pointer for cards ?>
                                <?php while ($student = $students_result->fetch_assoc()): ?>
                                    <div class="student-card">
                                        <div class="student-card-header">
                                            <div class="avatar">
                                                <?php echo strtoupper(substr($student['full_name'], 0, 1)); ?>
                                            </div>
                                            <div class="student-card-info">
                                                <h3><?php echo htmlspecialchars($student['full_name']); ?></h3>
                                                <p><?php echo htmlspecialchars($student['username']); ?></p>
                                            </div>
                                        </div>
                                        
                                        <div class="student-card-details">
                                            <div class="detail-item">
                                                <label>Email</label>
                                                <span><?php echo htmlspecialchars($student['email']); ?></span>
                                            </div>
                                            <div class="detail-item">
                                                <label>Index No.</label>
                                                <span>
                                                    <?php if ($student['index_number']): ?>
                                                        <?php echo htmlspecialchars($student['index_number']); ?>
                                                    <?php else: ?>
                                                        Not Set
                                                    <?php endif; ?>
                                                </span>
                                            </div>
                                            <div class="detail-item">
                                                <label>Class</label>
                                                <span>
                                                    <?php if ($student['class_name']): ?>
                                                        <?php echo htmlspecialchars($student['class_name']); ?>
                                                    <?php else: ?>
                                                        Not Assigned
                                                    <?php endif; ?>
                                                </span>
                                            </div>
                                            <div class="detail-item">
                                                <label>Status</label>
                                                <span class="<?php echo $student['is_active'] ? 'status-active' : 'status-inactive'; ?>">
                                                    <?php echo $student['is_active'] ? 'Active' : 'Inactive'; ?>
                                                </span>
                                            </div>
                                        </div>
                                        
                                        <div class="btn-group">
                                            <a href="students.php?edit=<?php echo $student['id']; ?>" 
                                               class="btn btn-small btn-primary">Edit</a>
                                            <a href="students.php?assign=<?php echo $student['id']; ?>" 
                                               class="btn btn-small btn-info">Assign Class</a>
                                            <a href="student_profile.php?id=<?php echo $student['id']; ?>" 
                                               class="btn btn-small btn-secondary">View</a>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            </div>
                        <?php else: ?>
                            <div class="empty-state">
                                <div>👨‍🎓</div>
                                <h3>No Students Found</h3>
                                <p><?php echo isset($_GET['search']) ? 'Try a different search term' : 'Add your first student using the form above'; ?></p>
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

        // Export data function
        function exportData() {
            // Get current filters
            const search = "<?php echo $_GET['search'] ?? ''; ?>";
            const classId = "<?php echo $_GET['class_id'] ?? ''; ?>";
            const status = "<?php echo $_GET['status'] ?? ''; ?>";
            
            // Build export URL
            let exportUrl = 'export_students.php?';
            if (search) exportUrl += 'search=' + encodeURIComponent(search) + '&';
            if (classId) exportUrl += 'class_id=' + classId + '&';
            if (status) exportUrl += 'status=' + status;
            
            // Open in new tab
            window.open(exportUrl, '_blank');
        }

        // Form validation
        document.addEventListener('DOMContentLoaded', function() {
            const forms = document.querySelectorAll('form');
            forms.forEach(function(form) {
                form.addEventListener('submit', function(e) {
                    // Add any specific validation here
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
        });

        // Quick add feature
        document.addEventListener('DOMContentLoaded', function() {
            // Generate username from name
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
        });

        // Toggle student status
        function toggleStatus(studentId, currentStatus) {
            if (confirm('Are you sure you want to change this student\'s status?')) {
                fetch('toggle_student_status.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'student_id=' + studentId + '&status=' + (currentStatus === 'active' ? 'inactive' : 'active')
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
// Close connection
$stmt->close();
$conn->close(); 
?>