<?php
// subjects.php
require_once 'db.php';

// Check if user is logged in
if (!is_logged_in()) {
    header("Location: login.php");
    exit();
}

// Only admin and teachers can access this page
$allowed_roles = ['admin', 'teacher'];
if (!in_array($_SESSION['role'], $allowed_roles)) {
    header("Location: dashboard.php");
    exit();
}

$message = '';
$error = '';

// Helper function to check if class exists
function class_exists_in_db($class_id, $conn) {
    $stmt = $conn->prepare("SELECT id FROM classes WHERE id = ?");
    $stmt->bind_param("i", $class_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $exists = $result->num_rows > 0;
    $stmt->close();
    return $exists;
}

// Helper function to check if subject name exists in class
function subject_name_exists($subject_name, $class_id, $exclude_id = null, $conn) {
    if ($exclude_id) {
        $stmt = $conn->prepare("SELECT id FROM subjects WHERE subject_name = ? AND class_id = ? AND id != ?");
        $stmt->bind_param("sii", $subject_name, $class_id, $exclude_id);
    } else {
        $stmt = $conn->prepare("SELECT id FROM subjects WHERE subject_name = ? AND class_id = ?");
        $stmt->bind_param("si", $subject_name, $class_id);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $exists = $result->num_rows > 0;
    $stmt->close();
    return $exists;
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Handle Add/Edit Subject
    if (isset($_POST['action'])) {
        $action = $_POST['action'];
        $subject_name = trim($_POST['subject_name'] ?? '');
        $class_id = !empty($_POST['class_id']) ? (int)$_POST['class_id'] : NULL;
        
        if ($action === 'add') {
            // Add new subject
            if (empty($subject_name)) {
                $error = "Subject name is required!";
            } elseif ($class_id && !class_exists_in_db($class_id, $conn)) {
                $error = "Selected class does not exist!";
            } elseif (subject_name_exists($subject_name, $class_id, null, $conn)) {
                $error = "Subject with this name already exists in the selected class!";
            } else {
                $stmt = $conn->prepare("INSERT INTO subjects (subject_name, class_id) VALUES (?, ?)");
                $stmt->bind_param("si", $subject_name, $class_id);
                
                if ($stmt->execute()) {
                    $message = "Subject added successfully!";
                } else {
                    $error = "Error adding subject: " . $conn->error;
                }
                $stmt->close();
            }
        } 
        elseif ($action === 'edit' && isset($_POST['subject_id'])) {
            // Edit existing subject
            $subject_id = (int)$_POST['subject_id'];
            
            if (empty($subject_name)) {
                $error = "Subject name is required!";
            } elseif ($class_id && !class_exists_in_db($class_id, $conn)) {
                $error = "Selected class does not exist!";
            } elseif (subject_name_exists($subject_name, $class_id, $subject_id, $conn)) {
                $error = "Subject with this name already exists in the selected class!";
            } else {
                $stmt = $conn->prepare("UPDATE subjects SET subject_name = ?, class_id = ? WHERE id = ?");
                $stmt->bind_param("sii", $subject_name, $class_id, $subject_id);
                
                if ($stmt->execute()) {
                    $message = "Subject updated successfully!";
                } else {
                    $error = "Error updating subject: " . $conn->error;
                }
                $stmt->close();
            }
        } 
        elseif ($action === 'delete' && isset($_POST['subject_id'])) {
            // Delete subject
            $subject_id = (int)$_POST['subject_id'];
            
            // Check if subject has scores
            $check_stmt = $conn->prepare("SELECT COUNT(*) as score_count FROM scores WHERE subject_id = ?");
            $check_stmt->bind_param("i", $subject_id);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            $score_count = $check_result->fetch_assoc()['score_count'];
            $check_stmt->close();
            
            if ($score_count > 0) {
                $error = "Cannot delete subject with recorded scores!";
            } else {
                $stmt = $conn->prepare("DELETE FROM subjects WHERE id = ?");
                $stmt->bind_param("i", $subject_id);
                
                if ($stmt->execute()) {
                    $message = "Subject deleted successfully!";
                } else {
                    $error = "Error deleting subject: " . $conn->error;
                }
                $stmt->close();
            }
        }
    }
}

// Get all subjects with class information
$subjects_query = "
    SELECT s.*, 
           c.class_name,
           (SELECT COUNT(*) FROM scores WHERE subject_id = s.id) as score_count,
           (SELECT COUNT(DISTINCT student_id) FROM scores WHERE subject_id = s.id) as student_count,
           (SELECT AVG(score) FROM scores WHERE subject_id = s.id) as average_score
    FROM subjects s
    LEFT JOIN classes c ON s.class_id = c.id
";

// Add filters if requested
$where_clauses = [];
$params = [];
$types = "";

// Search filter
if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search = "%" . $_GET['search'] . "%";
    $where_clauses[] = "(s.subject_name LIKE ? OR c.class_name LIKE ?)";
    $params = array_merge($params, [$search, $search]);
    $types .= "ss";
}

// Class filter
if (isset($_GET['class_id']) && !empty($_GET['class_id'])) {
    $where_clauses[] = "s.class_id = ?";
    $params[] = $_GET['class_id'];
    $types .= "i";
}

// Build final query
if (!empty($where_clauses)) {
    $subjects_query .= " WHERE " . implode(" AND ", $where_clauses);
}
$subjects_query .= " ORDER BY s.subject_name";

// Prepare and execute query
if (!empty($params)) {
    $stmt = $conn->prepare($subjects_query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
} else {
    $stmt = $conn->prepare($subjects_query);
    $stmt->execute();
}
$subjects_result = $stmt->get_result();

// Get all classes for dropdown
$classes_query = "SELECT id, class_name FROM classes ORDER BY class_name";
$classes_result = $conn->query($classes_query);

// Get edit subject data if requested
$edit_subject = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $edit_stmt = $conn->prepare("
        SELECT s.*, c.class_name
        FROM subjects s
        LEFT JOIN classes c ON s.class_id = c.id
        WHERE s.id = ?
    ");
    $edit_stmt->bind_param("i", $edit_id);
    $edit_stmt->execute();
    $edit_result = $edit_stmt->get_result();
    $edit_subject = $edit_result->fetch_assoc();
    $edit_stmt->close();
}

// Get statistics
$stats_query = "
    SELECT 
        COUNT(*) as total_subjects,
        COUNT(DISTINCT class_id) as classes_with_subjects,
        SUM((SELECT COUNT(*) FROM scores WHERE subject_id = subjects.id)) as total_scores,
        AVG((SELECT AVG(score) FROM scores WHERE subject_id = subjects.id)) as overall_average
    FROM subjects
";
$stats_result = $conn->query($stats_query);
$stats = $stats_result->fetch_assoc();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Subjects - School Management System</title>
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
            border-bottom: 2px solid #FF9800;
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
            border-bottom: 2px solid #FF9800;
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
            border-color: #FF9800;
            box-shadow: 0 0 0 3px rgba(255, 152, 0, 0.1);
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
            background: linear-gradient(135deg, #FF9800 0%, #F57C00 100%);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(255, 152, 0, 0.4);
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
            color: #FF9800;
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
            background: linear-gradient(135deg, #FF9800 0%, #F57C00 100%);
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

        .badge-orange {
            background-color: #ffe5d0;
            color: #e65100;
            border: 1px solid #ffb74d;
        }

        /* Subject Indicators */
        .subject-math { border-left: 4px solid #FF5722; }
        .subject-science { border-left: 4px solid #4CAF50; }
        .subject-english { border-left: 4px solid #2196F3; }
        .subject-history { border-left: 4px solid #9C27B0; }
        .subject-art { border-left: 4px solid #FF9800; }
        .subject-default { border-left: 4px solid #607D8B; }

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
            background: linear-gradient(135deg, #FF9800 0%, #F57C00 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 1.2rem;
        }

        /* Subject Card View (for mobile) */
        .subject-cards {
            display: none;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 1rem;
        }

        .subject-card {
            background: white;
            border-radius: 10px;
            padding: 1.5rem;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            border-left: 4px solid #FF9800;
            transition: transform 0.3s;
        }

        .subject-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.15);
        }

        .subject-card-header {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 1px solid #e2e8f0;
        }

        .subject-card-info h3 {
            margin-bottom: 0.25rem;
            color: #4a5568;
        }

        .subject-card-info p {
            color: #718096;
            font-size: 0.875rem;
        }

        .subject-card-details {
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

        .subject-icon {
            width: 50px;
            height: 50px;
            border-radius: 10px;
            background: linear-gradient(135deg, #FF9800 0%, #F57C00 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            font-weight: bold;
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

            .subject-cards {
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

            .subject-card {
                padding: 1rem;
            }

            .subject-card-details {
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

            .subject-cards {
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
            color: #F57C00;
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

        /* Subject Categories */
        .subject-categories {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin-bottom: 1.5rem;
        }

        .category-tag {
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.875rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            border: 2px solid transparent;
        }

        .category-tag:hover {
            transform: translateY(-2px);
        }

        .category-tag.active {
            border-color: #FF9800;
            background: white;
            color: #FF9800;
        }

        .category-math { background: #FF5722; color: white; }
        .category-science { background: #4CAF50; color: white; }
        .category-english { background: #2196F3; color: white; }
        .category-history { background: #9C27B0; color: white; }
        .category-art { background: #FF9800; color: white; }
        .category-all { background: #607D8B; color: white; }

        /* Progress Bar for Scores */
        .score-progress {
            height: 8px;
            background-color: #e9ecef;
            border-radius: 4px;
            overflow: hidden;
            margin: 0.5rem 0;
        }

        .score-progress-bar {
            height: 100%;
            background: linear-gradient(135deg, #FF9800 0%, #F57C00 100%);
            border-radius: 4px;
            transition: width 0.3s ease;
        }

        /* Color-coded subject backgrounds */
        .subject-row-math { background-color: #ffebee; }
        .subject-row-science { background-color: #e8f5e9; }
        .subject-row-english { background-color: #e3f2fd; }
        .subject-row-history { background-color: #f3e5f5; }
        .subject-row-art { background-color: #fff3e0; }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <h1>📚 Manage Subjects</h1>
            <div class="header-info">
                <div class="nav-links">
                    <a href="dashboard.php">Dashboard</a>
                    <a href="students.php">Students</a>
                    <a href="classes.php">Classes</a>
                    <a href="scores.php">Scores</a>
                    <?php if ($_SESSION['role'] === 'admin'): ?>
                        <a href="users.php">Users</a>
                        <a href="teachers.php">Teachers</a>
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
                <h3>Total Subjects</h3>
                <div class="value"><?php echo $stats['total_subjects']; ?></div>
                <div class="subtext">Registered subjects</div>
            </div>
            <div class="stat-card">
                <h3>Classes with Subjects</h3>
                <div class="value"><?php echo $stats['classes_with_subjects']; ?></div>
                <div class="subtext">Active assignments</div>
            </div>
            <div class="stat-card">
                <h3>Total Scores</h3>
                <div class="value"><?php echo $stats['total_scores'] ?? 0; ?></div>
                <div class="subtext">Recorded scores</div>
            </div>
            <div class="stat-card">
                <h3>Overall Average</h3>
                <div class="value"><?php echo number_format($stats['overall_average'] ?? 0, 1); ?></div>
                <div class="subtext">Subject average</div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="quick-actions">
            <div class="action-card">
                <div>➕</div>
                <h3>Add New Subject</h3>
                <p>Create a new subject</p>
                <a href="#add-form" class="btn btn-primary btn-small">Add Now</a>
            </div>
            <div class="action-card">
                <div>📋</div>
                <h3>Export List</h3>
                <p>Download subject data</p>
                <button onclick="exportSubjects()" class="btn btn-info btn-small">Export</button>
            </div>
            <div class="action-card">
                <div>📊</div>
                <h3>View Reports</h3>
                <p>Subject performance</p>
                <a href="reports.php?type=subjects" class="btn btn-warning btn-small">View</a>
            </div>
            <div class="action-card">
                <div>🎯</div>
                <h3>Assign to Classes</h3>
                <p>Manage class assignments</p>
                <a href="#assign-form" class="btn btn-success btn-small">Manage</a>
            </div>
        </div>

        <!-- Subject Categories Filter -->
        <div class="form-section">
            <h2>🎯 Subject Categories</h2>
            <div class="subject-categories">
                <span class="category-tag category-all active" onclick="filterCategory('all')">All Subjects</span>
                <span class="category-tag category-math" onclick="filterCategory('math')">Mathematics</span>
                <span class="category-tag category-science" onclick="filterCategory('science')">Science</span>
                <span class="category-tag category-english" onclick="filterCategory('english')">Languages</span>
                <span class="category-tag category-history" onclick="filterCategory('history')">Humanities</span>
                <span class="category-tag category-art" onclick="filterCategory('art')">Arts & Sports</span>
            </div>
        </div>

        <div class="main-content">
            <!-- Filter Section -->
            <div class="filter-section">
                <h2>🔍 Filter Subjects</h2>
                <form method="GET" action="">
                    <div class="form-group">
                        <div class="search-box">
                            <span class="search-icon">🔍</span>
                            <input type="text" 
                                   name="search" 
                                   class="form-control" 
                                   placeholder="Search by subject name..."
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
                    
                    <div class="btn-group">
                        <button type="submit" class="btn btn-primary">Apply Filters</button>
                        <a href="subjects.php" class="btn btn-secondary">Clear</a>
                    </div>
                    
                    <?php if (isset($_GET['search']) || isset($_GET['class_id'])): ?>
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
                        </div>
                    <?php endif; ?>
                </form>
            </div>

            <!-- Main Content Area -->
            <div>
                <!-- Add/Edit Subject Form -->
                <div class="form-section" id="add-form">
                    <h2><?php echo $edit_subject ? '✏️ Edit Subject' : '➕ Add New Subject'; ?></h2>
                    <form method="POST" action="">
                        <input type="hidden" name="action" value="<?php echo $edit_subject ? 'edit' : 'add'; ?>">
                        <?php if ($edit_subject): ?>
                            <input type="hidden" name="subject_id" value="<?php echo $edit_subject['id']; ?>">
                        <?php endif; ?>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label class="required">Subject Name</label>
                                <input type="text" 
                                       name="subject_name" 
                                       class="form-control" 
                                       required 
                                       placeholder="Enter subject name (e.g., Mathematics, Science)"
                                       value="<?php echo $edit_subject ? htmlspecialchars($edit_subject['subject_name']) : ''; ?>">
                            </div>
                            
                            <div class="form-group">
                                <label>Assign to Class (Optional)</label>
                                <select name="class_id" class="form-control">
                                    <option value="">-- No Class (General Subject) --</option>
                                    <?php while ($class = $classes_result->fetch_assoc()): ?>
                                        <option value="<?php echo $class['id']; ?>"
                                            <?php if ($edit_subject && $edit_subject['class_id'] == $class['id']) echo 'selected'; ?>>
                                            <?php echo htmlspecialchars($class['class_name']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                                <?php $classes_result->data_seek(0); // Reset pointer ?>
                            </div>
                            
                            <div class="form-group">
                                <label>Subject Code (Auto-generated)</label>
                                <input type="text" 
                                       class="form-control" 
                                       readonly 
                                       placeholder="Will be generated automatically"
                                       value="<?php echo $edit_subject ? 'SUB' . str_pad($edit_subject['id'], 3, '0', STR_PAD_LEFT) : ''; ?>">
                                <small class="text-muted">Subject code is generated automatically based on ID</small>
                            </div>
                            
                            <div class="form-group">
                                <label>Subject Category</label>
                                <select class="form-control" id="subject_category">
                                    <option value="default">Select Category</option>
                                    <option value="math">Mathematics</option>
                                    <option value="science">Science</option>
                                    <option value="english">Languages</option>
                                    <option value="history">Humanities</option>
                                    <option value="art">Arts & Sports</option>
                                </select>
                                <small class="text-muted">For visual organization only</small>
                            </div>
                        </div>
                        
                        <div class="btn-group">
                            <button type="submit" class="btn btn-primary">
                                <?php echo $edit_subject ? 'Update Subject' : 'Add Subject'; ?>
                            </button>
                            <?php if ($edit_subject): ?>
                                <a href="subjects.php" class="btn btn-secondary">Cancel</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>

                <!-- Action Buttons for Subjects List -->
                <div class="action-buttons">
                    <h2 style="margin: 0;">📚 Subjects List</h2>
                    <div class="btn-group">
                        <button onclick="printSubjects()" class="btn btn-small btn-secondary">Print</button>
                        <button onclick="exportSubjects()" class="btn btn-small btn-success">Export CSV</button>
                        <button onclick="viewStatistics()" class="btn btn-small btn-info">View Stats</button>
                    </div>
                </div>

                <!-- Subjects List -->
                <div class="form-section">
                    <div class="table-responsive">
                        <?php if ($subjects_result->num_rows > 0): ?>
                            <!-- Desktop Table -->
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Subject</th>
                                        <th>Class</th>
                                        <th>Performance</th>
                                        <th>Scores</th>
                                        <th>Students</th>
                                        <th>Created</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($subject = $subjects_result->fetch_assoc()): 
                                        // Determine subject category for styling
                                        $subject_lower = strtolower($subject['subject_name']);
                                        $subject_class = 'subject-default';
                                        if (strpos($subject_lower, 'math') !== false || 
                                            strpos($subject_lower, 'algebra') !== false || 
                                            strpos($subject_lower, 'calculus') !== false) {
                                            $subject_class = 'subject-math';
                                            $row_class = 'subject-row-math';
                                        } elseif (strpos($subject_lower, 'science') !== false || 
                                                 strpos($subject_lower, 'physics') !== false || 
                                                 strpos($subject_lower, 'chemistry') !== false || 
                                                 strpos($subject_lower, 'biology') !== false) {
                                            $subject_class = 'subject-science';
                                            $row_class = 'subject-row-science';
                                        } elseif (strpos($subject_lower, 'english') !== false || 
                                                 strpos($subject_lower, 'language') !== false || 
                                                 strpos($subject_lower, 'literature') !== false) {
                                            $subject_class = 'subject-english';
                                            $row_class = 'subject-row-english';
                                        } elseif (strpos($subject_lower, 'history') !== false || 
                                                 strpos($subject_lower, 'geography') !== false || 
                                                 strpos($subject_lower, 'social') !== false) {
                                            $subject_class = 'subject-history';
                                            $row_class = 'subject-row-history';
                                        } elseif (strpos($subject_lower, 'art') !== false || 
                                                 strpos($subject_lower, 'music') !== false || 
                                                 strpos($subject_lower, 'physical') !== false || 
                                                 strpos($subject_lower, 'sport') !== false) {
                                            $subject_class = 'subject-art';
                                            $row_class = 'subject-row-art';
                                        } else {
                                            $row_class = '';
                                        }
                                    ?>
                                        <tr class="<?php echo $row_class; ?>">
                                            <td><?php echo $subject['id']; ?></td>
                                            <td>
                                                <div style="display: flex; align-items: center; gap: 10px;">
                                                    <div class="subject-icon">
                                                        <?php echo strtoupper(substr($subject['subject_name'], 0, 1)); ?>
                                                    </div>
                                                    <div>
                                                        <strong><?php echo htmlspecialchars($subject['subject_name']); ?></strong>
                                                        <div style="font-size: 0.875rem; color: #666;">
                                                            Code: SUB<?php echo str_pad($subject['id'], 3, '0', STR_PAD_LEFT); ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <?php if ($subject['class_name']): ?>
                                                    <span class="badge badge-primary"><?php echo htmlspecialchars($subject['class_name']); ?></span>
                                                <?php else: ?>
                                                    <span class="badge badge-warning">General Subject</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($subject['average_score']): ?>
                                                    <div>
                                                        <div style="font-weight: bold; color: #4a5568;">
                                                            <?php echo number_format($subject['average_score'], 1); ?>%
                                                        </div>
                                                        <div class="score-progress">
                                                            <div class="score-progress-bar" style="width: <?php echo min(100, $subject['average_score']); ?>%"></div>
                                                        </div>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="badge badge-inactive">No scores yet</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($subject['score_count'] > 0): ?>
                                                    <span class="badge badge-success"><?php echo $subject['score_count']; ?> scores</span>
                                                <?php else: ?>
                                                    <span class="badge badge-inactive">No scores</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($subject['student_count'] > 0): ?>
                                                    <span class="badge badge-info"><?php echo $subject['student_count']; ?> students</span>
                                                <?php else: ?>
                                                    <span class="badge badge-inactive">No students</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo date('M d, Y', strtotime($subject['created_at'])); ?></td>
                                            <td>
                                                <div class="btn-group">
                                                    <a href="subjects.php?edit=<?php echo $subject['id']; ?>" 
                                                       class="btn btn-small btn-primary">Edit</a>
                                                    <a href="subject_scores.php?id=<?php echo $subject['id']; ?>" 
                                                       class="btn btn-small btn-info">View Scores</a>
                                                    <form method="POST" action="" style="display: inline;">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="subject_id" value="<?php echo $subject['id']; ?>">
                                                        <button type="submit" 
                                                                class="btn btn-small btn-danger"
                                                                onclick="return confirm('Are you sure? This will delete the subject and all associated data.');">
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
                            <div class="subject-cards">
                                <?php $subjects_result->data_seek(0); // Reset pointer for cards ?>
                                <?php while ($subject = $subjects_result->fetch_assoc()): 
                                    $subject_lower = strtolower($subject['subject_name']);
                                    $subject_class = 'subject-default';
                                    if (strpos($subject_lower, 'math') !== false) $subject_class = 'subject-math';
                                    elseif (strpos($subject_lower, 'science') !== false) $subject_class = 'subject-science';
                                    elseif (strpos($subject_lower, 'english') !== false) $subject_class = 'subject-english';
                                    elseif (strpos($subject_lower, 'history') !== false) $subject_class = 'subject-history';
                                    elseif (strpos($subject_lower, 'art') !== false) $subject_class = 'subject-art';
                                ?>
                                    <div class="subject-card <?php echo $subject_class; ?>">
                                        <div class="subject-card-header">
                                            <div class="subject-icon">
                                                <?php echo strtoupper(substr($subject['subject_name'], 0, 1)); ?>
                                            </div>
                                            <div class="subject-card-info">
                                                <h3><?php echo htmlspecialchars($subject['subject_name']); ?></h3>
                                                <p>Code: SUB<?php echo str_pad($subject['id'], 3, '0', STR_PAD_LEFT); ?></p>
                                            </div>
                                        </div>
                                        
                                        <div class="subject-card-details">
                                            <div class="detail-item">
                                                <label>Class</label>
                                                <span>
                                                    <?php if ($subject['class_name']): ?>
                                                        <?php echo htmlspecialchars($subject['class_name']); ?>
                                                    <?php else: ?>
                                                        General Subject
                                                    <?php endif; ?>
                                                </span>
                                            </div>
                                            <div class="detail-item">
                                                <label>Average Score</label>
                                                <span>
                                                    <?php if ($subject['average_score']): ?>
                                                        <?php echo number_format($subject['average_score'], 1); ?>%
                                                    <?php else: ?>
                                                        N/A
                                                    <?php endif; ?>
                                                </span>
                                            </div>
                                            <div class="detail-item">
                                                <label>Total Scores</label>
                                                <span>
                                                    <?php if ($subject['score_count'] > 0): ?>
                                                        <?php echo $subject['score_count']; ?>
                                                    <?php else: ?>
                                                        None
                                                    <?php endif; ?>
                                                </span>
                                            </div>
                                            <div class="detail-item">
                                                <label>Students</label>
                                                <span>
                                                    <?php if ($subject['student_count'] > 0): ?>
                                                        <?php echo $subject['student_count']; ?>
                                                    <?php else: ?>
                                                        None
                                                    <?php endif; ?>
                                                </span>
                                            </div>
                                            <div class="detail-item">
                                                <label>Created</label>
                                                <span><?php echo date('M d, Y', strtotime($subject['created_at'])); ?></span>
                                            </div>
                                        </div>
                                        
                                        <div class="btn-group">
                                            <a href="subjects.php?edit=<?php echo $subject['id']; ?>" 
                                               class="btn btn-small btn-primary">Edit</a>
                                            <a href="subject_scores.php?id=<?php echo $subject['id']; ?>" 
                                               class="btn btn-small btn-info">Scores</a>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            </div>
                        <?php else: ?>
                            <div class="empty-state">
                                <div>📚</div>
                                <h3>No Subjects Found</h3>
                                <p><?php echo isset($_GET['search']) ? 'Try a different search term' : 'Add your first subject using the form above'; ?></p>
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

        // Export subjects function
        function exportSubjects() {
            // Get current filters
            const search = "<?php echo $_GET['search'] ?? ''; ?>";
            const classId = "<?php echo $_GET['class_id'] ?? ''; ?>";
            
            // Build export URL
            let exportUrl = 'export_subjects.php?';
            if (search) exportUrl += 'search=' + encodeURIComponent(search) + '&';
            if (classId) exportUrl += 'class_id=' + classId;
            
            // Open in new tab
            window.open(exportUrl, '_blank');
        }

        // Print subjects
        function printSubjects() {
            window.print();
        }

        // View statistics
        function viewStatistics() {
            const totalSubjects = <?php echo $stats['total_subjects']; ?>;
            const totalScores = <?php echo $stats['total_scores'] ?? 0; ?>;
            const averageScore = <?php echo number_format($stats['overall_average'] ?? 0, 1); ?>;
            const classesWithSubjects = <?php echo $stats['classes_with_subjects']; ?>;
            
            alert(`📊 Subject Statistics:\n\n` +
                  `Total Subjects: ${totalSubjects}\n` +
                  `Classes with Subjects: ${classesWithSubjects}\n` +
                  `Total Scores Recorded: ${totalScores}\n` +
                  `Overall Average Score: ${averageScore}%`);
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

            // Auto-generate subject code
            const subjectNameInput = document.querySelector('input[name="subject_name"]');
            const subjectCodeInput = document.querySelector('input[placeholder*="generated automatically"]');
            
            if (subjectNameInput && subjectCodeInput) {
                subjectNameInput.addEventListener('blur', function() {
                    if (this.value && !subjectCodeInput.value) {
                        // Extract first 3 letters of subject name
                        const code = this.value.substring(0, 3).toUpperCase();
                        subjectCodeInput.value = code;
                    }
                });
            }

            // Subject category selection
            const categorySelect = document.getElementById('subject_category');
            if (categorySelect) {
                categorySelect.addEventListener('change', function() {
                    const categories = document.querySelectorAll('.category-tag');
                    categories.forEach(cat => cat.classList.remove('active'));
                    
                    if (this.value !== 'default') {
                        const activeCat = document.querySelector(`.category-${this.value}`);
                        if (activeCat) {
                            activeCat.classList.add('active');
                        }
                    } else {
                        document.querySelector('.category-all').classList.add('active');
                    }
                });
            }
        });

        // Filter by category
        function filterCategory(category) {
            const categories = document.querySelectorAll('.category-tag');
            categories.forEach(cat => cat.classList.remove('active'));
            
            const activeCat = document.querySelector(`.category-${category}`);
            if (activeCat) {
                activeCat.classList.add('active');
            }
            
            // This would filter the table in a real implementation
            // For now, just show a message
            if (category === 'all') {
                showAllSubjects();
            } else {
                filterSubjectsByCategory(category);
            }
        }

        function showAllSubjects() {
            const rows = document.querySelectorAll('.data-table tbody tr, .subject-card');
            rows.forEach(row => row.style.display = '');
        }

        function filterSubjectsByCategory(category) {
            const rows = document.querySelectorAll('.data-table tbody tr, .subject-card');
            
            rows.forEach(row => {
                const subjectName = row.querySelector('strong') ? 
                    row.querySelector('strong').textContent.toLowerCase() : 
                    row.querySelector('h3').textContent.toLowerCase();
                
                let matches = false;
                
                switch(category) {
                    case 'math':
                        matches = subjectName.includes('math') || 
                                 subjectName.includes('algebra') || 
                                 subjectName.includes('calculus');
                        break;
                    case 'science':
                        matches = subjectName.includes('science') || 
                                 subjectName.includes('physics') || 
                                 subjectName.includes('chemistry') || 
                                 subjectName.includes('biology');
                        break;
                    case 'english':
                        matches = subjectName.includes('english') || 
                                 subjectName.includes('language') || 
                                 subjectName.includes('literature');
                        break;
                    case 'history':
                        matches = subjectName.includes('history') || 
                                 subjectName.includes('geography') || 
                                 subjectName.includes('social');
                        break;
                    case 'art':
                        matches = subjectName.includes('art') || 
                                 subjectName.includes('music') || 
                                 subjectName.includes('physical') || 
                                 subjectName.includes('sport');
                        break;
                }
                
                row.style.display = matches ? '' : 'none';
            });
        }

        // Quick subject search
        function quickSearch() {
            const searchInput = document.querySelector('input[name="search"]');
            if (searchInput) {
                searchInput.focus();
            }
        }

        // Copy subject code
        function copySubjectCode(subjectId) {
            const code = `SUB${subjectId.toString().padStart(3, '0')}`;
            navigator.clipboard.writeText(code).then(function() {
                alert(`Subject code "${code}" copied to clipboard!`);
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