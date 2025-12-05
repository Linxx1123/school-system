<?php
// grade_assignment.php - Grade all submissions for an assignment
require_once 'db.php';

// Check if user is logged in
require_login();

// Get user info from session
$user_id = get_user_id();
$username = get_username();
$full_name = get_full_name();
$role = get_user_role();

// Check if user has permission to grade assignments
if (!in_array($role, ['teacher', 'admin'])) {
    header("Location: dashboard.php?error=no_permission");
    exit();
}

// Get assignment ID from URL
$assignment_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($assignment_id <= 0) {
    header("Location: all_assignment.php");
    exit();
}

// Fetch assignment details
$assignment = null;
$stmt = $conn->prepare("
    SELECT a.*, 
           u.full_name as teacher_name,
           u.email as teacher_email,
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

// Check if assignment exists
if (!$assignment) {
    header("Location: all_assignment.php?error=not_found");
    exit();
}

// Fetch all submissions for this assignment
$submissions = [];
$stmt = $conn->prepare("
    SELECT s.*, 
           u.full_name as student_name, 
           u.username,
           u.email as student_email
    FROM assignment_submissions s
    JOIN users u ON s.student_id = u.id
    WHERE s.assignment_id = ?
    ORDER BY 
        CASE WHEN s.score IS NULL THEN 0 ELSE 1 END,
        s.submitted_at ASC
");
$stmt->bind_param("i", $assignment_id);
$stmt->execute();
$result = $stmt->get_result();
$submissions = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Handle grading form submission
$success_message = '';
$error_message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['bulk_grade'])) {
        // Handle bulk grading
        $graded_count = 0;
        $errors = [];
        
        foreach ($submissions as $index => $submission) {
            $submission_id = $submission['id'];
            
            // Get score and feedback from POST data
            $score_key = 'score_' . $submission_id;
            $feedback_key = 'feedback_' . $submission_id;
            
            if (isset($_POST[$score_key])) {
                $score = trim($_POST[$score_key]);
                $feedback = isset($_POST[$feedback_key]) ? trim($_POST[$feedback_key]) : '';
                
                // Validate score
                if ($score !== '') {
                    $score = floatval($score);
                    $max_score = isset($assignment['max_score']) ? $assignment['max_score'] : 100;
                    
                    if ($score < 0 || $score > $max_score) {
                        $errors[] = "Score for " . htmlspecialchars($submission['student_name']) . " must be between 0 and $max_score";
                        continue;
                    }
                    
                    // Update submission in database
                    // Check if graded_by column exists
                    $check_column = $conn->query("SHOW COLUMNS FROM assignment_submissions LIKE 'graded_by'");
                    $graded_by_exists = $check_column->num_rows > 0;
                    
                    if ($graded_by_exists) {
                        $update_stmt = $conn->prepare("
                            UPDATE assignment_submissions 
                            SET score = ?, feedback = ?, graded_at = NOW(), graded_by = ?
                            WHERE id = ?
                        ");
                        $update_stmt->bind_param("dsii", $score, $feedback, $user_id, $submission_id);
                    } else {
                        $update_stmt = $conn->prepare("
                            UPDATE assignment_submissions 
                            SET score = ?, feedback = ?, graded_at = NOW()
                            WHERE id = ?
                        ");
                        $update_stmt->bind_param("dsi", $score, $feedback, $submission_id);
                    }
                    
                    if ($update_stmt->execute()) {
                        $graded_count++;
                        // Update local submission data
                        $submissions[$index]['score'] = $score;
                        $submissions[$index]['feedback'] = $feedback;
                    } else {
                        $errors[] = "Failed to grade submission for " . htmlspecialchars($submission['student_name']);
                    }
                    $update_stmt->close();
                }
            }
        }
        
        if ($graded_count > 0) {
            $success_message = "Successfully graded $graded_count submissions.";
        }
        
        if (!empty($errors)) {
            $error_message = implode("<br>", $errors);
        }
        
    } elseif (isset($_POST['save_grade'])) {
        // Handle single grade save
        $submission_id = isset($_POST['submission_id']) ? intval($_POST['submission_id']) : 0;
        $score = isset($_POST['score']) ? floatval($_POST['score']) : null;
        $feedback = isset($_POST['feedback']) ? trim($_POST['feedback']) : '';
        
        if ($submission_id > 0) {
            $max_score = isset($assignment['max_score']) ? $assignment['max_score'] : 100;
            
            if ($score === null || $score < 0 || $score > $max_score) {
                $error_message = "Score must be between 0 and $max_score";
            } else {
                // Check if graded_by column exists
                $check_column = $conn->query("SHOW COLUMNS FROM assignment_submissions LIKE 'graded_by'");
                $graded_by_exists = $check_column->num_rows > 0;
                
                if ($graded_by_exists) {
                    $update_stmt = $conn->prepare("
                        UPDATE assignment_submissions 
                        SET score = ?, feedback = ?, graded_at = NOW(), graded_by = ?
                        WHERE id = ?
                    ");
                    $update_stmt->bind_param("dsii", $score, $feedback, $user_id, $submission_id);
                } else {
                    $update_stmt = $conn->prepare("
                        UPDATE assignment_submissions 
                        SET score = ?, feedback = ?, graded_at = NOW()
                        WHERE id = ?
                    ");
                    $update_stmt->bind_param("dsi", $score, $feedback, $submission_id);
                }
                
                if ($update_stmt->execute()) {
                    $success_message = "Grade saved successfully!";
                    // Update local submission data
                    foreach ($submissions as &$submission) {
                        if ($submission['id'] == $submission_id) {
                            $submission['score'] = $score;
                            $submission['feedback'] = $feedback;
                            break;
                        }
                    }
                } else {
                    $error_message = "Failed to save grade.";
                }
                $update_stmt->close();
            }
        } else {
            $error_message = "Invalid submission ID.";
        }
    }
}

// Calculate statistics
$total_submissions = count($submissions);
$graded_count = 0;
$pending_count = 0;
$total_score = 0;
$min_score = null;
$max_score_value = null;

foreach ($submissions as $submission) {
    if ($submission['score'] !== null) {
        $graded_count++;
        $score = floatval($submission['score']);
        $total_score += $score;
        
        if ($min_score === null || $score < $min_score) {
            $min_score = $score;
        }
        if ($max_score_value === null || $score > $max_score_value) {
            $max_score_value = $score;
        }
    } else {
        $pending_count++;
    }
}

$average_score = $graded_count > 0 ? $total_score / $graded_count : 0;
$max_score = isset($assignment['max_score']) ? $assignment['max_score'] : 100;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Grade Assignment: <?php echo htmlspecialchars($assignment['title']); ?> - School Management System</title>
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
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            flex-wrap: wrap;
            gap: 16px;
        }
        
        .page-header h1 {
            margin: 0;
            color: #2c3e50;
            font-size: 1.8rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .breadcrumb {
            color: #666;
            font-size: 0.95rem;
            margin-bottom: 8px;
        }
        
        .breadcrumb a {
            color: #3498db;
            text-decoration: none;
        }
        
        .breadcrumb a:hover {
            text-decoration: underline;
        }
        
        /* Alerts */
        .alert {
            padding: 16px 20px;
            border-radius: 8px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
            animation: fadeIn 0.5s ease;
        }
        
        .alert-success {
            background: linear-gradient(135deg, #d4edda, #c3e6cb);
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-danger {
            background: linear-gradient(135deg, #f8d7da, #f5c6cb);
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .alert-warning {
            background: linear-gradient(135deg, #fff3cd, #ffeaa7);
            color: #856404;
            border: 1px solid #ffeaa7;
        }
        
        .alert-info {
            background: linear-gradient(135deg, #d1ecf1, #bee5eb);
            color: #0c5460;
            border: 1px solid #bee5eb;
        }
        
        /* Assignment Header */
        .assignment-header {
            background: linear-gradient(135deg, #4361ee, #3a0ca3);
            color: white;
            padding: 24px;
            border-radius: 8px;
            margin-bottom: 24px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }
        
        .assignment-title {
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 12px;
        }
        
        .assignment-meta {
            display: flex;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
            margin-bottom: 16px;
        }
        
        .meta-item {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.95rem;
            opacity: 0.9;
        }
        
        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 16px;
            margin-top: 20px;
        }
        
        .stat-card {
            background: rgba(255, 255, 255, 0.1);
            padding: 20px;
            border-radius: 8px;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            text-align: center;
        }
        
        .stat-card i {
            font-size: 2rem;
            margin-bottom: 12px;
            opacity: 0.9;
        }
        
        .stat-value {
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 4px;
        }
        
        .stat-label {
            font-size: 0.9rem;
            opacity: 0.9;
        }
        
        /* Tabs */
        .tabs {
            display: flex;
            border-bottom: 2px solid #dee2e6;
            margin-bottom: 24px;
            flex-wrap: wrap;
        }
        
        .tab {
            padding: 12px 24px;
            background: none;
            border: none;
            font-size: 1rem;
            font-weight: 500;
            color: #666;
            cursor: pointer;
            transition: all 0.3s ease;
            position: relative;
        }
        
        .tab:hover {
            color: #3498db;
        }
        
        .tab.active {
            color: #3498db;
        }
        
        .tab.active::after {
            content: '';
            position: absolute;
            bottom: -2px;
            left: 0;
            right: 0;
            height: 2px;
            background: #3498db;
        }
        
        /* Tab Content */
        .tab-content {
            display: none;
            animation: fadeIn 0.3s ease;
        }
        
        .tab-content.active {
            display: block;
        }
        
        /* Bulk Grading Form */
        .bulk-grading-form {
            background: white;
            border-radius: 8px;
            padding: 24px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            margin-bottom: 24px;
        }
        
        .form-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            flex-wrap: wrap;
            gap: 16px;
        }
        
        .form-title {
            color: #2c3e50;
            font-size: 1.3rem;
            margin: 0;
        }
        
        /* Grading Table */
        .grading-table {
            width: 100%;
            border-collapse: collapse;
            background: white;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            margin-bottom: 24px;
        }
        
        .grading-table th {
            background: linear-gradient(135deg, #3498db, #2980b9);
            color: white;
            font-weight: 600;
            text-align: left;
            padding: 16px;
            font-size: 0.95rem;
        }
        
        .grading-table td {
            padding: 16px;
            border-bottom: 1px solid #dee2e6;
            vertical-align: top;
        }
        
        .grading-table tr:last-child td {
            border-bottom: none;
        }
        
        .grading-table tr:hover {
            background-color: #f8f9fa;
        }
        
        /* Student Info */
        .student-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .student-avatar {
            width: 40px;
            height: 40px;
            background: linear-gradient(135deg, #3498db, #2980b9);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            flex-shrink: 0;
        }
        
        .student-details h4 {
            margin: 0;
            color: #2c3e50;
            font-size: 1rem;
        }
        
        .student-email {
            font-size: 0.85rem;
            color: #666;
            margin-top: 2px;
        }
        
        /* Submission Time */
        .submission-time {
            font-size: 0.85rem;
            color: #666;
        }
        
        /* Grade Inputs */
        .grade-inputs {
            display: flex;
            gap: 12px;
        }
        
        .score-input {
            width: 100px;
        }
        
        .feedback-input {
            flex: 1;
        }
        
        .form-control {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #dee2e6;
            border-radius: 6px;
            font-size: 0.95rem;
            transition: all 0.3s ease;
            font-family: inherit;
        }
        
        .form-control:focus {
            outline: none;
            border-color: #3498db;
            box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.1);
        }
        
        .form-control-sm {
            padding: 8px 10px;
            font-size: 0.9rem;
        }
        
        .form-label {
            display: block;
            margin-bottom: 6px;
            font-weight: 500;
            color: #2c3e50;
            font-size: 0.9rem;
        }
        
        /* Score Display */
        .score-display {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .score-value {
            font-size: 1.1rem;
            font-weight: 700;
            color: #2c3e50;
        }
        
        .score-max {
            color: #666;
            font-size: 0.9rem;
        }
        
        /* Badge */
        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 0.85rem;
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
        
        .badge-danger {
            background-color: #f8d7da;
            color: #721c24;
        }
        
        .badge-info {
            background-color: #d1ecf1;
            color: #0c5460;
        }
        
        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        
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
        
        .btn-sm {
            padding: 6px 12px;
            font-size: 0.85rem;
        }
        
        .btn-block {
            width: 100%;
            display: flex;
        }
        
        .btn-group {
            display: flex;
            gap: 8px;
            margin-top: 24px;
        }
        
        /* Feedback Display */
        .feedback-display {
            max-width: 300px;
        }
        
        .feedback-text {
            font-size: 0.9rem;
            color: #555;
            line-height: 1.4;
            max-height: 100px;
            overflow-y: auto;
            padding: 8px;
            background: #f8f9fa;
            border-radius: 4px;
            border-left: 3px solid #3498db;
        }
        
        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #666;
        }
        
        .empty-state i {
            font-size: 4rem;
            color: #dee2e6;
            margin-bottom: 20px;
        }
        
        .empty-state h3 {
            font-size: 1.5rem;
            margin-bottom: 12px;
            color: #495057;
        }
        
        .empty-state p {
            font-size: 1rem;
            margin-bottom: 24px;
        }
        
        /* Grade Distribution */
        .grade-distribution {
            background: white;
            border-radius: 8px;
            padding: 24px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            margin-bottom: 24px;
        }
        
        .distribution-chart {
            height: 200px;
            margin-top: 20px;
            position: relative;
        }
        
        .chart-bar {
            position: absolute;
            bottom: 0;
            background: linear-gradient(to top, #3498db, #2980b9);
            border-radius: 4px 4px 0 0;
            transition: all 0.3s ease;
        }
        
        .chart-bar:hover {
            background: linear-gradient(to top, #2980b9, #2573a7);
        }
        
        .chart-label {
            position: absolute;
            bottom: -25px;
            left: 0;
            right: 0;
            text-align: center;
            font-size: 0.8rem;
            color: #666;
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
        
        /* ===== UTILITY CLASSES ===== */
        .d-flex { display: flex; }
        .d-grid { display: grid; }
        .d-block { display: block; }
        .d-none { display: none; }
        .align-items-center { align-items: center; }
        .justify-content-between { justify-content: space-between; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .gap-1 { gap: 8px; }
        .gap-2 { gap: 16px; }
        .gap-3 { gap: 24px; }
        .mt-1 { margin-top: 8px; }
        .mt-2 { margin-top: 16px; }
        .mt-3 { margin-top: 24px; }
        .mt-4 { margin-top: 32px; }
        .mb-1 { margin-bottom: 8px; }
        .mb-2 { margin-bottom: 16px; }
        .mb-3 { margin-bottom: 24px; }
        .ml-2 { margin-left: 16px; }
        .mr-2 { margin-right: 16px; }
        .flex-wrap { flex-wrap: wrap; }
        .w-100 { width: 100%; }
        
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
            
            .page-header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .assignment-header {
                padding: 16px;
            }
            
            .assignment-title {
                font-size: 1.5rem;
            }
            
            .assignment-meta {
                flex-direction: column;
                align-items: flex-start;
                gap: 8px;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .tabs {
                overflow-x: auto;
                flex-wrap: nowrap;
                -webkit-overflow-scrolling: touch;
            }
            
            .tab {
                padding: 10px 16px;
                font-size: 0.9rem;
                white-space: nowrap;
            }
            
            .grading-table {
                display: block;
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
            }
            
            .grading-table th,
            .grading-table td {
                min-width: 120px;
            }
            
            .grade-inputs {
                flex-direction: column;
                gap: 8px;
            }
            
            .score-input {
                width: 100%;
            }
            
            .form-header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .bulk-grading-form,
            .grade-distribution {
                padding: 16px;
            }
        }
        
        /* Tablet (768px - 992px) */
        @media (min-width: 768px) and (max-width: 992px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .grading-table {
                display: block;
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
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
        }
        
        /* Large Desktop (min-width: 1200px) */
        @media (min-width: 1200px) {
            .container {
                max-width: 1400px;
            }
        }
        
        /* Animations */
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .fade-in {
            animation: fadeIn 0.5s ease;
        }
        
        /* Print Styles */
        @media print {
            header, footer, .btn, .tabs, .form-header {
                display: none !important;
            }
            
            body {
                background: white;
                font-size: 12pt;
            }
            
            .grading-table {
                box-shadow: none;
                border: 1px solid #dee2e6;
            }
            
            .grading-table th {
                background: #f8f9fa !important;
                color: #333 !important;
                border-bottom: 2px solid #dee2e6;
            }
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
                <a href="all_assignment.php">
                    <i class="fas fa-tasks"></i> All Assignments
                </a>
                <!-- <a href="assignment.php?id=<?php echo $assignment_id; ?>">
                    <i class="fas fa-eye"></i> View Assignment
                </a> -->
                <?php if ($role == 'admin'): ?>
                    <a href="admin_dashboard.php">
                        <i class="fas fa-cogs"></i> Admin
                    </a>
                <?php endif; ?>
                <a href="logout.php" onclick="return confirm('Are you sure you want to logout?')">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </nav>
        </div>
    </header>

    <main>
        <!-- <div class="container">
            
            <div class="breadcrumb">
                <a href="dashboard.php">Dashboard</a> &gt; 
                <a href="all_assignment.php">Assignments</a> &gt; 
                <a href="assignment.php?id=<?php echo $assignment_id; ?>"><?php echo htmlspecialchars($assignment['title']); ?></a> &gt; 
                <span>Grade Submissions</span>
            </div> -->
            
            <!-- Page Header -->
            <div class="page-header">
                <h1> Grade Assignment</h1>
                <div class="d-flex gap-2">
                    <a href="assignment.php?id=<?php echo $assignment_id; ?>" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i> Back to Assignment
                    </a>
                    <button onclick="window.print()" class="btn btn-info">
                        <i class="fas fa-print"></i> Print Grades
                    </button>
                </div>
            </div>
            
            <!-- Success/Error Messages -->
            <?php if ($success_message): ?>
                <div class="alert alert-success fade-in">
                    <i class="fas fa-check-circle"></i> <?php echo $success_message; ?>
                </div>
            <?php endif; ?>
            
            <?php if ($error_message): ?>
                <div class="alert alert-danger fade-in">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $error_message; ?>
                </div>
            <?php endif; ?>
            
            <!-- Assignment Header -->
            <div class="assignment-header fade-in">
                <h1 class="assignment-title"><?php echo htmlspecialchars($assignment['title']); ?></h1>
                
                <div class="assignment-meta">
                    <div class="meta-item">
                        <i class="fas fa-chalkboard-teacher"></i>
                        <span>Teacher: <?php echo htmlspecialchars($assignment['teacher_name']); ?></span>
                    </div>
                    <div class="meta-item">
                        <i class="fas fa-calendar-day"></i>
                        <span>Due: <?php echo date('M j, Y', strtotime($assignment['due_date'])); ?></span>
                    </div>
                    <div class="meta-item">
                        <i class="fas fa-chart-bar"></i>
                        <span>Max Score: <?php echo $max_score; ?> points</span>
                    </div>
                    <?php if (isset($assignment['class_name']) && $assignment['class_name']): ?>
                    <div class="meta-item">
                        <i class="fas fa-school"></i>
                        <span>Class: <?php echo htmlspecialchars($assignment['class_name']); ?></span>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div class="stats-grid">
                    <div class="stat-card">
                        <i class="fas fa-users"></i>
                        <div class="stat-value"><?php echo $total_submissions; ?></div>
                        <div class="stat-label">Total Submissions</div>
                    </div>
                    
                    <div class="stat-card">
                        <i class="fas fa-check-circle"></i>
                        <div class="stat-value"><?php echo $graded_count; ?></div>
                        <div class="stat-label">Graded</div>
                    </div>
                    
                    <div class="stat-card">
                        <i class="fas fa-clock"></i>
                        <div class="stat-value"><?php echo $pending_count; ?></div>
                        <div class="stat-label">Pending</div>
                    </div>
                    
                    <div class="stat-card">
                        <i class="fas fa-percentage"></i>
                        <div class="stat-value"><?php echo number_format($average_score, 1); ?></div>
                        <div class="stat-label">Average Score</div>
                    </div>
                </div>
            </div>
            
            <!-- Tabs -->
            <div class="tabs">
                <button class="tab active" data-tab="grading-tab">
                    <i class="fas fa-edit"></i> Grading
                </button>
                <button class="tab" data-tab="statistics-tab">
                    <i class="fas fa-chart-bar"></i> Statistics
                </button>
                <button class="tab" data-tab="distribution-tab">
                    <i class="fas fa-chart-pie"></i> Distribution
                </button>
            </div>
            
            <!-- Grading Tab -->
            <div id="grading-tab" class="tab-content active">
                <?php if ($total_submissions > 0): ?>
                    <!-- Bulk Grading Form -->
                    <div class="bulk-grading-form fade-in">
                        <div class="form-header">
                            <h2 class="form-title">
                                <i class="fas fa-bullhorn"></i> Bulk Grading
                            </h2>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-secondary btn-sm" onclick="fillAllWithAverage()">
                                    <i class="fas fa-calculator"></i> Fill with Average
                                </button>
                                <button type="button" class="btn btn-info btn-sm" onclick="clearAllGrades()">
                                    <i class="fas fa-eraser"></i> Clear All
                                </button>
                            </div>
                        </div>
                        
                        <form method="POST" id="bulkGradingForm">
                            <div class="table-responsive">
                                <table class="grading-table">
                                    <thead>
                                        <tr>
                                            <th>Student</th>
                                            <th>Submitted</th>
                                            <th>Score (0-<?php echo $max_score; ?>)</th>
                                            <th>Feedback</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($submissions as $submission): ?>
                                            <tr>
                                                <td>
                                                    <div class="student-info">
                                                        <div class="student-avatar">
                                                            <?php echo strtoupper(substr($submission['student_name'], 0, 1)); ?>
                                                        </div>
                                                        <div class="student-details">
                                                            <h4><?php echo htmlspecialchars($submission['student_name']); ?></h4>
                                                            <div class="student-email">
                                                                <?php echo htmlspecialchars($submission['student_email']); ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="submission-time">
                                                        <?php echo date('M j, g:i A', strtotime($submission['submitted_at'])); ?>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="grade-inputs">
                                                        <div class="score-input">
                                                            <input type="number" 
                                                                   name="score_<?php echo $submission['id']; ?>" 
                                                                   class="form-control form-control-sm"
                                                                   value="<?php echo $submission['score'] !== null ? $submission['score'] : ''; ?>"
                                                                   min="0" 
                                                                   max="<?php echo $max_score; ?>" 
                                                                   step="0.5"
                                                                   placeholder="Score">
                                                        </div>
                                                        <div class="score-max">/ <?php echo $max_score; ?></div>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="feedback-input">
                                                        <textarea name="feedback_<?php echo $submission['id']; ?>" 
                                                                  class="form-control form-control-sm" 
                                                                  rows="2"
                                                                  placeholder="Add feedback..."><?php echo htmlspecialchars($submission['feedback'] ?? ''); ?></textarea>
                                                    </div>
                                                </td>
                                                <td>
                                                    <?php if ($submission['score'] !== null): ?>
                                                        <span class="badge badge-success">
                                                            <i class="fas fa-check"></i> Graded
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="badge badge-warning">
                                                            <i class="fas fa-clock"></i> Pending
                                                        </span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="action-buttons">
                                                        <?php if (isset($submission['file_path']) && $submission['file_path'] && file_exists($submission['file_path'])): ?>
                                                            <a href="<?php echo $submission['file_path']; ?>" 
                                                               class="btn btn-primary btn-sm" 
                                                               target="_blank"
                                                               title="View Submission">
                                                                <i class="fas fa-eye"></i>
                                                            </a>
                                                        <?php endif; ?>
                                                        <button type="button" 
                                                                class="btn btn-info btn-sm" 
                                                                onclick="viewDetails(<?php echo $submission['id']; ?>)"
                                                                title="View Details">
                                                            <i class="fas fa-info-circle"></i>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <div class="btn-group">
                                <button type="submit" name="bulk_grade" class="btn btn-success">
                                    <i class="fas fa-save"></i> Save All Grades
                                </button>
                                <button type="reset" class="btn btn-secondary">
                                    <i class="fas fa-redo"></i> Reset Changes
                                </button>
                            </div>
                        </form>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-inbox"></i>
                        <h3>No Submissions Yet</h3>
                        <p>There are no submissions to grade for this assignment.</p>
                        <a href="assignment.php?id=<?php echo $assignment_id; ?>" class="btn btn-primary">
                            <i class="fas fa-arrow-left"></i> Back to Assignment
                        </a>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Statistics Tab -->
            <div id="statistics-tab" class="tab-content">
                <div class="bulk-grading-form fade-in">
                    <h2 class="form-title">
                        <i class="fas fa-chart-bar"></i> Grading Statistics
                    </h2>
                    
                    <div class="stats-grid mb-4">
                        <div class="stat-card" style="background: linear-gradient(135deg, #27ae60, #219653);">
                            <i class="fas fa-percentage"></i>
                            <div class="stat-value"><?php echo $graded_count > 0 ? round(($graded_count / $total_submissions) * 100) : 0; ?>%</div>
                            <div class="stat-label">Completion Rate</div>
                        </div>
                        
                        <div class="stat-card" style="background: linear-gradient(135deg, #3498db, #2980b9);">
                            <i class="fas fa-chart-line"></i>
                            <div class="stat-value"><?php echo number_format($average_score, 1); ?></div>
                            <div class="stat-label">Average Score</div>
                        </div>
                        
                        <div class="stat-card" style="background: linear-gradient(135deg, #f39c12, #e67e22);">
                            <i class="fas fa-trophy"></i>
                            <div class="stat-value"><?php echo $max_score_value !== null ? $max_score_value : 'N/A'; ?></div>
                            <div class="stat-label">Highest Score</div>
                        </div>
                        
                        <div class="stat-card" style="background: linear-gradient(135deg, #9b59b6, #8e44ad);">
                            <i class="fas fa-chart-area"></i>
                            <div class="stat-value"><?php echo $min_score !== null ? $min_score : 'N/A'; ?></div>
                            <div class="stat-label">Lowest Score</div>
                        </div>
                    </div>
                    
                    <?php if ($graded_count > 0): ?>
                        <h3 class="form-title mt-4">
                            <i class="fas fa-list-ol"></i> Score Breakdown
                        </h3>
                        
                        <div class="table-responsive">
                            <table class="grading-table">
                                <thead>
                                    <tr>
                                        <th>Grade Range</th>
                                        <th>Number of Students</th>
                                        <th>Percentage</th>
                                        <th>Distribution</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $ranges = [
                                        ['A', 90, 100],
                                        ['B', 80, 89],
                                        ['C', 70, 79],
                                        ['D', 60, 69],
                                        ['F', 0, 59]
                                    ];
                                    
                                    foreach ($ranges as $range):
                                        list($grade, $min, $max) = $range;
                                        $count = 0;
                                        foreach ($submissions as $submission):
                                            if ($submission['score'] !== null):
                                                $percentage = ($submission['score'] / $max_score) * 100;
                                                if ($percentage >= $min && $percentage <= $max):
                                                    $count++;
                                                endif;
                                            endif;
                                        endforeach;
                                        $percentage = $graded_count > 0 ? ($count / $graded_count) * 100 : 0;
                                    ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo $grade; ?></strong>
                                            <div class="submission-time">
                                                (<?php echo $min; ?>% - <?php echo $max; ?>%)
                                            </div>
                                        </td>
                                        <td>
                                            <div class="score-value"><?php echo $count; ?></div>
                                        </td>
                                        <td>
                                            <div class="score-value"><?php echo number_format($percentage, 1); ?>%</div>
                                        </td>
                                        <td>
                                            <div style="width: 100%; background: #dee2e6; border-radius: 4px; height: 20px;">
                                                <div style="width: <?php echo $percentage; ?>%; background: linear-gradient(135deg, #3498db, #2980b9); height: 100%; border-radius: 4px;"></div>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle"></i> No grades have been assigned yet. Start grading to see statistics.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Distribution Tab -->
            <div id="distribution-tab" class="tab-content">
                <div class="grade-distribution fade-in">
                    <h2 class="form-title">
                        <i class="fas fa-chart-pie"></i> Score Distribution
                    </h2>
                    
                    <?php if ($graded_count > 0): ?>
                        <div class="distribution-chart" id="distributionChart">
                            <!-- Chart will be generated by JavaScript -->
                        </div>
                        
                        <div class="mt-4">
                            <h4>Grade Summary</h4>
                            <p>Total Graded: <?php echo $graded_count; ?> out of <?php echo $total_submissions; ?> submissions</p>
                            <p>Grading Progress: <?php echo round(($graded_count / $total_submissions) * 100); ?>% complete</p>
                        </div>
                    <?php else: ?>
                        <div class="empty-state" style="padding: 40px 20px;">
                            <i class="fas fa-chart-pie" style="font-size: 3rem;"></i>
                            <h4>No Data Available</h4>
                            <p>Grade some submissions to see the distribution chart.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
    
    <footer>
        <div class="container">
            <p><i class="fas fa-copyright"></i> <?php echo date('Y'); ?> School Management System</p>
            <p><i class="fas fa-envelope"></i> support@schoolsystem.edu</p>
            <p><i class="fas fa-phone"></i> (123) 456-7890</p>
        </div>
    </footer>
    
    <script>
        // Tab switching functionality
        document.addEventListener('DOMContentLoaded', function() {
            const tabs = document.querySelectorAll('.tab');
            const tabContents = document.querySelectorAll('.tab-content');
            
            tabs.forEach(tab => {
                tab.addEventListener('click', function() {
                    const tabId = this.getAttribute('data-tab');
                    
                    // Remove active class from all tabs and contents
                    tabs.forEach(t => t.classList.remove('active'));
                    tabContents.forEach(content => content.classList.remove('active'));
                    
                    // Add active class to clicked tab and corresponding content
                    this.classList.add('active');
                    document.getElementById(tabId).classList.add('active');
                    
                    // If distribution tab is selected, generate chart
                    if (tabId === 'distribution-tab') {
                        generateDistributionChart();
                    }
                });
            });
            
            // Generate initial distribution chart if on that tab
            if (document.getElementById('distribution-tab').classList.contains('active')) {
                generateDistributionChart();
            }
            
            // Form validation
            const form = document.getElementById('bulkGradingForm');
            if (form) {
                form.addEventListener('submit', function(e) {
                    const scoreInputs = this.querySelectorAll('input[type="number"]');
                    let hasError = false;
                    
                    scoreInputs.forEach(input => {
                        const value = parseFloat(input.value);
                        const max = parseFloat(input.max);
                        
                        if (input.value && !isNaN(value)) {
                            if (value < 0 || value > max) {
                                input.style.borderColor = '#e74c3c';
                                hasError = true;
                            } else {
                                input.style.borderColor = '';
                            }
                        }
                    });
                    
                    if (hasError) {
                        e.preventDefault();
                        alert('Please ensure all scores are between 0 and ' + <?php echo $max_score; ?>);
                    }
                });
            }
            
            // Auto-save on input change (optional)
            const inputs = document.querySelectorAll('.form-control');
            inputs.forEach(input => {
                input.addEventListener('change', function() {
                    // You could add auto-save functionality here
                    // For now, just add a visual indicator
                    this.style.boxShadow = '0 0 0 3px rgba(52, 152, 219, 0.3)';
                    setTimeout(() => {
                        this.style.boxShadow = '';
                    }, 1000);
                });
            });
        });
        
        // Helper functions
        function fillAllWithAverage() {
            const average = <?php echo $average_score; ?>;
            const scoreInputs = document.querySelectorAll('input[type="number"]');
            
            scoreInputs.forEach(input => {
                if (!input.value) {
                    input.value = average.toFixed(1);
                }
            });
        }
        
        function clearAllGrades() {
            if (confirm('Are you sure you want to clear all grade inputs?')) {
                const scoreInputs = document.querySelectorAll('input[type="number"]');
                const feedbackInputs = document.querySelectorAll('textarea');
                
                scoreInputs.forEach(input => input.value = '');
                feedbackInputs.forEach(textarea => textarea.value = '');
            }
        }
        
        function viewDetails(submissionId) {
            // This could open a modal with detailed submission information
            // For now, redirect to the grade_submission page
            window.location.href = 'grade_submission.php?id=' + submissionId;
        }
        
        function generateDistributionChart() {
            const chartContainer = document.getElementById('distributionChart');
            if (!chartContainer) return;
            
            const scores = [
                <?php 
                foreach ($submissions as $submission):
                    if ($submission['score'] !== null):
                        echo ($submission['score'] / $max_score * 100) . ',';
                    endif;
                endforeach;
                ?>
            ];
            
            if (scores.length === 0) return;
            
            // Create grade ranges
            const ranges = [
                { label: 'A (90-100)', min: 90, max: 100, color: '#27ae60' },
                { label: 'B (80-89)', min: 80, max: 89, color: '#3498db' },
                { label: 'C (70-79)', min: 70, max: 79, color: '#f39c12' },
                { label: 'D (60-69)', min: 60, max: 69, color: '#e67e22' },
                { label: 'F (0-59)', min: 0, max: 59, color: '#e74c3c' }
            ];
            
            // Count scores in each range
            const counts = ranges.map(range => {
                return scores.filter(score => score >= range.min && score <= range.max).length;
            });
            
            const total = counts.reduce((a, b) => a + b, 0);
            const maxCount = Math.max(...counts);
            
            // Clear chart container
            chartContainer.innerHTML = '';
            
            // Create bars
            const barWidth = 80;
            const spacing = 20;
            const containerWidth = ranges.length * (barWidth + spacing);
            
            chartContainer.style.width = containerWidth + 'px';
            
            ranges.forEach((range, index) => {
                const count = counts[index];
                const percentage = total > 0 ? (count / total) * 100 : 0;
                const barHeight = maxCount > 0 ? (count / maxCount) * 150 : 0;
                
                const bar = document.createElement('div');
                bar.className = 'chart-bar';
                bar.style.left = (index * (barWidth + spacing)) + 'px';
                bar.style.width = barWidth + 'px';
                bar.style.height = barHeight + 'px';
                bar.style.background = `linear-gradient(to top, ${range.color}, ${range.color}99)`;
                bar.title = `${range.label}: ${count} students (${percentage.toFixed(1)}%)`;
                
                const label = document.createElement('div');
                label.className = 'chart-label';
                label.style.left = (index * (barWidth + spacing)) + 'px';
                label.style.width = barWidth + 'px';
                label.textContent = range.label.split(' ')[0];
                
                chartContainer.appendChild(bar);
                chartContainer.appendChild(label);
            });
        }
        
        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Ctrl + S to save
            if ((e.ctrlKey || e.metaKey) && e.key === 's') {
                e.preventDefault();
                document.querySelector('button[name="bulk_grade"]').click();
            }
            
            // Escape to clear form
            if (e.key === 'Escape') {
                if (confirm('Clear all unsaved changes?')) {
                    document.querySelector('button[type="reset"]').click();
                }
            }
        });
        
        // Auto-focus first empty score input
        window.addEventListener('load', function() {
            const firstEmptyInput = document.querySelector('input[type="number"]:not([value])');
            if (firstEmptyInput) {
                firstEmptyInput.focus();
            }
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>