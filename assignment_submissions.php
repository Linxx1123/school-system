<?php
// assignment_submissions.php - View and manage assignment submissions
require_once 'db.php';

// Check if user is logged in
require_login();

// Get user info from session
$user_id = get_user_id();
$username = get_username();
$full_name = get_full_name();
$role = get_user_role();

// Get assignment ID from URL
$assignment_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Get filter parameters
$status_filter = $_GET['status'] ?? 'all';
$sort_by = $_GET['sort'] ?? 'submitted_at';
$sort_order = $_GET['order'] ?? 'desc';
$search = $_GET['search'] ?? '';

// Validate sort parameters
$allowed_sorts = ['student_name', 'submitted_at', 'score', 'status'];
$allowed_orders = ['asc', 'desc'];
$sort_by = in_array($sort_by, $allowed_sorts) ? $sort_by : 'submitted_at';
$sort_order = in_array($sort_order, $allowed_orders) ? $sort_order : 'desc';

// Initialize variables
$assignment = null;
$submissions = [];
$total_submissions = 0;
$pending_count = 0;
$graded_count = 0;
$average_score = 0;

// Check if user has permission to view submissions
if ($role == 'student') {
    header("Location: assignment.php?id=" . $assignment_id);
    exit();
}

// Fetch assignment details
if ($assignment_id > 0) {
    $stmt = $conn->prepare("
        SELECT a.*, 
               u.full_name as teacher_name,
               c.class_name
        FROM assignments a 
        JOIN users u ON a.teacher_id = u.id 
        LEFT JOIN classes c ON a.class_id = c.id 
        WHERE a.id = ?
    ");
    $stmt->bind_param("i", $assignment_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $assignment = $result->fetch_assoc();
    $stmt->close();
    
    if (!$assignment) {
        header("Location: all_assignments.php?error=not_found");
        exit();
    }
    
    // Check if teacher owns this assignment
    if ($role == 'teacher' && $assignment['teacher_id'] != $user_id) {
        header("Location: all_assignments.php?error=no_permission");
        exit();
    }
}

// Build submission query
$where_clause = "WHERE s.assignment_id = ?";
$params = [$assignment_id];
$param_types = "i";

// Add search filter
if (!empty($search)) {
    $where_clause .= " AND (u.full_name LIKE ? OR u.username LIKE ?)";
    $search_term = "%$search%";
    $params[] = $search_term;
    $params[] = $search_term;
    $param_types .= "ss";
}

// Add status filter
if ($status_filter == 'graded') {
    $where_clause .= " AND s.score IS NOT NULL";
} elseif ($status_filter == 'pending') {
    $where_clause .= " AND s.score IS NULL";
}

// Get total counts
$count_query = "
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN s.score IS NULL THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN s.score IS NOT NULL THEN 1 ELSE 0 END) as graded,
        AVG(s.score) as avg_score
    FROM assignment_submissions s
    JOIN users u ON s.student_id = u.id
    WHERE s.assignment_id = ?
";

$count_stmt = $conn->prepare($count_query);
$count_stmt->bind_param("i", $assignment_id);
$count_stmt->execute();
$count_result = $count_stmt->get_result();
$counts = $count_result->fetch_assoc();
$count_stmt->close();

$total_submissions = $counts['total'] ?? 0;
$pending_count = $counts['pending'] ?? 0;
$graded_count = $counts['graded'] ?? 0;
$average_score = $counts['avg_score'] ?? 0;

// Build sorting
$order_clause = "";
switch ($sort_by) {
    case 'student_name':
        $order_clause = "ORDER BY u.full_name $sort_order";
        break;
    case 'score':
        $order_clause = "ORDER BY s.score $sort_order";
        break;
    case 'status':
        $order_clause = "ORDER BY s.score IS NULL $sort_order, s.submitted_at $sort_order";
        break;
    default:
        $order_clause = "ORDER BY s.submitted_at $sort_order";
}

// Fetch submissions
$query = "
    SELECT 
        s.*,
        u.full_name as student_name,
        u.username as student_username,
        u.email as student_email,
        CASE 
            WHEN s.score IS NULL THEN 'pending'
            ELSE 'graded'
        END as status,
        DATEDIFF(NOW(), s.submitted_at) as days_ago
    FROM assignment_submissions s
    JOIN users u ON s.student_id = u.id
    $where_clause
    $order_clause
    LIMIT 100
";

$stmt = $conn->prepare($query);
if ($stmt) {
    if (count($params) > 1) {
        $stmt->bind_param($param_types, ...$params);
    } else {
        $stmt->bind_param($param_types, $assignment_id);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $submissions = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

// Handle bulk actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $max_score = $assignment['max_score'] ?? 100;
    
    // Bulk grade action
    if (isset($_POST['bulk_grade']) && isset($_POST['submission_ids'])) {
        $submission_ids = $_POST['submission_ids'];
        $bulk_score = intval($_POST['bulk_score']);
        $bulk_feedback = sanitize_input($_POST['bulk_feedback']);
        
        if ($bulk_score >= 0 && $bulk_score <= $max_score) {
            $success_count = 0;
            $error_count = 0;
            
            foreach ($submission_ids as $sub_id) {
                $sub_id = intval($sub_id);
                $grade_stmt = $conn->prepare("
                    UPDATE assignment_submissions 
                    SET score = ?, feedback = ?, graded_at = NOW() 
                    WHERE id = ?
                ");
                $grade_stmt->bind_param("isi", $bulk_score, $bulk_feedback, $sub_id);
                
                if ($grade_stmt->execute()) {
                    $success_count++;
                } else {
                    $error_count++;
                }
                $grade_stmt->close();
            }
            
            if ($success_count > 0) {
                $success_message = "Successfully graded $success_count submission(s)";
                if ($error_count > 0) {
                    $success_message .= " ($error_count failed)";
                }
            }
            
            // Refresh counts
            $count_stmt = $conn->prepare($count_query);
            $count_stmt->bind_param("i", $assignment_id);
            $count_stmt->execute();
            $count_result = $count_stmt->get_result();
            $counts = $count_result->fetch_assoc();
            $count_stmt->close();
            
            $total_submissions = $counts['total'] ?? 0;
            $pending_count = $counts['pending'] ?? 0;
            $graded_count = $counts['graded'] ?? 0;
            $average_score = $counts['avg_score'] ?? 0;
        } else {
            $error_message = "Score must be between 0 and " . $max_score;
        }
    }
    
    // Delete submissions
    if (isset($_POST['delete_submissions']) && isset($_POST['submission_ids'])) {
        $submission_ids = $_POST['submission_ids'];
        $success_count = 0;
        $error_count = 0;
        
        foreach ($submission_ids as $sub_id) {
            $sub_id = intval($sub_id);
            
            // Get file path first
            $file_stmt = $conn->prepare("SELECT file_path FROM assignment_submissions WHERE id = ?");
            $file_stmt->bind_param("i", $sub_id);
            $file_stmt->execute();
            $file_result = $file_stmt->get_result();
            $file_data = $file_result->fetch_assoc();
            $file_stmt->close();
            
            // Delete from database
            $delete_stmt = $conn->prepare("DELETE FROM assignment_submissions WHERE id = ?");
            $delete_stmt->bind_param("i", $sub_id);
            
            if ($delete_stmt->execute()) {
                // Delete file if exists
                if ($file_data['file_path'] && file_exists($file_data['file_path'])) {
                    unlink($file_data['file_path']);
                }
                $success_count++;
            } else {
                $error_count++;
            }
            $delete_stmt->close();
        }
        
        if ($success_count > 0) {
            $success_message = "Successfully deleted $success_count submission(s)";
            if ($error_count > 0) {
                $success_message .= " ($error_count failed)";
            }
            
            // Refresh data
            $stmt = $conn->prepare($query);
            if (count($params) > 1) {
                $stmt->bind_param($param_types, ...$params);
            } else {
                $stmt->bind_param($param_types, $assignment_id);
            }
            $stmt->execute();
            $result = $stmt->get_result();
            $submissions = $result->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
    }
}

// Get class students who haven't submitted
$not_submitted = [];
if ($assignment && isset($assignment['class_id'])) {
    $not_submitted_query = "
        SELECT u.id, u.full_name, u.username, u.email
        FROM users u
        JOIN students s ON u.id = s.user_id
        WHERE s.class_id = ?
        AND u.role = 'student'
        AND u.is_active = 1
        AND NOT EXISTS (
            SELECT 1 FROM assignment_submissions sub 
            WHERE sub.student_id = u.id 
            AND sub.assignment_id = ?
        )
        ORDER BY u.full_name
    ";
    
    $not_submitted_stmt = $conn->prepare($not_submitted_query);
    $not_submitted_stmt->bind_param("ii", $assignment['class_id'], $assignment_id);
    $not_submitted_stmt->execute();
    $not_submitted_result = $not_submitted_stmt->get_result();
    $not_submitted = $not_submitted_result->fetch_all(MYSQLI_ASSOC);
    $not_submitted_stmt->close();
}

// Get max score safely for use in HTML
$max_score = $assignment['max_score'] ?? 100;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assignment Submissions - School Management System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* ===== BASE STYLES ===== */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, sans-serif;
            line-height: 1.6;
            color: #333;
            background-color: #f8fafc;
            min-height: 100vh;
        }
        
        .container {
            width: 100%;
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 16px;
        }
        
        /* ===== HEADER STYLES ===== */
        header {
            background: linear-gradient(135deg, #2c3e50, #3498db);
            color: white;
            padding: 12px 0;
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
            gap: 12px;
        }
        
        .logo {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 1.2rem;
            font-weight: bold;
        }
        
        .logo i {
            font-size: 1.8rem;
        }
        
        .nav-links {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        
        .nav-links a {
            color: white;
            text-decoration: none;
            padding: 6px 12px;
            border-radius: 4px;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 6px;
            font-weight: 500;
            font-size: 0.9rem;
        }
        
        .nav-links a:hover {
            background-color: rgba(255, 255, 255, 0.15);
            transform: translateY(-1px);
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 6px 12px;
            background-color: rgba(255, 255, 255, 0.1);
            border-radius: 20px;
            margin-right: 6px;
            font-size: 0.9rem;
        }
        
        /* ===== MAIN CONTENT ===== */
        main {
            padding: 20px 0 40px;
            min-height: calc(100vh - 180px);
        }
        
        /* Page Header */
        .page-header {
            display: flex;
            flex-direction: column;
            gap: 16px;
            margin-bottom: 24px;
        }
        
        .page-header h1 {
            margin: 0;
            color: #2c3e50;
            font-size: 1.8rem;
        }
        
        .page-header-actions {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }
        
        /* Assignment Header */
        .assignment-header {
            background: linear-gradient(135deg, #4361ee, #3a0ca3);
            color: white;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 24px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }
        
        .assignment-title {
            font-size: 1.4rem;
            font-weight: 600;
            margin-bottom: 8px;
        }
        
        .assignment-description {
            opacity: 0.9;
            margin-bottom: 16px;
            font-size: 0.95rem;
        }
        
        .assignment-meta {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-top: 16px;
        }
        
        .meta-item {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.9rem;
        }
        
        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }
        
        .stat-card {
            background: white;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            text-align: center;
            transition: all 0.3s ease;
        }
        
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.12);
        }
        
        .stat-icon {
            font-size: 2rem;
            margin-bottom: 12px;
        }
        
        .stat-value {
            font-size: 2rem;
            font-weight: bold;
            color: #2c3e50;
            margin-bottom: 4px;
        }
        
        .stat-label {
            font-size: 0.85rem;
            color: #666;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .stat-total .stat-icon { color: #3498db; }
        .stat-pending .stat-icon { color: #f39c12; }
        .stat-graded .stat-icon { color: #27ae60; }
        .stat-average .stat-icon { color: #9b59b6; }
        
        /* Control Bar */
        .control-bar {
            background: white;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            margin-bottom: 24px;
        }
        
        .search-box {
            position: relative;
            margin-bottom: 16px;
        }
        
        .search-box .form-control {
            padding-left: 40px;
        }
        
        .search-icon {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #666;
        }
        
        /* Filter Tabs */
        .filter-tabs {
            display: flex;
            gap: 8px;
            margin-bottom: 16px;
            flex-wrap: wrap;
        }
        
        .filter-tab {
            padding: 8px 16px;
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 4px;
            color: #333;
            text-decoration: none;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 0.9rem;
        }
        
        .filter-tab:hover {
            background: #e9ecef;
            text-decoration: none;
        }
        
        .filter-tab.active {
            background: #3498db;
            color: white;
            border-color: #3498db;
        }
        
        .filter-tab .badge {
            margin-left: 4px;
        }
        
        /* Sort Controls */
        .sort-controls {
            display: grid;
            grid-template-columns: 1fr;
            gap: 12px;
        }
        
        @media (min-width: 768px) {
            .sort-controls {
                grid-template-columns: repeat(4, 1fr);
                align-items: end;
            }
        }
        
        .sort-group {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        
        .sort-group label {
            font-size: 0.9rem;
            font-weight: 500;
            color: #555;
        }
        
        /* Form Elements */
        .form-control {
            width: 100%;
            padding: 10px 14px;
            border: 1px solid #dee2e6;
            border-radius: 6px;
            font-size: 0.95rem;
            transition: all 0.3s ease;
        }
        
        .form-control:focus {
            outline: none;
            border-color: #3498db;
            box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.1);
        }
        
        textarea.form-control {
            min-height: 100px;
            resize: vertical;
        }
        
        /* Buttons */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 10px 20px;
            border: none;
            border-radius: 6px;
            font-size: 0.95rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            white-space: nowrap;
        }
        
        .btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #3498db, #2980b9);
            color: white;
        }
        
        .btn-primary:hover {
            background: linear-gradient(135deg, #2980b9, #2573a7);
        }
        
        .btn-success {
            background: linear-gradient(135deg, #27ae60, #219653);
            color: white;
        }
        
        .btn-warning {
            background: linear-gradient(135deg, #f39c12, #e67e22);
            color: white;
        }
        
        .btn-danger {
            background: linear-gradient(135deg, #e74c3c, #c0392b);
            color: white;
        }
        
        .btn-info {
            background: linear-gradient(135deg, #17a2b8, #138496);
            color: white;
        }
        
        .btn-secondary {
            background: #95a5a6;
            color: white;
        }
        
        .btn-secondary:hover {
            background: #7f8c8d;
        }
        
        .btn-sm {
            padding: 6px 12px;
            font-size: 0.85rem;
        }
        
        .btn-block {
            width: 100%;
            display: flex;
        }
        
        /* Bulk Actions */
        .bulk-actions {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 24px;
            border: 1px solid #dee2e6;
            display: none;
        }
        
        .bulk-actions.show {
            display: block;
            animation: slideIn 0.3s ease;
        }
        
        @keyframes slideIn {
            from { transform: translateY(-10px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
        
        .bulk-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 16px;
        }
        
        .bulk-header h3 {
            margin: 0;
            font-size: 1.2rem;
        }
        
        .bulk-form {
            display: grid;
            grid-template-columns: 1fr;
            gap: 16px;
        }
        
        @media (min-width: 768px) {
            .bulk-form {
                grid-template-columns: repeat(3, 1fr);
            }
        }
        
        /* Table */
        .table-container {
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            overflow: hidden;
            margin-bottom: 24px;
        }
        
        .table-responsive {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1000px;
        }
        
        th {
            background: #f8f9fa;
            padding: 14px;
            text-align: left;
            font-weight: 600;
            color: #2c3e50;
            border-bottom: 2px solid #dee2e6;
            white-space: nowrap;
            font-size: 0.9rem;
        }
        
        td {
            padding: 14px;
            border-bottom: 1px solid #e9ecef;
            vertical-align: middle;
            font-size: 0.9rem;
        }
        
        tr:hover {
            background: #f8f9fa;
        }
        
        /* Checkbox Cell */
        .checkbox-cell {
            width: 40px;
            text-align: center;
        }
        
        .bulk-checkbox {
            width: 18px;
            height: 18px;
            cursor: pointer;
        }
        
        /* Student Info */
        .student-info {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .student-avatar {
            width: 36px;
            height: 36px;
            background: linear-gradient(135deg, #3498db, #2980b9);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            flex-shrink: 0;
        }
        
        .student-details h4 {
            margin: 0;
            font-size: 0.95rem;
        }
        
        .student-details small {
            color: #666;
            font-size: 0.8rem;
        }
        
        /* Submission Info */
        .submission-info {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        
        .submission-time {
            font-size: 0.8rem;
            color: #666;
        }
        
        /* Score Display */
        .score-display {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .score-value {
            font-size: 1.1rem;
            font-weight: bold;
            min-width: 60px;
        }
        
        .score-bar {
            flex: 1;
            height: 6px;
            background: #e9ecef;
            border-radius: 3px;
            overflow: hidden;
            min-width: 80px;
        }
        
        .score-fill {
            height: 100%;
            background: linear-gradient(90deg, #27ae60, #2ecc71);
            border-radius: 3px;
        }
        
        /* Status Badge */
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .status-pending {
            background: #fff3cd;
            color: #856404;
        }
        
        .status-graded {
            background: #d4edda;
            color: #155724;
        }
        
        .status-late {
            background: #f8d7da;
            color: #721c24;
        }
        
        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
        }
        
        .action-buttons .btn {
            padding: 4px 8px;
            font-size: 0.8rem;
        }
        
        /* Alerts */
        .alert {
            padding: 14px 20px;
            border-radius: 6px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            border: 1px solid transparent;
        }
        
        .alert-success {
            background: linear-gradient(135deg, #d4edda, #c3e6cb);
            color: #155724;
            border-color: #c3e6cb;
        }
        
        .alert-danger {
            background: linear-gradient(135deg, #f8d7da, #f5c6cb);
            color: #721c24;
            border-color: #f5c6cb;
        }
        
        /* Badges */
        .badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 500;
        }
        
        .badge-success {
            background-color: #d4edda;
            color: #155724;
        }
        
        .badge-warning {
            background-color: #fff3cd;
            color: #856404;
        }
        
        .badge-secondary {
            background-color: #e2e3e5;
            color: #383d41;
        }
        
        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #6c757d;
        }
        
        .empty-state i {
            font-size: 3rem;
            margin-bottom: 16px;
            color: #dee2e6;
            opacity: 0.7;
        }
        
        .empty-state h3 {
            margin-bottom: 8px;
            font-size: 1.3rem;
        }
        
        /* Not Submitted List */
        .not-submitted-section {
            background: white;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            margin-top: 24px;
        }
        
        .not-submitted-section h3 {
            margin-bottom: 12px;
            font-size: 1.2rem;
        }
        
        .not-submitted-list {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 12px;
            margin-top: 16px;
        }
        
        .not-submitted-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px;
            background: #f8f9fa;
            border-radius: 6px;
            border: 1px solid #e9ecef;
        }
        
        /* Footer */
        footer {
            background-color: #2c3e50;
            color: white;
            padding: 20px 0;
            text-align: center;
        }
        
        footer p {
            margin: 4px 0;
            opacity: 0.9;
            font-size: 0.9rem;
        }
        
        /* ===== RESPONSIVE STYLES ===== */
        
        /* Small Mobile (max-width: 576px) */
        @media (max-width: 576px) {
            .container {
                padding: 0 12px;
            }
            
            .header-container {
                flex-direction: column;
                text-align: center;
            }
            
            .nav-links {
                width: 100%;
                justify-content: center;
            }
            
            .user-info {
                width: 100%;
                justify-content: center;
                margin-right: 0;
            }
            
            .assignment-meta {
                grid-template-columns: 1fr;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .page-header h1 {
                font-size: 1.5rem;
            }
            
            .stat-value {
                font-size: 1.8rem;
            }
            
            .filter-tabs {
                justify-content: center;
            }
            
            .action-buttons {
                flex-direction: column;
            }
            
            .action-buttons .btn {
                width: 100%;
            }
            
            .student-info {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .not-submitted-list {
                grid-template-columns: 1fr;
            }
        }
        
        /* Tablet (768px - 992px) */
        @media (min-width: 768px) and (max-width: 992px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .bulk-form {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        
        /* Desktop (min-width: 992px) */
        @media (min-width: 992px) {
            .container {
                padding: 0 24px;
            }
            
            .stats-grid {
                grid-template-columns: repeat(4, 1fr);
            }
            
            .assignment-meta {
                grid-template-columns: repeat(4, 1fr);
            }
            
            .sort-controls {
                display: flex;
                gap: 16px;
                align-items: end;
            }
            
            .sort-group {
                flex: 1;
            }
        }
        
        /* Large Desktop (min-width: 1200px) */
        @media (min-width: 1200px) {
            .container {
                max-width: 1400px;
            }
        }
        
        /* ===== UTILITY CLASSES ===== */
        .d-none { display: none; }
        .d-flex { display: flex; }
        .d-grid { display: grid; }
        .d-block { display: block; }
        .gap-1 { gap: 8px; }
        .gap-2 { gap: 16px; }
        .mt-1 { margin-top: 8px; }
        .mt-2 { margin-top: 16px; }
        .mt-3 { margin-top: 24px; }
        .mt-4 { margin-top: 32px; }
        .mb-1 { margin-bottom: 8px; }
        .mb-2 { margin-bottom: 16px; }
        .mb-3 { margin-bottom: 24px; }
        .mb-4 { margin-bottom: 32px; }
        .text-center { text-align: center; }
        .text-muted { color: #666; }
        .justify-content-between { justify-content: space-between; }
        .align-items-center { align-items: center; }
        .flex-wrap { flex-wrap: wrap; }
        .w-100 { width: 100%; }
    </style>
</head>
<body>
    <!-- Loading Overlay -->
    <div id="loadingOverlay" class="loading-overlay" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(255,255,255,0.9); z-index: 9999; justify-content: center; align-items: center;">
        <div class="spinner" style="width: 40px; height: 40px; border: 4px solid #f3f3f3; border-top: 4px solid #3498db; border-radius: 50%; animation: spin 1s linear infinite;"></div>
    </div>

    <!-- Header -->
    <header>
        <div class="container">
            <div class="header-container">
                <div class="logo">
                    <i class="fas fa-graduation-cap"></i>
                    <span>School Management System</span>
                </div>
                <div class="nav-links">
                    <a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a>
                    <!-- <a href="all_assignment.php"><i class="fas fa-tasks"></i> Assignments</a> -->
                    <a href="classes.php"><i class="fas fa-users"></i> Classes</a>
                    <?php if ($role == 'admin'): ?>
                    <a href="admin_dashboard.php"><i class="fas fa-cog"></i> Admin Panel</a>
                    <?php endif; ?>
                    <div class="user-info">
                        <i class="fas fa-user-circle"></i>
                        <span><?php echo htmlspecialchars($full_name); ?> (<?php echo htmlspecialchars($role); ?>)</span>
                    </div>
                    <a href="logout.php" class="btn btn-secondary btn-sm"><i class="fas fa-sign-out-alt"></i> Logout</a>
                </div>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="container">
        <!-- Page Header -->
        <div class="page-header">
            <h1><i class="fas fa-file-upload"></i> Assignment Submissions</h1>
            <div class="page-header-actions">
                <a href="assignment.php?id=<?php echo $assignment_id; ?>" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Back to Assignment
                </a>
                <a href="all_assignment.php" class="btn btn-info">
                    <i class="fas fa-tasks"></i> All Assignments
                </a>
            </div>
        </div>

        <?php if (isset($success_message)): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i>
            <?php echo htmlspecialchars($success_message); ?>
        </div>
        <?php endif; ?>
        
        <?php if (isset($error_message)): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i>
            <?php echo htmlspecialchars($error_message); ?>
        </div>
        <?php endif; ?>

        <!-- Assignment Header -->
        <div class="assignment-header">
            <div class="assignment-title"><?php echo htmlspecialchars($assignment['title'] ?? 'No Assignment Selected'); ?></div>
            <div class="assignment-description"><?php echo htmlspecialchars($assignment['description'] ?? ''); ?></div>
            <div class="assignment-meta">
                <div class="meta-item">
                    <i class="fas fa-chalkboard-teacher"></i>
                    <span>Teacher: <?php echo htmlspecialchars($assignment['teacher_name'] ?? 'Unknown'); ?></span>
                </div>
                <div class="meta-item">
                    <i class="fas fa-users"></i>
                    <span>Class: <?php echo htmlspecialchars($assignment['class_name'] ?? 'N/A'); ?></span>
                </div>
                <div class="meta-item">
                    <i class="fas fa-calendar-alt"></i>
                    <span>Due: <?php echo date('M d, Y', strtotime($assignment['due_date'] ?? 'N/A')); ?></span>
                </div>
                <div class="meta-item">
                    <i class="fas fa-percentage"></i>
                    <span>Max Score: <?php echo htmlspecialchars($max_score); ?></span>
                </div>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card stat-total">
                <div class="stat-icon">
                    <i class="fas fa-paper-plane"></i>
                </div>
                <div class="stat-value"><?php echo $total_submissions; ?></div>
                <div class="stat-label">Total Submissions</div>
            </div>
            
            <div class="stat-card stat-pending">
                <div class="stat-icon">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-value"><?php echo $pending_count; ?></div>
                <div class="stat-label">Pending Grading</div>
            </div>
            
            <div class="stat-card stat-graded">
                <div class="stat-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stat-value"><?php echo $graded_count; ?></div>
                <div class="stat-label">Graded</div>
            </div>
            
            <div class="stat-card stat-average">
                <div class="stat-icon">
                    <i class="fas fa-chart-line"></i>
                </div>
                <div class="stat-value"><?php echo number_format($average_score, 1); ?></div>
                <div class="stat-label">Average Score</div>
            </div>
        </div>

        <!-- Control Bar -->
        <div class="control-bar">
            <form method="GET" action="" class="w-100">
                <input type="hidden" name="id" value="<?php echo $assignment_id; ?>">
                
                <div class="search-box">
                    <i class="fas fa-search search-icon"></i>
                    <input type="text" 
                           name="search" 
                           class="form-control" 
                           placeholder="Search students by name or username..."
                           value="<?php echo htmlspecialchars($search); ?>">
                </div>
                
                <div class="filter-tabs">
                    <a href="?id=<?php echo $assignment_id; ?>&status=all&search=<?php echo urlencode($search); ?>&sort=<?php echo $sort_by; ?>&order=<?php echo $sort_order; ?>"
                       class="filter-tab <?php echo $status_filter == 'all' ? 'active' : ''; ?>">
                        <i class="fas fa-list"></i> All
                        <span class="badge"><?php echo $total_submissions; ?></span>
                    </a>
                    <a href="?id=<?php echo $assignment_id; ?>&status=pending&search=<?php echo urlencode($search); ?>&sort=<?php echo $sort_by; ?>&order=<?php echo $sort_order; ?>"
                       class="filter-tab <?php echo $status_filter == 'pending' ? 'active' : ''; ?>">
                        <i class="fas fa-clock"></i> Pending
                        <span class="badge badge-warning"><?php echo $pending_count; ?></span>
                    </a>
                    <a href="?id=<?php echo $assignment_id; ?>&status=graded&search=<?php echo urlencode($search); ?>&sort=<?php echo $sort_by; ?>&order=<?php echo $sort_order; ?>"
                       class="filter-tab <?php echo $status_filter == 'graded' ? 'active' : ''; ?>">
                        <i class="fas fa-check-circle"></i> Graded
                        <span class="badge badge-success"><?php echo $graded_count; ?></span>
                    </a>
                </div>
                
                <div class="sort-controls">
                    <div class="sort-group">
                        <label for="sort">Sort by:</label>
                        <select name="sort" id="sort" class="form-control" onchange="this.form.submit()">
                            <option value="submitted_at" <?php echo $sort_by == 'submitted_at' ? 'selected' : ''; ?>>Submission Date</option>
                            <option value="student_name" <?php echo $sort_by == 'student_name' ? 'selected' : ''; ?>>Student Name</option>
                            <option value="score" <?php echo $sort_by == 'score' ? 'selected' : ''; ?>>Score</option>
                            <option value="status" <?php echo $sort_by == 'status' ? 'selected' : ''; ?>>Status</option>
                        </select>
                    </div>
                    
                    <div class="sort-group">
                        <label for="order">Order:</label>
                        <select name="order" id="order" class="form-control" onchange="this.form.submit()">
                            <option value="desc" <?php echo $sort_order == 'desc' ? 'selected' : ''; ?>>Descending</option>
                            <option value="asc" <?php echo $sort_order == 'asc' ? 'selected' : ''; ?>>Ascending</option>
                        </select>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-filter"></i> Apply Filters
                    </button>
                    
                    <button type="button" class="btn btn-secondary" onclick="location.href='?id=<?php echo $assignment_id; ?>'">
                        <i class="fas fa-redo"></i> Reset
                    </button>
                </div>
            </form>
            
            <div class="d-flex justify-content-between align-items-center mt-3">
                <div>
                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="toggleBulkActions()">
                        <i class="fas fa-tasks"></i> Bulk Actions
                    </button>
                </div>
                <div class="d-flex gap-1">
                    <button type="button" class="btn btn-success" onclick="downloadAllSubmissions()">
                        <i class="fas fa-download"></i> Download All
                    </button>
                </div>
            </div>
        </div>

        <!-- Bulk Actions -->
        <div id="bulkActions" class="bulk-actions">
            <div class="bulk-header">
                <h3><i class="fas fa-tasks"></i> Bulk Actions</h3>
                <button type="button" class="close-modal" onclick="toggleBulkActions()" style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: #666;">&times;</button>
            </div>
            
            <form method="POST" action="" id="bulkActionForm">
                <input type="hidden" name="bulk_grade" value="1">
                
                <div class="bulk-form">
                    <div>
                        <label for="bulk_score">Score (0-<?php echo $max_score; ?>):</label>
                        <input type="number" 
                               name="bulk_score" 
                               id="bulk_score" 
                               class="form-control" 
                               min="0" 
                               max="<?php echo $max_score; ?>" 
                               required>
                    </div>
                    
                    <div>
                        <label for="bulk_feedback">Feedback:</label>
                        <textarea name="bulk_feedback" id="bulk_feedback" class="form-control" placeholder="Enter feedback for all selected submissions..."></textarea>
                    </div>
                    
                    <div class="d-flex align-items-end gap-2">
                        <button type="button" onclick="gradeSelected()" class="btn btn-success btn-block">
                            <i class="fas fa-check"></i> Grade Selected
                        </button>
                        <button type="button" onclick="deleteSelected()" class="btn btn-danger">
                            <i class="fas fa-trash"></i> Delete
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Submissions Table -->
        <div class="table-container">
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th class="checkbox-cell">
                                <input type="checkbox" id="selectAll" class="bulk-checkbox" onchange="toggleAllCheckboxes(this)">
                            </th>
                            <th>Student</th>
                            <th>Submission</th>
                            <th>Score</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($submissions)): ?>
                        <tr>
                            <td colspan="6" class="text-center">
                                <div class="empty-state">
                                    <i class="fas fa-inbox"></i>
                                    <h3>No Submissions Found</h3>
                                    <p>No students have submitted this assignment yet.</p>
                                </div>
                            </td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($submissions as $submission): 
                            $score_percentage = $max_score > 0 ? ($submission['score'] ?? 0) / $max_score * 100 : 0;
                        ?>
                        <tr id="row-<?php echo $submission['id']; ?>">
                            <td class="checkbox-cell">
                                <input type="checkbox" 
                                       name="submission_ids[]" 
                                       value="<?php echo $submission['id']; ?>" 
                                       class="bulk-checkbox submission-checkbox"
                                       onchange="updateBulkActionButtons()">
                            </td>
                            
                            <td>
                                <div class="student-info">
                                    <div class="student-avatar">
                                        <?php echo strtoupper(substr($submission['student_name'], 0, 1)); ?>
                                    </div>
                                    <div class="student-details">
                                        <h4><?php echo htmlspecialchars($submission['student_name']); ?></h4>
                                        <small><?php echo htmlspecialchars($submission['student_username']); ?></small>
                                    </div>
                                </div>
                            </td>
                            
                            <td>
                                <div class="submission-info">
                                    <?php if ($submission['file_path']): ?>
                                    <a href="<?php echo htmlspecialchars($submission['file_path']); ?>" 
                                       target="_blank" 
                                       class="btn btn-sm btn-primary">
                                        <i class="fas fa-download"></i> Download File
                                    </a>
                                    <?php else: ?>
                                    <span class="text-muted">No file uploaded</span>
                                    <?php endif; ?>
                                    
                                    <div class="submission-time">
                                        <i class="far fa-clock"></i>
                                        Submitted: <?php echo date('M d, Y H:i', strtotime($submission['submitted_at'])); ?>
                                        <?php if ($submission['days_ago'] > 0): ?>
                                        <span class="badge badge-secondary"><?php echo $submission['days_ago']; ?> days ago</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            
                            <td>
                                <div class="score-display">
                                    <span class="score-value">
                                        <?php echo $submission['score'] ?? 'N/A'; ?>
                                        <?php if ($submission['score'] !== null): ?>
                                        <span class="text-muted">/ <?php echo $max_score; ?></span>
                                        <?php endif; ?>
                                    </span>
                                    
                                    <?php if ($submission['score'] !== null): ?>
                                    <div class="score-bar">
                                        <div class="score-fill" style="width: <?php echo min($score_percentage, 100); ?>%"></div>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            
                            <td>
                                <?php if ($submission['status'] == 'pending'): ?>
                                <span class="status-badge status-pending">
                                    <i class="fas fa-clock"></i> Pending
                                </span>
                                <?php else: ?>
                                <span class="status-badge status-graded">
                                    <i class="fas fa-check-circle"></i> Graded
                                </span>
                                <?php endif; ?>
                            </td>
                            
                            <td>
                                <div class="action-buttons">
                                    <?php if ($submission['status'] == 'pending'): ?>
                                    <button type="button" 
                                            class="btn btn-sm btn-success"
                                            onclick="openGradeModal(<?php echo $submission['id']; ?>)">
                                        <i class="fas fa-check"></i> Grade
                                    </button>
                                    <?php else: ?>
                                    <button type="button" 
                                            class="btn btn-sm btn-warning"
                                            onclick="openGradeModal(<?php echo $submission['id']; ?>)">
                                        <i class="fas fa-edit"></i> Edit
                                    </button>
                                    <?php endif; ?>
                                    
                                    <button type="button" 
                                            class="btn btn-sm btn-info"
                                            onclick="viewSubmission(<?php echo $submission['id']; ?>)">
                                        <i class="fas fa-eye"></i> View
                                    </button>
                                    
                                    <button type="button" 
                                            class="btn btn-sm btn-danger"
                                            onclick="confirmDelete(<?php echo $submission['id']; ?>)">
                                        <i class="fas fa-trash"></i> Delete
                                    </button>
                                </div>
                                
                                <?php if ($submission['feedback']): ?>
                                <div class="mt-1">
                                    <small class="text-muted" title="<?php echo htmlspecialchars($submission['feedback']); ?>">
                                        <i class="fas fa-comment"></i> Feedback provided
                                    </small>
                                </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if (!empty($not_submitted)): ?>
        <!-- Not Submitted Section -->
        <div class="not-submitted-section">
            <h3><i class="fas fa-user-clock"></i> Students Who Haven't Submitted</h3>
            <p class="text-muted">The following students in this class haven't submitted the assignment yet:</p>
            
            <div class="not-submitted-list">
                <?php foreach ($not_submitted as $student): ?>
                <div class="not-submitted-item">
                    <div class="student-avatar">
                        <?php echo strtoupper(substr($student['full_name'], 0, 1)); ?>
                    </div>
                    <div>
                        <strong><?php echo htmlspecialchars($student['full_name']); ?></strong><br>
                        <small><?php echo htmlspecialchars($student['username']); ?></small>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </main>

    <!-- Footer -->
    <footer>
        <div class="container">
            <p>&copy; 2025 School Management System. All rights reserved.</p>
            <p><i class="fas fa-envelope"></i> support@schoolmanagement.com | <i class="fas fa-phone"></i> +233 (555) 123-4567</p>
        </div>
    </footer>

    <!-- Grade Modal -->
    <div id="gradeModal" class="modal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); z-index: 1000; justify-content: center; align-items: center;">
        <div class="modal-content" style="background: white; border-radius: 8px; width: 90%; max-width: 500px; max-height: 90vh; overflow-y: auto;">
            <div class="modal-header" style="padding: 20px; border-bottom: 1px solid #dee2e6; display: flex; justify-content: space-between; align-items: center;">
                <h3 style="margin: 0; font-size: 1.2rem;"><i class="fas fa-check-circle"></i> Grade Submission</h3>
                <button type="button" class="close-modal" onclick="closeGradeModal()" style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: #666;">&times;</button>
            </div>
            <form id="gradeForm" method="POST" action="grade_submission.php">
                <div class="modal-body" style="padding: 20px;">
                    <input type="hidden" name="submission_id" id="submission_id">
                    
                    <div class="mb-3">
                        <label for="grade_score">Score (0-<?php echo $max_score; ?>):</label>
                        <input type="number" 
                               name="score" 
                               id="grade_score" 
                               class="form-control" 
                               min="0" 
                               max="<?php echo $max_score; ?>" 
                               required>
                    </div>
                    
                    <div class="mb-3">
                        <label for="grade_feedback">Feedback:</label>
                        <textarea name="feedback" 
                                  id="grade_feedback" 
                                  class="form-control" 
                                  rows="4" 
                                  placeholder="Provide feedback to the student..."></textarea>
                    </div>
                </div>
                <div class="modal-footer" style="padding: 20px; border-top: 1px solid #dee2e6; display: flex; justify-content: flex-end; gap: 12px;">
                    <button type="button" class="btn btn-secondary" onclick="closeGradeModal()">Cancel</button>
                    <button type="submit" class="btn btn-success">Save Grade</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="modal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); z-index: 1000; justify-content: center; align-items: center;">
        <div class="modal-content" style="background: white; border-radius: 8px; width: 90%; max-width: 500px; max-height: 90vh; overflow-y: auto;">
            <div class="modal-header" style="padding: 20px; border-bottom: 1px solid #dee2e6; display: flex; justify-content: space-between; align-items: center;">
                <h3 style="margin: 0; font-size: 1.2rem;"><i class="fas fa-exclamation-triangle"></i> Confirm Deletion</h3>
                <button type="button" class="close-modal" onclick="closeDeleteModal()" style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: #666;">&times;</button>
            </div>
            <div class="modal-body" style="padding: 20px; text-align: center;">
                <div class="confirmation-dialog">
                    <i class="fas fa-trash-alt" style="font-size: 3rem; color: #e74c3c; margin-bottom: 16px;"></i>
                    <h4 style="margin-bottom: 12px; font-size: 1.1rem;">Are you sure you want to delete this submission?</h4>
                    <p style="color: #666;">This action cannot be undone. The submission file (if any) will also be permanently deleted.</p>
                </div>
            </div>
            <div class="modal-footer" style="padding: 20px; border-top: 1px solid #dee2e6; display: flex; justify-content: flex-end; gap: 12px;">
                <button type="button" class="btn btn-secondary" onclick="closeDeleteModal()">Cancel</button>
                <button type="button" class="btn btn-danger" onclick="performDelete()">Delete Submission</button>
            </div>
        </div>
    </div>

    <!-- JavaScript -->
    <script>
        // Global variables
        let currentSubmissionId = null;
        let selectedCount = 0;
        const maxScore = <?php echo $max_score; ?>;

        // Toggle bulk actions panel
        function toggleBulkActions() {
            const bulkActions = document.getElementById('bulkActions');
            bulkActions.classList.toggle('show');
        }

        // Toggle all checkboxes
        function toggleAllCheckboxes(checkbox) {
            const checkboxes = document.querySelectorAll('.submission-checkbox');
            checkboxes.forEach(cb => {
                cb.checked = checkbox.checked;
            });
            updateBulkActionButtons();
        }

        // Update bulk action buttons state
        function updateBulkActionButtons() {
            const checkboxes = document.querySelectorAll('.submission-checkbox:checked');
            selectedCount = checkboxes.length;
            
            const selectAllCheckbox = document.getElementById('selectAll');
            const totalCheckboxes = document.querySelectorAll('.submission-checkbox').length;
            selectAllCheckbox.checked = selectedCount === totalCheckboxes && totalCheckboxes > 0;
            selectAllCheckbox.indeterminate = selectedCount > 0 && selectedCount < totalCheckboxes;
        }

        // Open grade modal for individual submission
        function openGradeModal(submissionId) {
            currentSubmissionId = submissionId;
            document.getElementById('submission_id').value = submissionId;
            
            // Fetch current grade if exists
            fetch(`get_submission_grade.php?id=${submissionId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.score) {
                        document.getElementById('grade_score').value = data.score;
                    }
                    if (data.feedback) {
                        document.getElementById('grade_feedback').value = data.feedback;
                    }
                })
                .catch(error => console.error('Error:', error));
            
            document.getElementById('gradeModal').style.display = 'flex';
        }

        // Close grade modal
        function closeGradeModal() {
            document.getElementById('gradeModal').style.display = 'none';
            document.getElementById('gradeForm').reset();
            currentSubmissionId = null;
        }

        // Grade selected submissions
        function gradeSelected() {
            if (selectedCount === 0) {
                alert('Please select at least one submission to grade.');
                return;
            }

            const score = document.getElementById('bulk_score').value;
            const feedback = document.getElementById('bulk_feedback').value;
            
            if (!score || score < 0 || score > maxScore) {
                alert('Please enter a valid score between 0 and ' + maxScore + '.');
                return;
            }

            if (confirm(`Are you sure you want to grade ${selectedCount} submission(s) with score ${score}?`)) {
                showLoading();
                document.getElementById('bulkActionForm').submit();
            }
        }

        // Delete selected submissions
        function deleteSelected() {
            if (selectedCount === 0) {
                alert('Please select at least one submission to delete.');
                return;
            }

            if (confirm(`Are you sure you want to delete ${selectedCount} submission(s)? This action cannot be undone.`)) {
                showLoading();
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = '';
                
                const checkboxes = document.querySelectorAll('.submission-checkbox:checked');
                checkboxes.forEach(checkbox => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'submission_ids[]';
                    input.value = checkbox.value;
                    form.appendChild(input);
                });
                
                const actionInput = document.createElement('input');
                actionInput.type = 'hidden';
                actionInput.name = 'delete_submissions';
                actionInput.value = '1';
                form.appendChild(actionInput);
                
                document.body.appendChild(form);
                form.submit();
            }
        }

        // Confirm deletion of single submission
        function confirmDelete(submissionId) {
            currentSubmissionId = submissionId;
            document.getElementById('deleteModal').style.display = 'flex';
        }

        // Close delete modal
        function closeDeleteModal() {
            document.getElementById('deleteModal').style.display = 'none';
            currentSubmissionId = null;
        }

        // Perform deletion
        function performDelete() {
            showLoading();
            
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = '';
            
            const idInput = document.createElement('input');
            idInput.type = 'hidden';
            idInput.name = 'submission_ids[]';
            idInput.value = currentSubmissionId;
            form.appendChild(idInput);
            
            const actionInput = document.createElement('input');
            actionInput.type = 'hidden';
            actionInput.name = 'delete_submissions';
            actionInput.value = '1';
            form.appendChild(actionInput);
            
            document.body.appendChild(form);
            form.submit();
        }

        // View submission details
        function viewSubmission(submissionId) {
            window.open(`view_submission.php?id=${submissionId}`, '_blank');
        }

        // Download all submissions as zip
        function downloadAllSubmissions() {
            showLoading();
            window.location.href = `download_submissions.php?assignment_id=<?php echo $assignment_id; ?>`;
        }

        // Show loading overlay
        function showLoading() {
            document.getElementById('loadingOverlay').style.display = 'flex';
        }

        // Hide loading overlay
        function hideLoading() {
            document.getElementById('loadingOverlay').style.display = 'none';
        }

        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            // Auto-hide alerts after 5 seconds
            setTimeout(() => {
                document.querySelectorAll('.alert').forEach(alert => {
                    alert.style.opacity = '0';
                    setTimeout(() => alert.remove(), 300);
                });
            }, 5000);
            
            // Handle form submissions
            document.getElementById('gradeForm').addEventListener('submit', function(e) {
                e.preventDefault();
                showLoading();
                this.submit();
            });
            
            // Close modals when clicking outside
            document.addEventListener('click', function(e) {
                if (e.target.id === 'gradeModal') {
                    closeGradeModal();
                }
                if (e.target.id === 'deleteModal') {
                    closeDeleteModal();
                }
            });
        });

        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Ctrl/Cmd + A to select all
            if ((e.ctrlKey || e.metaKey) && e.key === 'a') {
                e.preventDefault();
                document.getElementById('selectAll').click();
            }
            
            // Escape to close modals
            if (e.key === 'Escape') {
                closeGradeModal();
                closeDeleteModal();
            }
        });
    </script>
</body>
</html>
<?php
// Close database connection
$conn->close();
?>