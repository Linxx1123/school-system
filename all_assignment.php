
<?php
// all_assignments.php - View all assignments
require_once 'db.php';

// Check if user is logged in
require_login();

// Get user info from session
$user_id = get_user_id();
$username = get_username();
$full_name = get_full_name();
$role = get_user_role();

// Check if user has permission to view assignments
if (!in_array($role, ['admin', 'teacher', 'student'])) {
    header("Location: dashboard.php");
    exit();
}

// Initialize variables
$assignments = [];
$filters = [];
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

// Build WHERE clause based on role and filters
$where_clause = "WHERE 1=1";
$params = [];
$param_types = "";

// Filter by status
if (isset($_GET['status']) && in_array($_GET['status'], ['active', 'upcoming', 'past', 'graded', 'submitted', 'not_submitted'])) {
    $status = $_GET['status'];
    $filters['status'] = $status;
    
    $now = date('Y-m-d');
    switch ($status) {
        case 'active':
            $where_clause .= " AND a.due_date >= ?";
            $params[] = $now;
            $param_types .= "s";
            break;
        case 'upcoming':
            $where_clause .= " AND a.due_date >= ? AND a.due_date <= DATE_ADD(?, INTERVAL 7 DAY)";
            $params[] = $now;
            $params[] = $now;
            $param_types .= "ss";
            break;
        case 'past':
            $where_clause .= " AND a.due_date < ?";
            $params[] = $now;
            $param_types .= "s";
            break;
        case 'graded':
            // For students only - assignments they've submitted and been graded
            if ($role == 'student') {
                $where_clause .= " AND EXISTS (
                    SELECT 1 FROM assignment_submissions s 
                    WHERE s.assignment_id = a.id 
                    AND s.student_id = ? 
                    AND s.score IS NOT NULL
                )";
                $params[] = $user_id;
                $param_types .= "i";
            }
            break;
        case 'submitted':
            // For students only - assignments they've submitted
            if ($role == 'student') {
                $where_clause .= " AND EXISTS (
                    SELECT 1 FROM assignment_submissions s 
                    WHERE s.assignment_id = a.id 
                    AND s.student_id = ?
                )";
                $params[] = $user_id;
                $param_types .= "i";
            }
            break;
        case 'not_submitted':
            // For students only - assignments they haven't submitted
            if ($role == 'student') {
                $where_clause .= " AND NOT EXISTS (
                    SELECT 1 FROM assignment_submissions s 
                    WHERE s.assignment_id = a.id 
                    AND s.student_id = ?
                )";
                $params[] = $user_id;
                $param_types .= "i";
            }
            break;
    }
}

// Filter by class
if (isset($_GET['class_id']) && is_numeric($_GET['class_id'])) {
    $class_id = intval($_GET['class_id']);
    $filters['class_id'] = $class_id;
    $where_clause .= " AND a.class_id = ?";
    $params[] = $class_id;
    $param_types .= "i";
}

// Filter by teacher
if (isset($_GET['teacher_id']) && is_numeric($_GET['teacher_id'])) {
    $teacher_id = intval($_GET['teacher_id']);
    $filters['teacher_id'] = $teacher_id;
    $where_clause .= " AND a.teacher_id = ?";
    $params[] = $teacher_id;
    $param_types .= "i";
}

// Search by title
if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search = "%" . sanitize_input($_GET['search']) . "%";
    $filters['search'] = $_GET['search'];
    $where_clause .= " AND (a.title LIKE ? OR a.description LIKE ?)";
    $params[] = $search;
    $params[] = $search;
    $param_types .= "ss";
}

// Build query based on user role
if ($role == 'student') {
    // Students see all assignments, plus their submission status
    $query = "
        SELECT a.*, 
               u.full_name as teacher_name,
               c.class_name,
               s.id as submission_id,
               s.score,
               s.submitted_at,
               s.graded_at
        FROM assignments a 
        JOIN users u ON a.teacher_id = u.id 
        LEFT JOIN classes c ON a.class_id = c.id 
        LEFT JOIN assignment_submissions s ON a.id = s.assignment_id AND s.student_id = ?
        $where_clause
        ORDER BY a.due_date ASC, a.created_at DESC
        LIMIT ? OFFSET ?
    ";
    
    $params = array_merge([$user_id], $params, [$limit, $offset]);
    $param_types = "i" . $param_types . "ii";
} else {
    // Teachers and admins see all assignments
    $query = "
        SELECT a.*, 
               u.full_name as teacher_name,
               c.class_name,
               (SELECT COUNT(*) FROM assignment_submissions WHERE assignment_id = a.id) as submission_count,
               (SELECT COUNT(*) FROM assignment_submissions WHERE assignment_id = a.id AND score IS NOT NULL) as graded_count
        FROM assignments a 
        JOIN users u ON a.teacher_id = u.id 
        LEFT JOIN classes c ON a.class_id = c.id 
        $where_clause
        ORDER BY a.due_date ASC, a.created_at DESC
        LIMIT ? OFFSET ?
    ";
    
    $params = array_merge($params, [$limit, $offset]);
    $param_types .= "ii";
}

// Prepare and execute query
$stmt = $conn->prepare($query);

if ($stmt) {
    if (!empty($params)) {
        $stmt->bind_param($param_types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $assignments = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

// Get total count for pagination
$count_query = "SELECT COUNT(*) as total FROM assignments a $where_clause";
$count_stmt = $conn->prepare($count_query);

if ($count_stmt) {
    if (!empty($params)) {
        // Remove limit and offset params for count query
        $count_params = array_slice($params, 0, count($params) - ($role == 'student' ? 3 : 2));
        $count_param_types = substr($param_types, 0, -($role == 'student' ? 3 : 2));
        if (!empty($count_params)) {
            $count_stmt->bind_param($count_param_types, ...$count_params);
        }
    }
    $count_stmt->execute();
    $count_result = $count_stmt->get_result();
    $total_rows = $count_result->fetch_assoc()['total'];
    $total_pages = ceil($total_rows / $limit);
    $count_stmt->close();
} else {
    $total_rows = 0;
    $total_pages = 1;
}

// Get filters data
$classes = $conn->query("SELECT id, class_name FROM classes ORDER BY class_name")->fetch_all(MYSQLI_ASSOC);
$teachers = $conn->query("SELECT DISTINCT u.id, u.full_name FROM assignments a JOIN users u ON a.teacher_id = u.id ORDER BY u.full_name")->fetch_all(MYSQLI_ASSOC);

// Get student statistics
if ($role == 'student') {
    $total_assignments = $conn->query("SELECT COUNT(*) as total FROM assignments")->fetch_assoc()['total'];
    $submitted_assignments = $conn->query("SELECT COUNT(DISTINCT assignment_id) as total FROM assignment_submissions WHERE student_id = $user_id")->fetch_assoc()['total'];
    $graded_assignments = $conn->query("SELECT COUNT(DISTINCT assignment_id) as total FROM assignment_submissions WHERE student_id = $user_id AND score IS NOT NULL")->fetch_assoc()['total'];
    $upcoming_assignments = $conn->query("SELECT COUNT(*) as total FROM assignments WHERE due_date >= CURDATE()")->fetch_assoc()['total'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>All Assignments - School Management System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Reset and Base Styles */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            line-height: 1.6;
            color: #333;
            background-color: #f5f7fa;
            min-height: 100vh;
        }
        
        .container {
            width: 100%;
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 20px;
        }
        
        /* Header Styles */
        header {
            background: linear-gradient(135deg, #2c3e50, #3498db);
            color: white;
            padding: 1rem 0;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            position: sticky;
            top: 0;
            z-index: 1000;
        }
        
        .header-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }
        
        .logo {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 1.5rem;
            font-weight: bold;
        }
        
        .logo i {
            font-size: 2rem;
        }
        
        .nav-links {
            display: flex;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }
        
        .nav-links a {
            color: white;
            text-decoration: none;
            padding: 8px 15px;
            border-radius: 5px;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: 500;
        }
        
        .nav-links a:hover {
            background-color: rgba(255, 255, 255, 0.1);
            transform: translateY(-2px);
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px 15px;
            background-color: rgba(255, 255, 255, 0.1);
            border-radius: 20px;
            margin-right: 10px;
        }
        
        /* Main Content */
        main {
            padding: 2rem 0;
            min-height: calc(100vh - 200px);
        }
        
        /* Page Header */
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            flex-wrap: wrap;
            gap: 1rem;
        }
        
        .page-header h1 {
            margin: 0;
            color: #2c3e50;
        }
        
        /* Cards */
        .stats-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 1.5rem;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            text-align: center;
            transition: all 0.3s ease;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.15);
        }
        
        .stat-icon {
            font-size: 2.5rem;
            color: #3498db;
            margin-bottom: 1rem;
        }
        
        .stat-title {
            font-size: 0.9rem;
            color: #666;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 0.5rem;
        }
        
        .stat-value {
            font-size: 2rem;
            font-weight: bold;
            color: #2c3e50;
        }
        
        /* Filter Section */
        .filter-section {
            background: white;
            border-radius: 10px;
            padding: 1.5rem;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
        }
        
        .filter-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
        }
        
        .filter-group {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }
        
        .filter-label {
            font-weight: 500;
            color: #2c3e50;
            font-size: 0.9rem;
        }
        
        /* Form Elements */
        .form-control {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #dee2e6;
            border-radius: 5px;
            font-size: 1rem;
            transition: all 0.3s ease;
        }
        
        .form-control:focus {
            outline: none;
            border-color: #3498db;
            box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.1);
        }
        
        select.form-control {
            cursor: pointer;
        }
        
        /* Buttons */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 5px;
            font-size: 1rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            white-space: nowrap;
        }
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }
        
        .btn-primary {
            background-color: #3498db;
            color: white;
        }
        
        .btn-primary:hover {
            background-color: #2980b9;
        }
        
        .btn-success {
            background-color: #27ae60;
            color: white;
        }
        
        .btn-success:hover {
            background-color: #219653;
        }
        
        .btn-warning {
            background-color: #f39c12;
            color: white;
        }
        
        .btn-warning:hover {
            background-color: #e67e22;
        }
        
        .btn-danger {
            background-color: #e74c3c;
            color: white;
        }
        
        .btn-danger:hover {
            background-color: #c0392b;
        }
        
        .btn-secondary {
            background-color: #95a5a6;
            color: white;
        }
        
        .btn-info {
            background-color: #17a2b8;
            color: white;
        }
        
        .btn-sm {
            padding: 0.5rem 1rem;
            font-size: 0.875rem;
        }
        
        .btn-lg {
            padding: 1rem 2rem;
            font-size: 1.125rem;
        }
        
        .btn-block {
            width: 100%;
            display: flex;
        }
        
        /* Assignment Cards */
        .assignments-grid {
            display: grid;
            gap: 1.5rem;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
        }
        
        .assignment-card {
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
            border: 1px solid #e9ecef;
        }
        
        .assignment-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.15);
        }
        
        .assignment-header {
            background: linear-gradient(135deg, #4361ee, #3a0ca3);
            color: white;
            padding: 1.5rem;
        }
        
        .assignment-title {
            font-size: 1.25rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
            line-height: 1.3;
        }
        
        .assignment-teacher {
            font-size: 0.9rem;
            opacity: 0.9;
        }
        
        .assignment-body {
            padding: 1.5rem;
        }
        
        .assignment-meta {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1rem;
            margin-bottom: 1rem;
        }
        
        .meta-item {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.9rem;
        }
        
        .meta-item i {
            color: #3498db;
            width: 20px;
        }
        
        .assignment-description {
            color: #666;
            font-size: 0.95rem;
            line-height: 1.5;
            margin-bottom: 1rem;
            display: -webkit-box;
            /* -webkit-line-clamp: 3; */
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        
        .assignment-footer {
            padding: 1rem 1.5rem;
            background: #f8f9fa;
            border-top: 1px solid #e9ecef;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.5rem;
        }
        
        /* Badges */
        .badge {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.875rem;
            font-weight: 500;
            text-align: center;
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
        
        .badge-secondary {
            background-color: #e2e3e5;
            color: #383d41;
        }
        
        .badge-primary {
            background-color: #d1ecf1;
            color: #0c5460;
        }
        
        /* Status Indicators */
        .status-indicator {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 5px 10px;
            border-radius: 15px;
            font-size: 0.85rem;
            font-weight: 600;
        }
        
        .status-due-soon {
            background: #fff3cd;
            color: #856404;
        }
        
        .status-overdue {
            background: #f8d7da;
            color: #721c24;
        }
        
        .status-upcoming {
            background: #cce5ff;
            color: #004085;
        }
        
        .status-completed {
            background: #d4edda;
            color: #155724;
        }
        
        .status-graded {
            background: #d1ecf1;
            color: #0c5460;
        }
        
        .status-not-submitted {
            background: #f8d7da;
            color: #721c24;
        }
        
        /* Alerts */
        .alert {
            padding: 1rem;
            border-radius: 5px;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 10px;
            border: 1px solid transparent;
        }
        
        .alert-success {
            background-color: #d4edda;
            color: #155724;
            border-color: #c3e6cb;
        }
        
        .alert-info {
            background-color: #d1ecf1;
            color: #0c5460;
            border-color: #bee5eb;
        }
        
        .alert-warning {
            background-color: #fff3cd;
            color: #856404;
            border-color: #ffeaa7;
        }
        
        /* Pagination */
        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 0.5rem;
            margin-top: 2rem;
            flex-wrap: wrap;
        }
        
        .page-link {
            padding: 0.5rem 1rem;
            border: 1px solid #dee2e6;
            border-radius: 5px;
            color: #3498db;
            text-decoration: none;
            transition: all 0.3s ease;
        }
        
        .page-link:hover {
            background-color: #f8f9fa;
            border-color: #3498db;
        }
        
        .page-link.active {
            background-color: #3498db;
            color: white;
            border-color: #3498db;
        }
        
        .page-link.disabled {
            color: #6c757d;
            pointer-events: none;
            background-color: #e9ecef;
            border-color: #dee2e6;
        }
        
        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: #6c757d;
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }
        
        .empty-state i {
            font-size: 4rem;
            margin-bottom: 1rem;
            color: #dee2e6;
            opacity: 0.7;
        }
        
        /* Utility Classes */
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .text-left { text-align: left; }
        .mt-1 { margin-top: 0.5rem; }
        .mt-2 { margin-top: 1rem; }
        .mt-3 { margin-top: 1.5rem; }
        .mt-4 { margin-top: 2rem; }
        .mb-1 { margin-bottom: 0.5rem; }
        .mb-2 { margin-bottom: 1rem; }
        .mb-3 { margin-bottom: 1.5rem; }
        .mb-4 { margin-bottom: 2rem; }
        .ml-1 { margin-left: 0.5rem; }
        .ml-2 { margin-left: 1rem; }
        .mr-1 { margin-right: 0.5rem; }
        .mr-2 { margin-right: 1rem; }
        .d-none { display: none; }
        .d-block { display: block; }
        .d-flex { display: flex; }
        .d-inline { display: inline; }
        .d-inline-block { display: inline-block; }
        .d-grid { display: grid; }
        .align-items-center { align-items: center; }
        .justify-content-between { justify-content: space-between; }
        .justify-content-center { justify-content: center; }
        .justify-content-end { justify-content: flex-end; }
        .flex-wrap { flex-wrap: wrap; }
        .gap-1 { gap: 0.5rem; }
        .gap-2 { gap: 1rem; }
        .gap-3 { gap: 1.5rem; }
        .w-100 { width: 100%; }
        
        /* Search Box */
        .search-box {
            position: relative;
            max-width: 400px;
        }
        
        .search-box .form-control {
            padding-left: 3rem;
        }
        
        .search-icon {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: #6c757d;
        }
        
        /* Filter Tags */
        .filter-tags {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin-top: 1rem;
        }
        
        .filter-tag {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 0.25rem 0.75rem;
            background: #e9ecef;
            border-radius: 20px;
            font-size: 0.85rem;
        }
        
        .filter-tag-remove {
            background: none;
            border: none;
            color: #6c757d;
            cursor: pointer;
            padding: 0;
            font-size: 1rem;
        }
        
        /* Teacher/Admin Stats */
        .teacher-stats {
            display: flex;
            gap: 1rem;
            margin-bottom: 1rem;
            flex-wrap: wrap;
        }
        
        .stat-item-small {
            display: flex;
            align-items: center;
            gap: 5px;
            font-size: 0.9rem;
            color: #666;
        }
        
        /* Footer */
        footer {
            background-color: #2c3e50;
            color: white;
            padding: 1.5rem 0;
            text-align: center;
        }
        
        footer p {
            margin: 0.5rem 0;
            opacity: 0.9;
        }
        
        /* Responsive Design */
        @media (max-width: 1200px) {
            .container {
                max-width: 1140px;
            }
            
            .assignments-grid {
                grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            }
        }
        
        @media (max-width: 992px) {
            .container {
                max-width: 960px;
            }
            
            .assignments-grid {
                grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            }
            
            .stats-cards {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .filter-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        
        @media (max-width: 768px) {
            .container {
                max-width: 720px;
            }
            
            h1 {
                font-size: 2rem;
            }
            
            h2 {
                font-size: 1.75rem;
            }
            
            h3 {
                font-size: 1.5rem;
            }
            
            .header-container {
                flex-direction: column;
                text-align: center;
            }
            
            .nav-links {
                justify-content: center;
            }
            
            .user-info {
                width: 100%;
                justify-content: center;
                margin-right: 0;
            }
            
            .assignments-grid {
                grid-template-columns: 1fr;
            }
            
            .stats-cards {
                grid-template-columns: 1fr;
            }
            
            .filter-grid {
                grid-template-columns: 1fr;
            }
            
            .assignment-meta {
                grid-template-columns: 1fr;
            }
            
            .assignment-footer {
                flex-direction: column;
                align-items: stretch;
            }
            
            .search-box {
                max-width: 100%;
            }
        }
        
        @media (max-width: 576px) {
            .container {
                padding: 0 15px;
            }
            
            .nav-links {
                flex-direction: column;
                width: 100%;
            }
            
            .nav-links a {
                width: 100%;
                justify-content: center;
            }
            
            .page-header {
                flex-direction: column;
                align-items: stretch;
            }
            
            .assignment-card {
                margin: 0 -15px;
                border-radius: 0;
                border-left: none;
                border-right: none;
            }
            
            .empty-state {
                padding: 2rem 1rem;
            }
            
            .empty-state i {
                font-size: 3rem;
            }
        }
        
        @media (max-width: 480px) {
            .container {
                padding: 0 10px;
            }
            
            h1 {
                font-size: 1.75rem;
            }
            
            h2 {
                font-size: 1.5rem;
            }
            
            h3 {
                font-size: 1.25rem;
            }
            
            .logo {
                font-size: 1.25rem;
            }
            
            .logo i {
                font-size: 1.5rem;
            }
            
            .stat-value {
                font-size: 1.75rem;
            }
        }
        
        /* Animation */
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .fade-in {
            animation: fadeIn 0.5s ease;
        }
        
        /* Custom Scrollbar */
        ::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }
        
        ::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 4px;
        }
        
        ::-webkit-scrollbar-thumb {
            background: #3498db;
            border-radius: 4px;
        }
        
        ::-webkit-scrollbar-thumb:hover {
            background: #2980b9;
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
                    <i class="fas fa-user"></i>
                    <span><?php echo htmlspecialchars($full_name); ?> (<?php echo ucfirst($role); ?>)</span>
                </div>
                <a href="dashboard.php">
                    <i class="fas fa-home"></i> Dashboard
                </a>
                <a href="all_assignment.php" class="active">
                    <i class="fas fa-tasks"></i> All Assignments
                </a>
                <?php if ($role == 'admin'): ?>
                    <a href="admin_dashboard.php">
                        <i class="fas fa-cogs"></i> Admin
                    </a>
                <?php elseif ($role == 'teacher'): ?>
                    <a href="dashboard.php">
                        <i class="fas fa-chalkboard-teacher"></i> Teacher
                    </a>
                <?php endif; ?>
                <a href="logout.php" onclick="return confirm('Are you sure you want to logout?')">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </nav>
        </div>
    </header>

    <main>
        <div class="container">
            <!-- Page Header -->
            <div class="page-header">
                <h1><i class="fas fa-tasks"></i> All Assignments</h1>
                <div class="search-box">
                    <i class="fas fa-search search-icon"></i>
                    <form method="GET" action="" class="d-flex gap-1">
                        <input type="text" name="search" class="form-control" 
                               placeholder="Search assignments..." 
                               value="<?php echo htmlspecialchars($filters['search'] ?? ''); ?>">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search"></i>
                        </button>
                    </form>
                </div>
            </div>
            
            <?php if (isset($_GET['deleted']) && $_GET['deleted'] == 1): ?>
                <div class="alert alert-success fade-in">
                    <i class="fas fa-check-circle"></i> Assignment deleted successfully!
                </div>
            <?php endif; ?>
            
            <?php if (isset($_GET['submitted']) && $_GET['submitted'] == 1): ?>
                <div class="alert alert-success fade-in">
                    <i class="fas fa-check-circle"></i> Assignment submitted successfully!
                </div>
            <?php endif; ?>
            
            <?php if (isset($_GET['created']) && $_GET['created'] == 1): ?>
                <div class="alert alert-success fade-in">
                    <i class="fas fa-check-circle"></i> Assignment created successfully!
                </div>
            <?php endif; ?>
            
            <!-- Student Statistics -->
            <?php if ($role == 'student'): ?>
                <div class="stats-cards">
                    <div class="stat-card fade-in">
                        <div class="stat-icon">
                            <i class="fas fa-file-alt"></i>
                        </div>
                        <div class="stat-title">Total Assignments</div>
                        <div class="stat-value"><?php echo $total_assignments; ?></div>
                    </div>
                    
                    <div class="stat-card fade-in">
                        <div class="stat-icon">
                            <i class="fas fa-paper-plane"></i>
                        </div>
                        <div class="stat-title">Submitted</div>
                        <div class="stat-value"><?php echo $submitted_assignments; ?></div>
                    </div>
                    
                    <div class="stat-card fade-in">
                        <div class="stat-icon">
                            <i class="fas fa-star"></i>
                        </div>
                        <div class="stat-title">Graded</div>
                        <div class="stat-value"><?php echo $graded_assignments; ?></div>
                    </div>
                    
                    <div class="stat-card fade-in">
                        <div class="stat-icon">
                            <i class="fas fa-clock"></i>
                        </div>
                        <div class="stat-title">Upcoming</div>
                        <div class="stat-value"><?php echo $upcoming_assignments; ?></div>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- Filter Section -->
            <div class="filter-section fade-in">
                <h3 class="mb-2"><i class="fas fa-filter"></i> Filter Assignments</h3>
                <form method="GET" action="">
                    <div class="filter-grid">
                        <div class="filter-group">
                            <label class="filter-label">Status</label>
                            <select name="status" class="form-control" onchange="this.form.submit()">
                                <option value="">All Status</option>
                                <option value="active" <?php echo ($filters['status'] ?? '') == 'active' ? 'selected' : ''; ?>>Active</option>
                                <option value="upcoming" <?php echo ($filters['status'] ?? '') == 'upcoming' ? 'selected' : ''; ?>>Upcoming (Next 7 days)</option>
                                <option value="past" <?php echo ($filters['status'] ?? '') == 'past' ? 'selected' : ''; ?>>Past Due</option>
                                <?php if ($role == 'student'): ?>
                                    <option value="submitted" <?php echo ($filters['status'] ?? '') == 'submitted' ? 'selected' : ''; ?>>Submitted</option>
                                    <option value="not_submitted" <?php echo ($filters['status'] ?? '') == 'not_submitted' ? 'selected' : ''; ?>>Not Submitted</option>
                                    <option value="graded" <?php echo ($filters['status'] ?? '') == 'graded' ? 'selected' : ''; ?>>Graded</option>
                                <?php endif; ?>
                            </select>
                        </div>
                        
                        <?php if ($role != 'student'): ?>
                            <div class="filter-group">
                                <label class="filter-label">Class</label>
                                <select name="class_id" class="form-control" onchange="this.form.submit()">
                                    <option value="">All Classes</option>
                                    <?php foreach ($classes as $class): ?>
                                        <option value="<?php echo $class['id']; ?>" 
                                                <?php echo ($filters['class_id'] ?? '') == $class['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($class['class_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="filter-group">
                                <label class="filter-label">Teacher</label>
                                <select name="teacher_id" class="form-control" onchange="this.form.submit()">
                                    <option value="">All Teachers</option>
                                    <?php foreach ($teachers as $teacher): ?>
                                        <option value="<?php echo $teacher['id']; ?>" 
                                                <?php echo ($filters['teacher_id'] ?? '') == $teacher['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($teacher['full_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Hidden search field to preserve search -->
                    <?php if (isset($filters['search'])): ?>
                        <input type="hidden" name="search" value="<?php echo htmlspecialchars($filters['search']); ?>">
                    <?php endif; ?>
                    
                    <div class="d-flex justify-content-end mt-2">
                        <a href="all_assignment.php" class="btn btn-secondary">
                            <i class="fas fa-redo"></i> Clear Filters
                        </a>
                    </div>
                </form>
                
                <!-- Active Filters -->
                <?php if (!empty($filters)): ?>
                    <div class="filter-tags mt-2">
                        <?php foreach ($filters as $key => $value): ?>
                            <?php if (!empty($value) && $key != 'search'): ?>
                                <span class="filter-tag">
                                    <?php 
                                    $display_name = ucfirst(str_replace('_', ' ', $key));
                                    $display_value = $value;
                                    
                                    if ($key == 'status') {
                                        $status_names = [
                                            'active' => 'Active',
                                            'upcoming' => 'Upcoming',
                                            'past' => 'Past Due',
                                            'submitted' => 'Submitted',
                                            'not_submitted' => 'Not Submitted',
                                            'graded' => 'Graded'
                                        ];
                                        $display_value = $status_names[$value] ?? $value;
                                    } elseif ($key == 'class_id') {
                                        foreach ($classes as $class) {
                                            if ($class['id'] == $value) {
                                                $display_value = $class['class_name'];
                                                break;
                                            }
                                        }
                                    } elseif ($key == 'teacher_id') {
                                        foreach ($teachers as $teacher) {
                                            if ($teacher['id'] == $value) {
                                                $display_value = $teacher['full_name'];
                                                break;
                                            }
                                        }
                                    }
                                    ?>
                                    <?php echo $display_name; ?>: <?php echo htmlspecialchars($display_value); ?>
                                    <button type="button" class="filter-tag-remove" onclick="removeFilter('<?php echo $key; ?>')">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </span>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Assignments Grid -->
            <?php if (empty($assignments)): ?>
                <div class="empty-state fade-in">
                    <i class="fas fa-file-alt"></i>
                    <h3>No Assignments Found</h3>
                    <p><?php echo !empty($filters) ? 'Try adjusting your filters or search terms.' : 'No assignments have been created yet.'; ?></p>
                    <?php if ($role == 'admin' || $role == 'teacher'): ?>
                        <a href="create_assignment.php" class="btn btn-primary mt-2">
                            <i class="fas fa-plus"></i> Create Assignment
                        </a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="assignments-grid">
                    <?php foreach ($assignments as $assignment): ?>
                        <?php
                        $due_date = strtotime($assignment['due_date']);
                        $now = time();
                        $days_diff = floor(($due_date - $now) / (60 * 60 * 24));
                        
                        // Determine status
                        $status_class = '';
                        $status_text = '';
                        $status_icon = '';
                        
                        if ($role == 'student') {
                            if ($assignment['submission_id']) {
                                if ($assignment['score'] !== null) {
                                    $status_class = 'status-graded';
                                    $status_text = 'Graded';
                                    $status_icon = 'fa-star';
                                } else {
                                    $status_class = 'status-completed';
                                    $status_text = 'Submitted';
                                    $status_icon = 'fa-check-circle';
                                }
                            } else {
                                if ($days_diff < 0) {
                                    $status_class = 'status-overdue';
                                    $status_text = 'Overdue';
                                    $status_icon = 'fa-exclamation-triangle';
                                } elseif ($days_diff <= 3) {
                                    $status_class = 'status-due-soon';
                                    $status_text = 'Due Soon';
                                    $status_icon = 'fa-clock';
                                } else {
                                    $status_class = 'status-upcoming';
                                    $status_text = 'Upcoming';
                                    $status_icon = 'fa-calendar-alt';
                                }
                            }
                        } else {
                            if ($days_diff < 0) {
                                $status_class = 'status-overdue';
                                $status_text = 'Overdue';
                                $status_icon = 'fa-exclamation-triangle';
                            } elseif ($days_diff <= 3) {
                                $status_class = 'status-due-soon';
                                $status_text = 'Due Soon';
                                $status_icon = 'fa-clock';
                            } else {
                                $status_class = 'status-upcoming';
                                $status_text = 'Upcoming';
                                $status_icon = 'fa-calendar-alt';
                            }
                        }
                        ?>
                        
                        <div class="assignment-card fade-in">
                            <div class="assignment-header">
                                <h3 class="assignment-title"><?php echo htmlspecialchars($assignment['title']); ?></h3>
                                <p class="assignment-teacher">
                                    <i class="fas fa-chalkboard-teacher"></i>
                                    <?php echo htmlspecialchars($assignment['teacher_name']); ?>
                                    <?php if (!empty($assignment['class_name'])): ?>
                                        • <?php echo htmlspecialchars($assignment['class_name']); ?>
                                    <?php endif; ?>
                                </p>
                            </div>
                            
                            <div class="assignment-body">
                                <div class="assignment-meta">
                                    <div class="meta-item">
                                        <i class="fas fa-calendar-day"></i>
                                        <span>Due: <?php echo date('M j, Y', $due_date); ?></span>
                                    </div>
                                    
                                    <div class="meta-item">
                                        <i class="fas fa-chart-bar"></i>
                                        <span>Max: <?php echo $assignment['max_score']; ?> pts</span>
                                    </div>
                                    
                                    <?php if ($role != 'student'): ?>
                                        <div class="meta-item">
                                            <i class="fas fa-users"></i>
                                            <span>Submissions: <?php echo $assignment['submission_count']; ?></span>
                                        </div>
                                        
                                        <div class="meta-item">
                                            <i class="fas fa-check-circle"></i>
                                            <span>Graded: <?php echo $assignment['graded_count']; ?></span>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <?php if ($role == 'student' && $assignment['submission_id']): ?>
                                        <div class="meta-item">
                                            <i class="fas fa-paper-plane"></i>
                                            <span>Submitted: <?php echo date('M j', strtotime($assignment['submitted_at'])); ?></span>
                                        </div>
                                        
                                        <?php if ($assignment['score'] !== null): ?>
                                            <div class="meta-item">
                                                <i class="fas fa-star"></i>
                                                <span>Score: <?php echo $assignment['score']; ?>/<?php echo $assignment['max_score']; ?></span>
                                            </div>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                                
                                <?php if (!empty($assignment['description'])): ?>
                                    <p class="assignment-description">
                                        <?php echo htmlspecialchars(substr($assignment['description'], 0, 200)); ?>
                                        <?php echo strlen($assignment['description']) > 200 ? '...' : ''; ?>
                                    </p>
                                <?php endif; ?>
                                
                                <?php if (!empty($assignment['subject'])): ?>
                                    <div class="mb-2">
                                        <span class="badge badge-info">
                                            <i class="fas fa-book"></i> <?php echo htmlspecialchars($assignment['subject']); ?>
                                        </span>
                                    </div>
                                <?php endif; ?>
                                
                                <div class="d-flex align-items-center gap-2">
                                    <span class="status-indicator <?php echo $status_class; ?>">
                                        <i class="fas <?php echo $status_icon; ?>"></i>
                                        <?php echo $status_text; ?>
                                    </span>
                                    
                                    <?php if ($days_diff < 0): ?>
                                        <span class="badge badge-danger"><?php echo abs($days_diff); ?> days late</span>
                                    <?php elseif ($days_diff <= 3): ?>
                                        <span class="badge badge-warning">Due in <?php echo $days_diff; ?> days</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <div class="assignment-footer">
                                <div>
                                    <a href="assignment.php?id=<?php echo $assignment['id']; ?>" class="btn btn-primary btn-sm">
                                        <i class="fas fa-eye"></i> View
                                    </a>
                                    
                                    <?php if ($role == 'student' && !$assignment['submission_id']): ?>
                                        <a href="assignment.php?id=<?php echo $assignment['id']; ?>#submit" class="btn btn-success btn-sm">
                                            <i class="fas fa-paper-plane"></i> Submit
                                        </a>
                                    <?php endif; ?>
                                    
                                    <?php if (($role == 'admin' || ($role == 'teacher' && $assignment['teacher_id'] == $user_id)) && $assignment['submission_count'] > 0): ?>
                                        <a href="assignment_submissions.php?id=<?php echo $assignment['id']; ?>" class="btn btn-warning btn-sm">
                                            <i class="fas fa-star"></i> Grade (<?php echo $assignment['submission_count'] - $assignment['graded_count']; ?> left)
                                        </a>
                                    <?php endif; ?>
                                </div>
                                
                                <?php if ($role == 'admin' || ($role == 'teacher' && $assignment['teacher_id'] == $user_id)): ?>
                                    <div>
                                        <a href="edit_assignment.php?id=<?php echo $assignment['id']; ?>" class="btn btn-info btn-sm">
                                            <i class="fas fa-edit"></i> Edit
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                    <div class="pagination">
                        <?php if ($page > 1): ?>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>" class="page-link">
                                <i class="fas fa-chevron-left"></i> Previous
                            </a>
                        <?php else: ?>
                            <span class="page-link disabled">
                                <i class="fas fa-chevron-left"></i> Previous
                            </span>
                        <?php endif; ?>
                        
                        <?php
                        $start_page = max(1, $page - 2);
                        $end_page = min($total_pages, $start_page + 4);
                        $start_page = max(1, $end_page - 4);
                        
                        for ($i = $start_page; $i <= $end_page; $i++):
                        ?>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>" 
                               class="page-link <?php echo $i == $page ? 'active' : ''; ?>">
                                <?php echo $i; ?>
                            </a>
                        <?php endfor; ?>
                        
                        <?php if ($page < $total_pages): ?>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>" class="page-link">
                                Next <i class="fas fa-chevron-right"></i>
                            </a>
                        <?php else: ?>
                            <span class="page-link disabled">
                                Next <i class="fas fa-chevron-right"></i>
                            </span>
                        <?php endif; ?>
                    </div>
                    
                    <div class="text-center mt-2 text-muted">
                        Showing <?php echo (($page - 1) * $limit) + 1; ?> to <?php echo min($page * $limit, $total_rows); ?> of <?php echo $total_rows; ?> assignments
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </main>

    <footer>
        <div class="container">
            <p>&copy; <?php echo date('Y'); ?> School Management System. All rights reserved.</p>
            <p style="font-size: 0.9rem; margin-top: 0.5rem;">
                <i class="fas fa-user"></i>
                Logged in as: <strong><?php echo htmlspecialchars($full_name); ?></strong> 
                (<?php echo htmlspecialchars($role); ?>)
            </p>
        </div>
    </footer>

    <script>
        // Remove filter
        function removeFilter(filterName) {
            const url = new URL(window.location.href);
            url.searchParams.delete(filterName);
            window.location.href = url.toString();
        }
        
        // Auto-submit forms on select change
        document.addEventListener('DOMContentLoaded', function() {
            const selects = document.querySelectorAll('select[onchange="this.form.submit()"]');
            selects.forEach(select => {
                select.addEventListener('change', function() {
                    this.form.submit();
                });
            });
            
            // Add animation to cards on scroll
            const observerOptions = {
                threshold: 0.1,
                rootMargin: '0px 0px -50px 0px'
            };
            
            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('fade-in');
                    }
                });
            }, observerOptions);
            
            document.querySelectorAll('.assignment-card').forEach(card => {
                observer.observe(card);
            });
            
            // Quick status filter
            const quickFilterButtons = document.querySelectorAll('.quick-filter');
            quickFilterButtons.forEach(button => {
                button.addEventListener('click', function() {
                    const status = this.dataset.status;
                    const url = new URL(window.location.href);
                    
                    if (status) {
                        url.searchParams.set('status', status);
                    } else {
                        url.searchParams.delete('status');
                    }
                    
                    window.location.href = url.toString();
                });
            });
            
            // Search form submission
            const searchForm = document.querySelector('.search-box form');
            const searchInput = searchForm.querySelector('input[name="search"]');
            
            searchForm.addEventListener('submit', function(e) {
                if (!searchInput.value.trim()) {
                    e.preventDefault();
                    const url = new URL(window.location.href);
                    url.searchParams.delete('search');
                    window.location.href = url.toString();
                }
            });
            
            // Keyboard shortcuts
            document.addEventListener('keydown', function(e) {
                // Ctrl+F to focus search
                if (e.ctrlKey && e.key === 'f') {
                    e.preventDefault();
                    searchInput.focus();
                }
                
                // Escape to clear search
                if (e.key === 'Escape' && document.activeElement === searchInput) {
                    searchInput.value = '';
                    searchForm.submit();
                }
            });
        });
        
        // Export assignments (for teachers/admins)
        function exportAssignments(format) {
            const filters = new URLSearchParams(window.location.search);
            filters.append('export', format);
            
            window.location.href = `export_assignments.php?${filters.toString()}`;
        }
    </script>
</body>
</html>