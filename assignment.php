<?php
// assignment.php - View assignment details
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
           c.class_name,
           c.id as class_id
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

// Check if assignment is active (for students) - with proper isset check
$is_active = isset($assignment['is_active']) ? (bool)$assignment['is_active'] : true;
if ($role == 'student' && !$is_active) {
    header("Location: all_assignment.php?error=inactive");
    exit();
}

// Check if student is in the class (if assignment is class-specific)
if ($role == 'student' && isset($assignment['class_id']) && $assignment['class_id']) {
    $class_check = $conn->prepare("
        SELECT 1 FROM students 
        WHERE user_id = ? AND class_id = ?
    ");
    $class_check->bind_param("ii", $user_id, $assignment['class_id']);
    $class_check->execute();
    $class_result = $class_check->get_result();
    if ($class_result->num_rows == 0) {
        header("Location: all_assignment.php?error=no_permission");
        exit();
    }
    $class_check->close();
}

// Get user's submission (if any)
$user_submission = null;
$submission_stmt = $conn->prepare("
    SELECT * FROM assignment_submissions 
    WHERE assignment_id = ? AND student_id = ?
    LIMIT 1
");
$submission_stmt->bind_param("ii", $assignment_id, $user_id);
$submission_stmt->execute();
$submission_result = $submission_stmt->get_result();
$user_submission = $submission_result->fetch_assoc();
$submission_stmt->close();

// Store the submission statement separately for potential reuse
$submission_stmt_for_refresh = null;

// Get submission stats
$stats_stmt = $conn->prepare("
    SELECT 
        COUNT(*) as total,
        COUNT(CASE WHEN score IS NOT NULL THEN 1 END) as graded,
        COUNT(CASE WHEN score IS NULL THEN 1 END) as pending,
        AVG(score) as avg_score
    FROM assignment_submissions 
    WHERE assignment_id = ?
");
$stats_stmt->bind_param("i", $assignment_id);
$stats_stmt->execute();
$stats_result = $stats_stmt->get_result();
$stats = $stats_result->fetch_assoc();
$stats_stmt->close();

// Get recent submissions (for teachers/admins)
$recent_submissions = [];
if (in_array($role, ['teacher', 'admin'])) {
    $recent_stmt = $conn->prepare("
        SELECT s.*, u.full_name as student_name, u.username
        FROM assignment_submissions s
        JOIN users u ON s.student_id = u.id
        WHERE s.assignment_id = ?
        ORDER BY s.submitted_at DESC
        LIMIT 5
    ");
    $recent_stmt->bind_param("i", $assignment_id);
    $recent_stmt->execute();
    $recent_result = $recent_stmt->get_result();
    $recent_submissions = $recent_result->fetch_all(MYSQLI_ASSOC);
    $recent_stmt->close();
}

// Handle file upload (for students)
$upload_message = '';
$upload_error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $role == 'student') {
    if (isset($_POST['submit_assignment'])) {
        // Check if assignment is still active - with proper isset check
        if (!$is_active) {
            $upload_error = "This assignment is no longer accepting submissions.";
        } elseif (strtotime($assignment['due_date']) < time()) {
            $upload_error = "The due date for this assignment has passed.";
        } elseif ($user_submission) {
            $upload_error = "You have already submitted this assignment.";
        } else {
            // Handle file upload
            if (isset($_FILES['submission_file']) && $_FILES['submission_file']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['submission_file'];
                $max_file_size = 10 * 1024 * 1024; // 10MB
                $allowed_types = [
                    'pdf' => 'application/pdf',
                    'doc' => 'application/msword',
                    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'txt' => 'text/plain',
                    'zip' => 'application/zip',
                    'rar' => 'application/x-rar-compressed'
                ];
                
                // Validate file
                $file_ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                $file_type = mime_content_type($file['tmp_name']);
                
                if ($file['size'] > $max_file_size) {
                    $upload_error = "File size must be less than 10MB.";
                } elseif (!in_array($file_ext, array_keys($allowed_types))) {
                    $upload_error = "Only PDF, Word, text, and archive files are allowed.";
                } elseif (!in_array($file_type, array_values($allowed_types))) {
                    $upload_error = "Invalid file type.";
                } else {
                    // Create upload directory if it doesn't exist
                    $upload_dir = "uploads/assignments/$assignment_id/";
                    if (!file_exists($upload_dir)) {
                        mkdir($upload_dir, 0777, true);
                    }
                    
                    // Generate unique filename
                    $filename = uniqid() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $file['name']);
                    $filepath = $upload_dir . $filename;
                    
                    if (move_uploaded_file($file['tmp_name'], $filepath)) {
                        // Save to database
                        $insert_stmt = $conn->prepare("
                            INSERT INTO assignment_submissions 
                            (assignment_id, student_id, file_path, submitted_at) 
                            VALUES (?, ?, ?, NOW())
                        ");
                        $insert_stmt->bind_param("iis", $assignment_id, $user_id, $filepath);
                        
                        if ($insert_stmt->execute()) {
                            $upload_message = "Assignment submitted successfully!";
                            // Refresh user submission - create a new statement
                            $refresh_stmt = $conn->prepare("
                                SELECT * FROM assignment_submissions 
                                WHERE assignment_id = ? AND student_id = ?
                                LIMIT 1
                            ");
                            $refresh_stmt->bind_param("ii", $assignment_id, $user_id);
                            $refresh_stmt->execute();
                            $refresh_result = $refresh_stmt->get_result();
                            $user_submission = $refresh_result->fetch_assoc();
                            $refresh_stmt->close();
                        } else {
                            $upload_error = "Failed to save submission to database.";
                            // Delete uploaded file
                            unlink($filepath);
                        }
                        $insert_stmt->close();
                    } else {
                        $upload_error = "Failed to upload file.";
                    }
                }
            } else {
                $upload_error = "Please select a file to upload.";
            }
        }
    }
}

// Handle submission deletion (for students)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_submission']) && $user_submission) {
    // Delete file
    if (isset($user_submission['file_path']) && $user_submission['file_path'] && file_exists($user_submission['file_path'])) {
        unlink($user_submission['file_path']);
    }
    
    // Delete from database
    $delete_stmt = $conn->prepare("DELETE FROM assignment_submissions WHERE id = ?");
    $delete_stmt->bind_param("i", $user_submission['id']);
    $delete_stmt->execute();
    $delete_stmt->close();
    
    $upload_message = "Submission deleted successfully!";
    $user_submission = null;
}

// Get days left until due date
$due_date = new DateTime($assignment['due_date']);
$current_date = new DateTime();
$interval = $current_date->diff($due_date);
$days_left = $interval->invert ? 0 : $interval->days;
$is_overdue = $current_date > $due_date;

// Don't close connection yet - we still need it for the HTML
// $conn->close(); will be at the end of the file
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($assignment['title']); ?> - School Management System</title>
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
        
        /* Alerts */
        .alert {
            padding: 16px 20px;
            border-radius: 8px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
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
        
        .assignment-teacher {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 20px;
            font-size: 1rem;
            opacity: 0.9;
        }
        
        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-top: 20px;
        }
        
        .stat-card {
            background: rgba(255, 255, 255, 0.1);
            padding: 20px;
            border-radius: 8px;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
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
        
        /* Row Layout */
        .row {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 24px;
        }
        
        /* Assignment Content */
        .assignment-content {
            background: white;
            border-radius: 8px;
            padding: 24px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }
        
        .section-title {
            color: #2c3e50;
            font-size: 1.3rem;
            margin-bottom: 16px;
            padding-bottom: 8px;
            border-bottom: 2px solid #3498db;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .description-box {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 24px;
            border-left: 4px solid #3498db;
        }
        
        /* Requirements */
        .requirements {
            margin-bottom: 24px;
        }
        
        .requirement-item {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            margin-bottom: 12px;
            padding: 12px;
            background: #f8f9fa;
            border-radius: 6px;
        }
        
        .requirement-item i {
            color: #3498db;
            margin-top: 2px;
        }
        
        /* Submission Section */
        .submission-section {
            background: white;
            border-radius: 8px;
            padding: 24px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            margin-top: 24px;
        }
        
        .submission-status {
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 24px;
        }
        
        .status-submitted {
            background: linear-gradient(135deg, #d4edda, #c3e6cb);
            border: 1px solid #c3e6cb;
        }
        
        .status-pending {
            background: linear-gradient(135deg, #fff3cd, #ffeaa7);
            border: 1px solid #ffeaa7;
        }
        
        .status-overdue {
            background: linear-gradient(135deg, #f8d7da, #f5c6cb);
            border: 1px solid #f5c6cb;
        }
        
        .status-header {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 12px;
        }
        
        .status-title {
            font-weight: 600;
            font-size: 1.1rem;
        }
        
        .status-details {
            margin-top: 12px;
        }
        
        /* Submission Form */
        .submission-form {
            margin-top: 24px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #2c3e50;
            font-size: 0.95rem;
        }
        
        .form-control {
            width: 100%;
            padding: 12px 16px;
            border: 1px solid #dee2e6;
            border-radius: 6px;
            font-size: 1rem;
            transition: all 0.3s ease;
            font-family: inherit;
        }
        
        .form-control:focus {
            outline: none;
            border-color: #3498db;
            box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.1);
        }
        
        .file-input-wrapper {
            position: relative;
        }
        
        .file-input-wrapper input[type="file"] {
            position: absolute;
            width: 100%;
            height: 100%;
            opacity: 0;
            cursor: pointer;
        }
        
        .file-input-label {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 16px;
            background: #f8f9fa;
            border: 2px dashed #dee2e6;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .file-input-label:hover {
            background: #e9ecef;
            border-color: #3498db;
        }
        
        .file-info {
            margin-top: 8px;
            font-size: 0.9rem;
            color: #666;
        }
        
        /* Buttons */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px 24px;
            border: none;
            border-radius: 6px;
            font-size: 1rem;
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
        
        .btn-block {
            width: 100%;
            display: flex;
        }
        
        .btn-sm {
            padding: 8px 16px;
            font-size: 0.9rem;
        }
        
        /* Sidebar */
        .sidebar {
            background: white;
            border-radius: 8px;
            padding: 24px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }
        
        .sidebar h3 {
            color: #2c3e50;
            margin-bottom: 16px;
            font-size: 1.2rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        /* Due Date Counter */
        .due-date-counter {
            text-align: center;
            padding: 20px;
            background: linear-gradient(135deg, #4361ee, #3a0ca3);
            color: white;
            border-radius: 8px;
            margin-bottom: 24px;
        }
        
        .counter-value {
            font-size: 3rem;
            font-weight: 700;
            margin-bottom: 8px;
        }
        
        .counter-label {
            font-size: 1.1rem;
            opacity: 0.9;
        }
        
        .counter-warning {
            background: linear-gradient(135deg, #e74c3c, #c0392b);
        }
        
        /* Teacher Info */
        .teacher-info {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 16px;
            background: #f8f9fa;
            border-radius: 8px;
            margin-bottom: 24px;
        }
        
        .teacher-avatar {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, #3498db, #2980b9);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            font-weight: 700;
            flex-shrink: 0;
        }
        
        .teacher-details h4 {
            margin-bottom: 4px;
            color: #2c3e50;
        }
        
        .teacher-details p {
            color: #666;
            font-size: 0.9rem;
        }
        
        /* Quick Actions */
        .quick-actions {
            display: grid;
            gap: 12px;
        }
        
        /* Submission List */
        .submission-list {
            margin-top: 24px;
        }
        
        .submission-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 16px;
            background: #f8f9fa;
            border-radius: 8px;
            margin-bottom: 12px;
            transition: all 0.3s ease;
        }
        
        .submission-item:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }
        
        .submission-student {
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
        
        .submission-time {
            font-size: 0.85rem;
            color: #666;
            margin-top: 4px;
        }
        
        /* Score Display */
        .score-display {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .score-value {
            font-size: 1.2rem;
            font-weight: 700;
            color: #2c3e50;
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
            
            .row {
                grid-template-columns: 1fr;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .assignment-header {
                padding: 16px;
            }
            
            .assignment-title {
                font-size: 1.5rem;
            }
            
            .assignment-content {
                padding: 16px;
            }
            
            .submission-section {
                padding: 16px;
            }
            
            .sidebar {
                padding: 16px;
            }
            
            .counter-value {
                font-size: 2.5rem;
            }
        }
        
        /* Tablet (768px - 992px) */
        @media (min-width: 768px) and (max-width: 992px) {
            .row {
                grid-template-columns: 1fr;
            }
            
            .stats-grid {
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
        
        .text-danger {
            color: #e74c3c !important;
        }
        
        .bg-light {
            background-color: #f8f9fa !important;
        }
        
        .rounded {
            border-radius: 8px !important;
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
                <!-- <a href="all_assignment.php">
                    <i class="fas fa-tasks"></i> All Assignments
                </a> -->
                <?php if ($role == 'admin'): ?>
                    <a href="admin_dashboard.php">
                        <i class="fas fa-cogs"></i> Admin
                    </a>
                <?php endif; ?>
                <?php if (in_array($role, ['teacher', 'admin'])): ?>
                    <a href="assignment_submissions.php?id=<?php echo $assignment_id; ?>">
                        <i class="fas fa-list-check"></i> Submissions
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
                <h1><i class="fas fa-file-alt"></i> Assignment Details</h1>
                <div class="d-flex gap-2">
                    <a href="all_assignment.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i> All Assignments
                    </a>
                    <?php if (in_array($role, ['teacher', 'admin'])): ?>
                        <a href="edit_assignment.php?id=<?php echo $assignment_id; ?>" class="btn btn-primary">
                            <i class="fas fa-edit"></i> Edit Assignment
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Success/Error Messages -->
            <?php if ($upload_message): ?>
                <div class="alert alert-success fade-in">
                    <i class="fas fa-check-circle"></i> <?php echo $upload_message; ?>
                </div>
            <?php endif; ?>
            
            <?php if ($upload_error): ?>
                <div class="alert alert-danger fade-in">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $upload_error; ?>
                </div>
            <?php endif; ?>
            
            <!-- Assignment Header -->
            <div class="assignment-header fade-in">
                <h1 class="assignment-title"><?php echo htmlspecialchars($assignment['title']); ?></h1>
                
                <div class="assignment-teacher">
                    <i class="fas fa-chalkboard-teacher"></i>
                    <span>Created by: <?php echo htmlspecialchars($assignment['teacher_name']); ?></span>
                </div>
                
                <div class="stats-grid">
                    <div class="stat-card">
                        <i class="fas fa-calendar-day"></i>
                        <div class="stat-value"><?php echo date('M j, Y', strtotime($assignment['due_date'])); ?></div>
                        <div class="stat-label">Due Date</div>
                    </div>
                    
                    <div class="stat-card">
                        <i class="fas fa-chart-bar"></i>
                        <div class="stat-value"><?php echo isset($assignment['max_score']) ? $assignment['max_score'] : 100; ?></div>
                        <div class="stat-label">Max Score</div>
                    </div>
                    
                    <div class="stat-card">
                        <i class="fas fa-users"></i>
                        <div class="stat-value"><?php echo $stats['total'] ?? 0; ?></div>
                        <div class="stat-label">Submissions</div>
                    </div>
                    
                    <div class="stat-card">
                        <i class="fas fa-percentage"></i>
                        <div class="stat-value"><?php echo isset($stats['avg_score']) ? number_format($stats['avg_score'], 1) : '0.0'; ?></div>
                        <div class="stat-label">Average Score</div>
                    </div>
                </div>
            </div>
            
            <div class="row">
                <!-- Main Content Column -->
                <div>
                    <!-- Assignment Description -->
                    <div class="assignment-content fade-in">
                        <h2 class="section-title">
                            <i class="fas fa-align-left"></i> Description & Instructions
                        </h2>
                        
                        <div class="description-box">
                            <?php echo nl2br(htmlspecialchars($assignment['description'] ?? 'No description provided.')); ?>
                        </div>
                        
                        <!-- Requirements -->
                        <?php if (isset($assignment['subject']) || isset($assignment['class_name'])): ?>
                            <h2 class="section-title">
                                <i class="fas fa-list-check"></i> Assignment Details
                            </h2>
                            
                            <div class="requirements">
                                <?php if (isset($assignment['subject']) && $assignment['subject']): ?>
                                    <div class="requirement-item">
                                        <i class="fas fa-book"></i>
                                        <div>
                                            <strong>Subject:</strong> <?php echo htmlspecialchars($assignment['subject']); ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                                
                                <?php if (isset($assignment['class_name']) && $assignment['class_name']): ?>
                                    <div class="requirement-item">
                                        <i class="fas fa-school"></i>
                                        <div>
                                            <strong>Class:</strong> <?php echo htmlspecialchars($assignment['class_name']); ?>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <div class="requirement-item">
                                        <i class="fas fa-globe"></i>
                                        <div>
                                            <strong>Class:</strong> All Classes
                                        </div>
                                    </div>
                                <?php endif; ?>
                                
                                <div class="requirement-item">
                                    <i class="fas fa-file-upload"></i>
                                    <div>
                                        <strong>Submission Format:</strong> PDF, Word, text files, or archives (ZIP/RAR)
                                    </div>
                                </div>
                                
                                <div class="requirement-item">
                                    <i class="fas fa-weight-hanging"></i>
                                    <div>
                                        <strong>Maximum Score:</strong> <?php echo isset($assignment['max_score']) ? $assignment['max_score'] : 100; ?> points
                                    </div>
                                </div>
                                
                                <?php if (isset($assignment['points']) && $assignment['points']): ?>
                                <div class="requirement-item">
                                    <i class="fas fa-star"></i>
                                    <div>
                                        <strong>Additional Points:</strong> <?php echo $assignment['points']; ?> bonus points
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Student Submission Section -->
                    <?php if ($role == 'student'): ?>
                    <div class="submission-section fade-in">
                        <h2 class="section-title">
                            <i class="fas fa-paper-plane"></i> Your Submission
                        </h2>
                        
                        <!-- Submission Status -->
                        <div class="submission-status <?php 
                            echo $user_submission ? 'status-submitted' : 
                                  ($is_overdue ? 'status-overdue' : 'status-pending'); 
                        ?>">
                            <div class="status-header">
                                <i class="fas fa-<?php 
                                    echo $user_submission ? 'check-circle' : 
                                          ($is_overdue ? 'exclamation-triangle' : 'clock'); 
                                ?>"></i>
                                <div class="status-title">
                                    <?php if ($user_submission): ?>
                                        Assignment Submitted
                                    <?php elseif ($is_overdue): ?>
                                        Assignment Overdue
                                    <?php else: ?>
                                        Submission Required
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <div class="status-details">
                                <?php if ($user_submission): ?>
                                    <p><strong>Submitted:</strong> <?php echo date('F j, Y g:i A', strtotime($user_submission['submitted_at'])); ?></p>
                                    <p><strong>File:</strong> <?php echo isset($user_submission['file_path']) ? basename($user_submission['file_path']) : 'No file'; ?></p>
                                    
                                    <?php if (isset($user_submission['score']) && $user_submission['score'] !== null): ?>
                                        <p><strong>Score:</strong> 
                                            <span class="score-value">
                                                <?php echo $user_submission['score']; ?>/<?php echo isset($assignment['max_score']) ? $assignment['max_score'] : 100; ?>
                                            </span>
                                            <?php if (isset($user_submission['feedback']) && $user_submission['feedback']): ?>
                                                <span class="badge badge-info ml-2">
                                                    <i class="fas fa-comment"></i> Feedback Provided
                                                </span>
                                            <?php endif; ?>
                                        </p>
                                        <?php if (isset($user_submission['feedback']) && $user_submission['feedback']): ?>
                                            <div class="feedback-box mt-2 p-3 bg-light rounded">
                                                <strong>Teacher Feedback:</strong>
                                                <p class="mt-1"><?php echo nl2br(htmlspecialchars($user_submission['feedback'])); ?></p>
                                            </div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="badge badge-warning">Awaiting Grading</span>
                                    <?php endif; ?>
                                    
                                    <?php if ((!isset($user_submission['score']) || !$user_submission['score']) && !$is_overdue): ?>
                                        <form method="POST" class="mt-3">
                                            <button type="submit" name="delete_submission" 
                                                    class="btn btn-danger btn-sm"
                                                    onclick="return confirm('Are you sure you want to delete your submission? You can submit again before the due date.')">
                                                <i class="fas fa-trash"></i> Delete Submission
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    
                                <?php elseif ($is_overdue): ?>
                                    <p>The due date for this assignment has passed. Late submissions are not accepted.</p>
                                <?php else: ?>
                                    <p>You haven't submitted this assignment yet. Please submit before the due date.</p>
                                    <p><strong>Days remaining:</strong> 
                                        <span class="<?php echo $days_left <= 2 ? 'text-danger' : ''; ?>">
                                            <?php echo $days_left; ?> day<?php echo $days_left != 1 ? 's' : ''; ?>
                                        </span>
                                    </p>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <!-- Submission Form (only show if not submitted and not overdue) -->
                        <?php if (!$user_submission && !$is_overdue && $is_active): ?>
                        <div class="submission-form">
                            <h3 class="section-title">
                                <i class="fas fa-upload"></i> Submit Your Work
                            </h3>
                            
                            <form method="POST" enctype="multipart/form-data">
                                <div class="form-group">
                                    <label class="form-label">Upload Your File</label>
                                    <div class="file-input-wrapper">
                                        <label class="file-input-label">
                                            <i class="fas fa-cloud-upload-alt"></i>
                                            <span>Click to choose file or drag and drop</span>
                                            <input type="file" name="submission_file" required>
                                        </label>
                                    </div>
                                    <div class="file-info">
                                        <small>
                                            <i class="fas fa-info-circle"></i>
                                            Maximum file size: 10MB. Allowed formats: PDF, DOC, DOCX, TXT, ZIP, RAR
                                        </small>
                                    </div>
                                </div>
                                
                                <div class="form-group">
                                    <label class="form-label">Submission Notes (Optional)</label>
                                    <textarea name="submission_notes" class="form-control" 
                                              rows="3" placeholder="Add any notes for the teacher..."></textarea>
                                </div>
                                
                                <button type="submit" name="submit_assignment" class="btn btn-success btn-block">
                                    <i class="fas fa-paper-plane"></i> Submit Assignment
                                </button>
                            </form>
                        </div>
                        <?php elseif (!$is_active): ?>
                            <div class="alert alert-warning">
                                <i class="fas fa-ban"></i> This assignment is currently inactive and not accepting submissions.
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    
                    <!-- Teacher/Admin View -->
                    <?php if (in_array($role, ['teacher', 'admin'])): ?>
                    <div class="submission-section fade-in">
                        <h2 class="section-title">
                            <i class="fas fa-list-check"></i> Submission Overview
                        </h2>
                        
                        <div class="stats-grid mb-3">
                            <div class="stat-card" style="background: linear-gradient(135deg, #27ae60, #219653);">
                                <i class="fas fa-users"></i>
                                <div class="stat-value"><?php echo $stats['total'] ?? 0; ?></div>
                                <div class="stat-label">Total Submissions</div>
                            </div>
                            
                            <div class="stat-card" style="background: linear-gradient(135deg, #3498db, #2980b9);">
                                <i class="fas fa-check-circle"></i>
                                <div class="stat-value"><?php echo $stats['graded'] ?? 0; ?></div>
                                <div class="stat-label">Graded</div>
                            </div>
                            
                            <div class="stat-card" style="background: linear-gradient(135deg, #f39c12, #e67e22);">
                                <i class="fas fa-clock"></i>
                                <div class="stat-value"><?php echo $stats['pending'] ?? 0; ?></div>
                                <div class="stat-label">Pending</div>
                            </div>
                            
                            <div class="stat-card" style="background: linear-gradient(135deg, #9b59b6, #8e44ad);">
                                <i class="fas fa-percentage"></i>
                                <div class="stat-value"><?php echo isset($stats['avg_score']) ? number_format($stats['avg_score'], 1) : '0.0'; ?></div>
                                <div class="stat-label">Average Score</div>
                            </div>
                        </div>
                        
                        <!-- Recent Submissions -->
                        <h3 class="section-title">
                            <i class="fas fa-history"></i> Recent Submissions
                        </h3>
                        
                        <?php if (!empty($recent_submissions)): ?>
                            <div class="submission-list">
                                <?php foreach ($recent_submissions as $submission): ?>
                                    <div class="submission-item">
                                        <div class="submission-student">
                                            <div class="student-avatar">
                                                <?php echo isset($submission['student_name']) ? strtoupper(substr($submission['student_name'], 0, 1)) : '?'; ?>
                                            </div>
                                            <div>
                                                <strong><?php echo htmlspecialchars($submission['student_name'] ?? 'Unknown Student'); ?></strong>
                                                <div class="submission-time">
                                                    Submitted: <?php echo isset($submission['submitted_at']) ? date('M j, g:i A', strtotime($submission['submitted_at'])) : 'Unknown'; ?>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="score-display">
                                            <?php if (isset($submission['score']) && $submission['score'] !== null): ?>
                                                <span class="score-value"><?php echo $submission['score']; ?>/<?php echo isset($assignment['max_score']) ? $assignment['max_score'] : 100; ?></span>
                                                <?php if (isset($submission['feedback']) && $submission['feedback']): ?>
                                                    <span class="badge badge-info">
                                                        <i class="fas fa-comment"></i>
                                                    </span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="badge badge-warning">Awaiting Grading</span>
                                            <?php endif; ?>
                                            <a href="grade_submission.php?id=<?php echo $submission['id']; ?>" 
                                               class="btn btn-primary btn-sm">
                                                <i class="fas fa-edit"></i> Grade
                                            </a>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            
                            <div class="text-center mt-3">
                                <a href="assignment_submissions.php?id=<?php echo $assignment_id; ?>" 
                                   class="btn btn-primary">
                                    <i class="fas fa-list"></i> View All Submissions
                                </a>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle"></i> No submissions yet for this assignment.
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
                
                <!-- Sidebar Column -->
                <div class="sidebar">
                    <!-- Due Date Counter -->
                    <div class="due-date-counter <?php echo $days_left <= 2 ? 'counter-warning' : ''; ?>">
                        <div class="counter-value"><?php echo $days_left; ?></div>
                        <div class="counter-label">
                            <?php echo $is_overdue ? 'Days Overdue' : 'Days Remaining'; ?>
                        </div>
                        <p class="mt-2">
                            Due: <?php echo date('F j, Y g:i A', strtotime($assignment['due_date'])); ?>
                        </p>
                    </div>
                    
                    <!-- Teacher Information -->
                    <h3><i class="fas fa-chalkboard-teacher"></i> Teacher</h3>
                    <div class="teacher-info">
                        <div class="teacher-avatar">
                            <?php echo isset($assignment['teacher_name']) ? strtoupper(substr($assignment['teacher_name'], 0, 1)) : 'T'; ?>
                        </div>
                        <div class="teacher-details">
                            <h4><?php echo htmlspecialchars($assignment['teacher_name'] ?? 'Unknown Teacher'); ?></h4>
                            <p><?php echo htmlspecialchars($assignment['teacher_email'] ?? 'No email provided'); ?></p>
                        </div>
                    </div>
                    
                    <!-- Quick Actions -->
                    <h3><i class="fas fa-bolt"></i> Quick Actions</h3>
                    <div class="quick-actions">
                        <a href="download_assignment.php?id=<?php echo $assignment_id; ?>" 
                           class="btn btn-info">
                            <i class="fas fa-download"></i> Download Instructions
                        </a>
                        
                        <?php if ($role == 'student' && $user_submission && isset($user_submission['file_path']) && $user_submission['file_path']): ?>
                            <a href="<?php echo $user_submission['file_path']; ?>" 
                               class="btn btn-success" download>
                                <i class="fas fa-download"></i> Download Your Submission
                            </a>
                        <?php endif; ?>
                        
                        <?php if (in_array($role, ['teacher', 'admin'])): ?>
                            <a href="grade_assignment.php?id=<?php echo $assignment_id; ?>" 
                               class="btn btn-warning">
                                <i class="fas fa-graduation-cap"></i> Grade All
                            </a>
                            
                            <?php if (isset($assignment['class_id']) && $assignment['class_id']): ?>
                                <a href="class_details.php?id=<?php echo $assignment['class_id']; ?>" 
                                   class="btn btn-primary">
                                    <i class="fas fa-users"></i> View Class
                                </a>
                            <?php endif; ?>
                            
                            <button onclick="printAssignment()" class="btn btn-secondary">
                                <i class="fas fa-print"></i> Print Details
                            </button>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Assignment Status -->
                    <h3 class="mt-4"><i class="fas fa-info-circle"></i> Status</h3>
                    <div class="p-3 bg-light rounded">
                        <p><strong>Status:</strong> 
                            <?php if ($is_active): ?>
                                <span class="badge badge-success">Active</span>
                            <?php else: ?>
                                <span class="badge badge-danger">Inactive</span>
                            <?php endif; ?>
                        </p>
                        
                        <p><strong>Created:</strong> 
                            <?php echo isset($assignment['created_at']) ? date('F j, Y', strtotime($assignment['created_at'])) : 'Unknown'; ?>
                        </p>
                        
                        <p><strong>Last Updated:</strong> 
                            <?php echo isset($assignment['updated_at']) ? date('F j, Y', strtotime($assignment['updated_at'])) : 'Unknown'; ?>
                        </p>
                        
                        <?php if (isset($assignment['class_name']) && $assignment['class_name']): ?>
                            <p><strong>Class:</strong> <?php echo htmlspecialchars($assignment['class_name']); ?></p>
                        <?php endif; ?>
                        
                        <p><strong>Max Score:</strong> <?php echo isset($assignment['max_score']) ? $assignment['max_score'] : 100; ?> points</p>
                    </div>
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
        // Print assignment details
        function printAssignment() {
            window.print();
        }
        
        // File upload preview
        document.addEventListener('DOMContentLoaded', function() {
            const fileInput = document.querySelector('input[type="file"]');
            if (fileInput) {
                fileInput.addEventListener('change', function(e) {
                    const fileName = e.target.files[0]?.name;
                    if (fileName) {
                        const label = this.closest('.file-input-label');
                        const span = label.querySelector('span');
                        span.textContent = 'Selected: ' + fileName;
                        label.style.background = '#e9ecef';
                    }
                });
            }
            
            // Fade in alerts
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                alert.style.opacity = '0';
                alert.style.transform = 'translateY(-10px)';
                
                setTimeout(() => {
                    alert.style.transition = 'all 0.3s ease';
                    alert.style.opacity = '1';
                    alert.style.transform = 'translateY(0)';
                }, 100);
            });
        });
        
        // Drag and drop file upload
        document.addEventListener('DOMContentLoaded', function() {
            const fileInput = document.querySelector('input[type="file"]');
            const label = document.querySelector('.file-input-label');
            
            if (fileInput && label) {
                ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
                    label.addEventListener(eventName, preventDefaults, false);
                });
                
                function preventDefaults(e) {
                    e.preventDefault();
                    e.stopPropagation();
                }
                
                ['dragenter', 'dragover'].forEach(eventName => {
                    label.addEventListener(eventName, highlight, false);
                });
                
                ['dragleave', 'drop'].forEach(eventName => {
                    label.addEventListener(eventName, unhighlight, false);
                });
                
                function highlight() {
                    label.style.background = '#3498db';
                    label.style.color = 'white';
                }
                
                function unhighlight() {
                    label.style.background = '#f8f9fa';
                    label.style.color = 'inherit';
                }
                
                label.addEventListener('drop', handleDrop, false);
                
                function handleDrop(e) {
                    const dt = e.dataTransfer;
                    const files = dt.files;
                    fileInput.files = files;
                    
                    // Trigger change event
                    const event = new Event('change');
                    fileInput.dispatchEvent(event);
                }
            }
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>