<?php
// edit_assignment.php - Edit existing assignment
require_once 'db.php';

// Check if user is logged in
require_login();

// Get user info from session
$user_id = get_user_id();
$username = get_username();
$full_name = get_full_name();
$role = get_user_role();

// Check if user has permission to edit assignments
if (!in_array($role, ['admin', 'teacher'])) {
    header("Location: dashboard.php");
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

// Check permissions: admin can edit any, teachers can only edit their own
if ($role == 'teacher' && $assignment['teacher_id'] != $user_id) {
    header("Location: all_assignment.php?error=no_permission");
    exit();
}

// Get classes for dropdown
$classes = $conn->query("SELECT id, class_name FROM classes ORDER BY class_name")->fetch_all(MYSQLI_ASSOC);

// Get teachers for dropdown (admin only)
$teachers = [];
if ($role == 'admin') {
    $teachers = $conn->query("
        SELECT u.id, u.full_name 
        FROM users u 
        WHERE u.role = 'teacher' AND u.is_active = 1 
        ORDER BY u.full_name
    ")->fetch_all(MYSQLI_ASSOC);
}

// Get submission count
$submission_stmt = $conn->prepare("SELECT COUNT(*) as count FROM assignment_submissions WHERE assignment_id = ?");
$submission_stmt->bind_param("i", $assignment_id);
$submission_stmt->execute();
$submission_result = $submission_stmt->get_result();
$submission_count = $submission_result->fetch_assoc()['count'];
$submission_stmt->close();

// Initialize variables
$errors = [];
$success_message = '';
$form_data = [
    'title' => $assignment['title'],
    'description' => $assignment['description'],
    'subject' => $assignment['subject'] ?? '',
    'class_id' => $assignment['class_id'],
    'teacher_id' => $assignment['teacher_id'],
    'due_date' => $assignment['due_date'],
    'max_score' => $assignment['max_score'],
    'is_active' => $assignment['is_active'] ?? 1  // Fixed: added null coalescing operator
];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Sanitize and validate input
    $form_data['title'] = sanitize_input($_POST['title'] ?? '');
    $form_data['description'] = sanitize_input($_POST['description'] ?? '');
    $form_data['subject'] = sanitize_input($_POST['subject'] ?? '');
    $form_data['class_id'] = $_POST['class_id'] ?? '';
    $form_data['teacher_id'] = $role == 'teacher' ? $user_id : ($_POST['teacher_id'] ?? '');
    $form_data['due_date'] = $_POST['due_date'] ?? '';
    $form_data['max_score'] = $_POST['max_score'] ?? 100;
    $form_data['is_active'] = isset($_POST['is_active']) ? 1 : 0;

    // Validate required fields
    if (empty($form_data['title'])) {
        $errors['title'] = 'Assignment title is required';
    } elseif (strlen($form_data['title']) > 200) {
        $errors['title'] = 'Title cannot exceed 200 characters';
    }

    if (empty($form_data['description'])) {
        $errors['description'] = 'Assignment description is required';
    }

    if (empty($form_data['due_date'])) {
        $errors['due_date'] = 'Due date is required';
    }

    if (empty($form_data['max_score']) || !is_numeric($form_data['max_score'])) {
        $errors['max_score'] = 'Maximum score must be a number';
    } elseif ($form_data['max_score'] <= 0) {
        $errors['max_score'] = 'Maximum score must be greater than 0';
    } elseif ($form_data['max_score'] > 1000) {
        $errors['max_score'] = 'Maximum score cannot exceed 1000';
    }

    // Validate class_id if provided
    if (!empty($form_data['class_id'])) {
        $class_check = $conn->prepare("SELECT id FROM classes WHERE id = ?");
        $class_check->bind_param("i", $form_data['class_id']);
        $class_check->execute();
        $class_result = $class_check->get_result();
        if ($class_result->num_rows == 0) {
            $errors['class_id'] = 'Selected class does not exist';
        }
        $class_check->close();
    }

    // Validate teacher_id for admin
    if ($role == 'admin' && !empty($form_data['teacher_id'])) {
        $teacher_check = $conn->prepare("SELECT id FROM users WHERE id = ? AND role = 'teacher'");
        $teacher_check->bind_param("i", $form_data['teacher_id']);
        $teacher_check->execute();
        $teacher_result = $teacher_check->get_result();
        if ($teacher_result->num_rows == 0) {
            $errors['teacher_id'] = 'Selected teacher does not exist or is not a teacher';
        }
        $teacher_check->close();
    }

    // If no errors, update assignment
    if (empty($errors)) {
        $stmt = $conn->prepare("
            UPDATE assignments 
            SET title = ?, 
                description = ?, 
                subject = ?, 
                class_id = ?, 
                teacher_id = ?, 
                due_date = ?, 
                max_score = ?, 
                is_active = ?,
                updated_at = NOW()
            WHERE id = ?
        ");
        
        // Convert empty class_id to NULL
        $class_id = !empty($form_data['class_id']) ? $form_data['class_id'] : NULL;
        
        $stmt->bind_param(
            "sssiisiii",
            $form_data['title'],
            $form_data['description'],
            $form_data['subject'],
            $class_id,
            $form_data['teacher_id'],
            $form_data['due_date'],
            $form_data['max_score'],
            $form_data['is_active'],
            $assignment_id
        );

        if ($stmt->execute()) {
            $success_message = "Assignment updated successfully!";
            
            // Refresh assignment data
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
        } else {
            $errors['database'] = "Failed to update assignment: " . $conn->error;
        }
        $stmt->close();
    }
}

// Get activity log
$activity_log = [];
$log_stmt = $conn->prepare("
    SELECT 
        'Created' as action,
        created_at as date,
        NULL as user_name
    FROM assignments 
    WHERE id = ?
    
    UNION ALL
    
    SELECT 
        'Updated' as action,
        updated_at as date,
        NULL as user_name
    FROM assignments 
    WHERE id = ? AND updated_at != created_at
    
    ORDER BY date DESC
    LIMIT 10
");
$log_stmt->bind_param("ii", $assignment_id, $assignment_id);
$log_stmt->execute();
$log_result = $log_stmt->get_result();
$activity_log = $log_result->fetch_all(MYSQLI_ASSOC);
$log_stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Assignment - School Management System</title>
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
        
        /* Assignment Info */
        .assignment-info {
            background: linear-gradient(135deg, #4361ee, #3a0ca3);
            color: white;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 24px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }
        
        .assignment-info h3 {
            margin-bottom: 8px;
            font-size: 1.4rem;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-top: 16px;
        }
        
        .info-item {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .info-item i {
            font-size: 1.2rem;
            opacity: 0.9;
        }
        
        .info-label {
            font-size: 0.9rem;
            opacity: 0.9;
        }
        
        .info-value {
            font-size: 1.1rem;
            font-weight: 600;
            margin-top: 4px;
        }
        
        /* Status Badge */
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 0.85rem;
            font-weight: 600;
        }
        
        .status-active {
            background: #d4edda;
            color: #155724;
        }
        
        .status-inactive {
            background: #f8d7da;
            color: #721c24;
        }
        
        /* Success Message */
        .success-message {
            background: linear-gradient(135deg, #27ae60, #219653);
            color: white;
            padding: 16px 20px;
            border-radius: 8px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
            animation: slideIn 0.5s ease;
        }
        
        @keyframes slideIn {
            from { transform: translateY(-20px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
        
        /* Row Layout */
        .row {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 24px;
        }
        
        /* Form Container */
        .form-container {
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        
        .form-header {
            background: linear-gradient(135deg, #f39c12, #e67e22);
            color: white;
            padding: 20px;
        }
        
        .form-header h2 {
            margin: 0;
            font-size: 1.3rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .form-body {
            padding: 24px;
        }
        
        /* Alert */
        .alert {
            padding: 16px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .alert-warning {
            background: linear-gradient(135deg, #fff3cd, #ffeaa7);
            color: #856404;
            border: 1px solid #ffeaa7;
        }
        
        .alert-danger {
            background: linear-gradient(135deg, #f8d7da, #f5c6cb);
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        /* Form Grid */
        .form-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 20px;
        }
        
        @media (min-width: 768px) {
            .form-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .full-width {
            grid-column: 1 / -1;
        }
        
        /* Form Labels */
        .form-label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #2c3e50;
            font-size: 0.95rem;
        }
        
        .form-label i {
            margin-right: 8px;
            color: #3498db;
        }
        
        .required {
            color: #e74c3c;
        }
        
        /* Form Controls */
        .form-control {
            width: 100%;
            padding: 10px 14px;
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
        
        .is-invalid {
            border-color: #e74c3c !important;
        }
        
        .is-invalid:focus {
            box-shadow: 0 0 0 3px rgba(231, 76, 60, 0.1) !important;
        }
        
        textarea.form-control {
            min-height: 120px;
            resize: vertical;
        }
        
        /* Select Wrapper */
        .select-wrapper {
            position: relative;
        }
        
        .select-wrapper::after {
            content: '\f078';
            font-family: 'Font Awesome 6 Free';
            font-weight: 900;
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #666;
            pointer-events: none;
        }
        
        .select-wrapper select {
            appearance: none;
            padding-right: 40px;
            background-color: white;
            cursor: pointer;
        }
        
        /* Date Wrapper */
        .date-wrapper {
            position: relative;
        }
        
        .date-wrapper i {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #666;
            pointer-events: none;
        }
        
        .date-wrapper input {
            padding-right: 40px;
        }
        
        /* Character Counter */
        .char-counter {
            text-align: right;
            font-size: 0.85rem;
            color: #666;
            margin-top: 6px;
        }
        
        .near-limit {
            color: #f39c12;
        }
        
        .over-limit {
            color: #e74c3c;
        }
        
        /* Error Message */
        .error-message {
            color: #e74c3c;
            font-size: 0.85rem;
            margin-top: 6px;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        
        .error-message i {
            font-size: 0.8rem;
        }
        
        /* Help Text */
        .help-text {
            font-size: 0.85rem;
            color: #666;
            margin-top: 6px;
        }
        
        /* Checkbox Group */
        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
        }
        
        .checkbox-group input[type="checkbox"] {
            width: 18px;
            height: 18px;
            cursor: pointer;
        }
        
        /* Form Actions */
        .form-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-top: 24px;
            border-top: 1px solid #e9ecef;
            margin-top: 20px;
            flex-wrap: wrap;
            gap: 16px;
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
        
        .btn-secondary {
            background: #95a5a6;
            color: white;
        }
        
        .btn-secondary:hover {
            background: #7f8c8d;
        }
        
        .btn-success {
            background: linear-gradient(135deg, #27ae60, #219653);
            color: white;
        }
        
        .btn-success:hover {
            background: linear-gradient(135deg, #219653, #1e8449);
        }
        
        .btn-warning {
            background: linear-gradient(135deg, #f39c12, #e67e22);
            color: white;
        }
        
        .btn-warning:hover {
            background: linear-gradient(135deg, #e67e22, #d35400);
        }
        
        .btn-danger {
            background: linear-gradient(135deg, #e74c3c, #c0392b);
            color: white;
        }
        
        .btn-danger:hover {
            background: linear-gradient(135deg, #c0392b, #a93226);
        }
        
        .btn-info {
            background: linear-gradient(135deg, #17a2b8, #138496);
            color: white;
        }
        
        .btn-info:hover {
            background: linear-gradient(135deg, #138496, #117a8b);
        }
        
        .btn-lg {
            padding: 12px 24px;
            font-size: 1rem;
        }
        
        .btn-sm {
            padding: 6px 12px;
            font-size: 0.85rem;
        }
        
        .btn-block {
            width: 100%;
            display: flex;
        }
        
        /* Sidebar */
        .sidebar {
            background: white;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            margin-bottom: 24px;
        }
        
        .sidebar h3 {
            color: #2c3e50;
            margin-bottom: 16px;
            font-size: 1.2rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        /* Activity Log */
        .activity-log {
            list-style: none;
        }
        
        .activity-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 0;
            border-bottom: 1px solid #e9ecef;
        }
        
        .activity-item:last-child {
            border-bottom: none;
        }
        
        .activity-icon {
            width: 36px;
            height: 36px;
            background: #3498db;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        
        .activity-content {
            flex: 1;
        }
        
        .activity-action {
            font-weight: 600;
            color: #2c3e50;
        }
        
        .activity-date {
            font-size: 0.85rem;
            color: #666;
        }
        
        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 16px;
            margin-top: 16px;
        }
        
        .stat-item {
            text-align: center;
            padding: 16px;
            background: #f8f9fa;
            border-radius: 8px;
        }
        
        .stat-value {
            font-size: 1.5rem;
            font-weight: bold;
            color: #3498db;
        }
        
        .stat-label {
            font-size: 0.85rem;
            color: #666;
            margin-top: 6px;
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
        
        .badge-danger {
            background-color: #f8d7da;
            color: #721c24;
        }
        
        /* Quick Actions */
        .quick-actions {
            display: grid;
            gap: 12px;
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
        .mt-1 { margin-top: 8px; }
        .mt-2 { margin-top: 16px; }
        .mt-3 { margin-top: 24px; }
        .mt-4 { margin-top: 32px; }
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
            
            .form-body {
                padding: 16px;
            }
            
            .form-actions {
                flex-direction: column;
            }
            
            .form-actions .btn {
                width: 100%;
            }
            
            .info-grid {
                grid-template-columns: 1fr;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
        }
        
        /* Tablet (768px - 992px) */
        @media (min-width: 768px) and (max-width: 992px) {
            .row {
                grid-template-columns: 1fr;
            }
            
            .info-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        
        /* Desktop (min-width: 992px) */
        @media (min-width: 992px) {
            .container {
                padding: 0 24px;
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
                <a href="assignment.php?id=<?php echo $assignment_id; ?>">
                    <i class="fas fa-eye"></i> View Assignment
                </a>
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
        <div class="container">
            <!-- Page Header -->
            <div class="page-header">
                <h1><i class="fas fa-edit"></i> Edit Assignment</h1>
                <div>
                    <a href="assignment.php?id=<?php echo $assignment_id; ?>" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i> Back to Assignment
                    </a>
                </div>
            </div>
            
            <!-- Success Message -->
            <?php if ($success_message): ?>
                <div class="success-message">
                    <i class="fas fa-check-circle"></i>
                    <div>
                        <strong>Success!</strong> <?php echo $success_message; ?>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- Database Error -->
            <?php if (isset($errors['database'])): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $errors['database']; ?>
                </div>
            <?php endif; ?>
            
            <!-- Assignment Info -->
            <div class="assignment-info">
                <h3><i class="fas fa-file-alt"></i> <?php echo htmlspecialchars($assignment['title']); ?></h3>
                <p style="opacity: 0.9; margin-bottom: 8px;">
                    Created by: <?php echo htmlspecialchars($assignment['teacher_name']); ?>
                    • Last updated: <?php echo date('M j, Y \a\t g:i A', strtotime($assignment['updated_at'])); ?>
                </p>
                
                <div class="info-grid">
                    <div class="info-item">
                        <i class="fas fa-calendar-day"></i>
                        <div>
                            <div class="info-label">Due Date</div>
                            <div class="info-value"><?php echo date('F j, Y', strtotime($assignment['due_date'])); ?></div>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <i class="fas fa-school"></i>
                        <div>
                            <div class="info-label">Class</div>
                            <div class="info-value"><?php echo htmlspecialchars($assignment['class_name'] ?? 'All Classes'); ?></div>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <i class="fas fa-chart-bar"></i>
                        <div>
                            <div class="info-label">Max Score</div>
                            <div class="info-value"><?php echo $assignment['max_score']; ?> points</div>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <i class="fas fa-users"></i>
                        <div>
                            <div class="info-label">Submissions</div>
                            <div class="info-value"><?php echo $submission_count; ?> submitted</div>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <i class="fas fa-toggle-on"></i>
                        <div>
                            <div class="info-label">Status</div>
                            <div class="info-value">
                                <span class="status-badge <?php echo (isset($assignment['is_active']) && $assignment['is_active']) ? 'status-active' : 'status-inactive'; ?>">
                                    <i class="fas fa-<?php echo (isset($assignment['is_active']) && $assignment['is_active']) ? 'check' : 'times'; ?>"></i>
                                    <?php echo (isset($assignment['is_active']) && $assignment['is_active']) ? 'Active' : 'Inactive'; ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="row">
                <!-- Main Form Column -->
                <div>
                    <!-- Form Container -->
                    <div class="form-container">
                        <div class="form-header">
                            <h2><i class="fas fa-edit"></i> Edit Assignment Details</h2>
                        </div>
                        
                        <div class="form-body">
                            <?php if ($submission_count > 0): ?>
                                <div class="alert alert-warning">
                                    <i class="fas fa-exclamation-triangle"></i>
                                    <strong>Note:</strong> This assignment has <?php echo $submission_count; ?> submission(s). 
                                    Changing assignment details may affect student submissions.
                                </div>
                            <?php endif; ?>
                            
                            <!-- Main Form -->
                            <form method="POST" action="" id="assignmentForm">
                                <div class="form-grid">
                                    <!-- Title -->
                                    <div class="form-group full-width">
                                        <label class="form-label">
                                            <i class="fas fa-heading"></i> Assignment Title <span class="required">*</span>
                                        </label>
                                        <input type="text" 
                                               name="title" 
                                               class="form-control <?php echo isset($errors['title']) ? 'is-invalid' : ''; ?>" 
                                               placeholder="Enter assignment title"
                                               value="<?php echo htmlspecialchars($form_data['title']); ?>"
                                               maxlength="200"
                                               required>
                                        <?php if (isset($errors['title'])): ?>
                                            <div class="error-message">
                                                <i class="fas fa-exclamation-circle"></i> <?php echo $errors['title']; ?>
                                            </div>
                                        <?php endif; ?>
                                        <div class="char-counter" id="titleCounter"><?php echo strlen($form_data['title']); ?>/200 characters</div>
                                    </div>
                                    
                                    <!-- Description -->
                                    <div class="form-group full-width">
                                        <label class="form-label">
                                            <i class="fas fa-align-left"></i> Description & Instructions <span class="required">*</span>
                                        </label>
                                        <textarea name="description" 
                                                  class="form-control <?php echo isset($errors['description']) ? 'is-invalid' : ''; ?>" 
                                                  placeholder="Provide detailed instructions, requirements, and any additional information..."
                                                  rows="6"
                                                  required><?php echo htmlspecialchars($form_data['description']); ?></textarea>
                                        <?php if (isset($errors['description'])): ?>
                                            <div class="error-message">
                                                <i class="fas fa-exclamation-circle"></i> <?php echo $errors['description']; ?>
                                            </div>
                                        <?php endif; ?>
                                        <div class="char-counter" id="descriptionCounter"><?php echo strlen($form_data['description']); ?> characters</div>
                                    </div>
                                    
                                    <!-- Subject -->
                                    <div class="form-group">
                                        <label class="form-label">
                                            <i class="fas fa-book"></i> Subject
                                        </label>
                                        <input type="text" 
                                               name="subject" 
                                               class="form-control" 
                                               placeholder="e.g., Mathematics, Science, English"
                                               value="<?php echo htmlspecialchars($form_data['subject']); ?>"
                                               maxlength="100">
                                        <div class="help-text">Helps students organize their assignments</div>
                                    </div>
                                    
                                    <!-- Class (Optional) -->
                                    <div class="form-group">
                                        <label class="form-label">
                                            <i class="fas fa-school"></i> Class (Optional)
                                        </label>
                                        <div class="select-wrapper">
                                            <select name="class_id" class="form-control <?php echo isset($errors['class_id']) ? 'is-invalid' : ''; ?>">
                                                <option value="">All Classes (General Assignment)</option>
                                                <?php foreach ($classes as $class): ?>
                                                    <option value="<?php echo $class['id']; ?>" 
                                                            <?php echo $form_data['class_id'] == $class['id'] ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($class['class_name']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <?php if (isset($errors['class_id'])): ?>
                                            <div class="error-message">
                                                <i class="fas fa-exclamation-circle"></i> <?php echo $errors['class_id']; ?>
                                            </div>
                                        <?php endif; ?>
                                        <div class="help-text">Leave blank to assign to all classes</div>
                                    </div>
                                    
                                    <!-- Teacher (Admin only) -->
                                    <?php if ($role == 'admin'): ?>
                                        <div class="form-group">
                                            <label class="form-label">
                                                <i class="fas fa-chalkboard-teacher"></i> Teacher <span class="required">*</span>
                                            </label>
                                            <div class="select-wrapper">
                                                <select name="teacher_id" class="form-control <?php echo isset($errors['teacher_id']) ? 'is-invalid' : ''; ?>" required>
                                                    <option value="">Select Teacher</option>
                                                    <?php foreach ($teachers as $teacher): ?>
                                                        <option value="<?php echo $teacher['id']; ?>" 
                                                                <?php echo $form_data['teacher_id'] == $teacher['id'] ? 'selected' : ''; ?>>
                                                            <?php echo htmlspecialchars($teacher['full_name']); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <?php if (isset($errors['teacher_id'])): ?>
                                                <div class="error-message">
                                                    <i class="fas fa-exclamation-circle"></i> <?php echo $errors['teacher_id']; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <input type="hidden" name="teacher_id" value="<?php echo $user_id; ?>">
                                    <?php endif; ?>
                                    
                                    <!-- Due Date -->
                                    <div class="form-group">
                                        <label class="form-label">
                                            <i class="fas fa-calendar-day"></i> Due Date <span class="required">*</span>
                                        </label>
                                        <div class="date-wrapper">
                                            <i class="fas fa-calendar-alt"></i>
                                            <input type="date" 
                                                   name="due_date" 
                                                   class="form-control <?php echo isset($errors['due_date']) ? 'is-invalid' : ''; ?>" 
                                                   value="<?php echo htmlspecialchars($form_data['due_date']); ?>"
                                                   min="<?php echo date('Y-m-d'); ?>"
                                                   required>
                                        </div>
                                        <?php if (isset($errors['due_date'])): ?>
                                            <div class="error-message">
                                                <i class="fas fa-exclamation-circle"></i> <?php echo $errors['due_date']; ?>
                                            </div>
                                        <?php endif; ?>
                                        <div class="help-text">Assignments cannot be due in the past</div>
                                    </div>
                                    
                                    <!-- Max Score -->
                                    <div class="form-group">
                                        <label class="form-label">
                                            <i class="fas fa-chart-bar"></i> Maximum Score <span class="required">*</span>
                                        </label>
                                        <input type="number" 
                                               name="max_score" 
                                               class="form-control <?php echo isset($errors['max_score']) ? 'is-invalid' : ''; ?>" 
                                               placeholder="Enter maximum score"
                                               value="<?php echo htmlspecialchars($form_data['max_score']); ?>"
                                               min="1"
                                               max="1000"
                                               step="1"
                                               required>
                                        <?php if (isset($errors['max_score'])): ?>
                                            <div class="error-message">
                                                <i class="fas fa-exclamation-circle"></i> <?php echo $errors['max_score']; ?>
                                            </div>
                                        <?php endif; ?>
                                        <div class="help-text">Maximum points students can earn (1-1000)</div>
                                    </div>
                                    
                                    <!-- Status -->
                                    <div class="form-group">
                                        <label class="form-label">
                                            <i class="fas fa-toggle-on"></i> Assignment Status
                                        </label>
                                        <div class="checkbox-group">
                                            <input type="checkbox" 
                                                   name="is_active" 
                                                   id="is_active"
                                                   <?php echo $form_data['is_active'] ? 'checked' : ''; ?>>
                                            <label for="is_active">Active (students can see and submit)</label>
                                        </div>
                                        <div class="help-text">Uncheck to hide assignment from students</div>
                                    </div>
                                </div>
                                
                                <!-- Form Actions -->
                                <div class="form-actions">
                                    <div>
                                        <button type="button" class="btn btn-danger" onclick="confirmDelete()">
                                            <i class="fas fa-trash"></i> Delete Assignment
                                        </button>
                                    </div>
                                    <div class="d-flex gap-2">
                                        <button type="button" class="btn btn-secondary" onclick="window.location.href='assignment.php?id=<?php echo $assignment_id; ?>'">
                                            <i class="fas fa-times"></i> Cancel
                                        </button>
                                        <button type="submit" class="btn btn-success btn-lg">
                                            <i class="fas fa-save"></i> Save Changes
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                
                <!-- Sidebar Column -->
                <div>
                    <!-- Activity Log -->
                    <div class="sidebar">
                        <h3><i class="fas fa-history"></i> Activity Log</h3>
                        <ul class="activity-log">
                            <?php if (empty($activity_log)): ?>
                                <li class="activity-item">
                                    <div class="activity-icon">
                                        <i class="fas fa-info-circle"></i>
                                    </div>
                                    <div class="activity-content">
                                        <div class="activity-action">No activity recorded</div>
                                    </div>
                                </li>
                            <?php else: ?>
                                <?php foreach ($activity_log as $activity): ?>
                                    <li class="activity-item">
                                        <div class="activity-icon">
                                            <i class="fas fa-<?php echo strtolower($activity['action']) == 'created' ? 'plus' : 'edit'; ?>"></i>
                                        </div>
                                        <div class="activity-content">
                                            <div class="activity-action"><?php echo $activity['action']; ?></div>
                                            <div class="activity-date"><?php echo date('M j, Y \a\t g:i A', strtotime($activity['date'])); ?></div>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </ul>
                    </div>
                    
                    <!-- Assignment Stats -->
                    <div class="sidebar">
                        <h3><i class="fas fa-chart-bar"></i> Assignment Stats</h3>
                        <div class="stats-grid">
                            <div class="stat-item">
                                <div class="stat-value"><?php echo $submission_count; ?></div>
                                <div class="stat-label">Submissions</div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-value"><?php echo $assignment['max_score']; ?></div>
                                <div class="stat-label">Max Score</div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-value">
                                    <?php 
                                    $days_until_due = floor((strtotime($assignment['due_date']) - time()) / (60 * 60 * 24));
                                    echo $days_until_due > 0 ? $days_until_due : '0';
                                    ?>
                                </div>
                                <div class="stat-label">Days Left</div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-value">
                                    <span class="badge <?php echo (isset($assignment['is_active']) && $assignment['is_active']) ? 'badge-success' : 'badge-danger'; ?>">
                                        <?php echo (isset($assignment['is_active']) && $assignment['is_active']) ? 'Active' : 'Inactive'; ?>
                                    </span>
                                </div>
                                <div class="stat-label">Status</div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Quick Actions -->
                    <div class="sidebar">
                        <h3><i class="fas fa-bolt"></i> Quick Actions</h3>
                        <div class="quick-actions">
                            <a href="assignment.php?id=<?php echo $assignment_id; ?>" class="btn btn-primary btn-block">
                                <i class="fas fa-eye"></i> View Assignment
                            </a>
                            <?php if ($submission_count > 0): ?>
                                <a href="grade_assignments.php?id=<?php echo $assignment_id; ?>" class="btn btn-warning btn-block">
                                    <i class="fas fa-star"></i> Grade Submissions
                                </a>
                                <a href="view_submissions.php?id=<?php echo $assignment_id; ?>" class="btn btn-info btn-block">
                                    <i class="fas fa-list"></i> View Submissions
                                </a>
                            <?php endif; ?>
                            <button type="button" class="btn btn-secondary btn-block" onclick="resetForm()">
                                <i class="fas fa-redo"></i> Reset Changes
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Delete Form (hidden) -->
            <form method="POST" action="delete_assignment.php" id="deleteForm" style="display: none;">
                <input type="hidden" name="assignment_id" value="<?php echo $assignment_id; ?>">
                <input type="hidden" name="confirm_delete" value="1">
            </form>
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
        // Character counters
        const titleInput = document.querySelector('input[name="title"]');
        const descriptionInput = document.querySelector('textarea[name="description"]');
        const titleCounter = document.getElementById('titleCounter');
        const descriptionCounter = document.getElementById('descriptionCounter');
        
        if (titleInput) {
            titleInput.addEventListener('input', function() {
                const length = this.value.length;
                titleCounter.textContent = `${length}/200 characters`;
                titleCounter.className = length > 180 ? 'char-counter near-limit' : 
                                         length > 200 ? 'char-counter over-limit' : 'char-counter';
            });
        }
        
        if (descriptionInput) {
            descriptionInput.addEventListener('input', function() {
                const length = this.value.length;
                descriptionCounter.textContent = `${length} characters`;
                descriptionCounter.className = length > 1000 ? 'char-counter near-limit' : 
                                              length > 2000 ? 'char-counter over-limit' : 'char-counter';
            });
        }
        
        // Confirm delete
        function confirmDelete() {
            if (confirm('Are you sure you want to delete this assignment? This will also delete all submissions and cannot be undone.')) {
                const hasSubmissions = <?php echo $submission_count > 0 ? 'true' : 'false'; ?>;
                if (hasSubmissions) {
                    const confirmMessage = 'WARNING: This assignment has <?php echo $submission_count; ?> submission(s). Deleting it will also delete all student submissions. Are you absolutely sure?';
                    if (confirm(confirmMessage)) {
                        document.getElementById('deleteForm').submit();
                    }
                } else {
                    document.getElementById('deleteForm').submit();
                }
            }
        }
        
        // Reset form
        function resetForm() {
            if (confirm('Reset all changes to original values?')) {
                const form = document.getElementById('assignmentForm');
                const originalData = {
                    title: "<?php echo addslashes($assignment['title']); ?>",
                    description: "<?php echo addslashes($assignment['description']); ?>",
                    subject: "<?php echo addslashes($assignment['subject'] ?? ''); ?>",
                    class_id: "<?php echo $assignment['class_id']; ?>",
                    teacher_id: "<?php echo $assignment['teacher_id']; ?>",
                    due_date: "<?php echo $assignment['due_date']; ?>",
                    max_score: "<?php echo $assignment['max_score']; ?>",
                    is_active: <?php echo isset($assignment['is_active']) && $assignment['is_active'] ? 'true' : 'false'; ?>
                };
                
                form.querySelector('[name="title"]').value = originalData.title;
                form.querySelector('[name="description"]').value = originalData.description;
                form.querySelector('[name="subject"]').value = originalData.subject;
                form.querySelector('[name="class_id"]').value = originalData.class_id;
                <?php if ($role == 'admin'): ?>
                    form.querySelector('[name="teacher_id"]').value = originalData.teacher_id;
                <?php endif; ?>
                form.querySelector('[name="due_date"]').value = originalData.due_date;
                form.querySelector('[name="max_score"]').value = originalData.max_score;
                form.querySelector('[name="is_active"]').checked = originalData.is_active;
                
                // Update counters
                titleInput.dispatchEvent(new Event('input'));
                descriptionInput.dispatchEvent(new Event('input'));
                
                alert('Form reset to original values.');
            }
        }
        
        // Form validation and submission
        const form = document.getElementById('assignmentForm');
        
        if (form) {
            form.addEventListener('submit', function(e) {
                // Validate form
                let isValid = true;
                
                // Clear previous error styles
                document.querySelectorAll('.form-control.is-invalid').forEach(input => {
                    input.classList.remove('is-invalid');
                });
                document.querySelectorAll('.error-message').forEach(error => {
                    error.style.display = 'none';
                });
                
                // Validate title
                const title = form.querySelector('[name="title"]');
                if (!title.value.trim()) {
                    isValid = false;
                    showError(title, 'Assignment title is required');
                } else if (title.value.length > 200) {
                    isValid = false;
                    showError(title, 'Title cannot exceed 200 characters');
                }
                
                // Validate description
                const description = form.querySelector('[name="description"]');
                if (!description.value.trim()) {
                    isValid = false;
                    showError(description, 'Assignment description is required');
                }
                
                // Validate due date
                const dueDate = form.querySelector('[name="due_date"]');
                if (!dueDate.value) {
                    isValid = false;
                    showError(dueDate, 'Due date is required');
                } else if (new Date(dueDate.value) < new Date()) {
                    isValid = false;
                    showError(dueDate, 'Due date cannot be in the past');
                }
                
                // Validate max score
                const maxScore = form.querySelector('[name="max_score"]');
                const score = parseInt(maxScore.value);
                if (!maxScore.value || isNaN(score)) {
                    isValid = false;
                    showError(maxScore, 'Maximum score must be a number');
                } else if (score <= 0) {
                    isValid = false;
                    showError(maxScore, 'Maximum score must be greater than 0');
                } else if (score > 1000) {
                    isValid = false;
                    showError(maxScore, 'Maximum score cannot exceed 1000');
                }
                
                // Validate teacher (admin only)
                <?php if ($role == 'admin'): ?>
                    const teacher = form.querySelector('[name="teacher_id"]');
                    if (!teacher.value) {
                        isValid = false;
                        showError(teacher, 'Please select a teacher');
                    }
                <?php endif; ?>
                
                if (!isValid) {
                    e.preventDefault();
                    // Shake form for attention
                    form.classList.add('shake');
                    setTimeout(() => form.classList.remove('shake'), 500);
                    
                    // Scroll to first error
                    const firstError = document.querySelector('.form-control.is-invalid');
                    if (firstError) {
                        firstError.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        firstError.focus();
                    }
                }
            });
        }
        
        function showError(input, message) {
            input.classList.add('is-invalid');
            
            // Create or update error message
            let errorDiv = input.nextElementSibling;
            if (!errorDiv || !errorDiv.classList.contains('error-message')) {
                errorDiv = document.createElement('div');
                errorDiv.className = 'error-message';
                input.parentNode.insertBefore(errorDiv, input.nextElementSibling);
            }
            
            errorDiv.innerHTML = `<i class="fas fa-exclamation-circle"></i> ${message}`;
            errorDiv.style.display = 'flex';
        }
        
        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            // Auto-set min date for due date
            const dueDateInput = document.querySelector('input[name="due_date"]');
            if (dueDateInput) {
                const today = new Date().toISOString().split('T')[0];
                dueDateInput.min = today;
                
                // If due date is in the past, reset to today
                if (dueDateInput.value < today) {
                    dueDateInput.value = today;
                }
            }
            
            // Auto-format max score
            const maxScoreInput = document.querySelector('input[name="max_score"]');
            if (maxScoreInput) {
                maxScoreInput.addEventListener('blur', function() {
                    let value = parseInt(this.value);
                    if (isNaN(value)) {
                        this.value = '100';
                    } else if (value < 1) {
                        this.value = '1';
                    } else if (value > 1000) {
                        this.value = '1000';
                    }
                });
            }
            
            // Trigger initial character count display
            if (titleInput) titleInput.dispatchEvent(new Event('input'));
            if (descriptionInput) descriptionInput.dispatchEvent(new Event('input'));
        });
    </script>
</body>
</html>
<?php
// Close database connection
$conn->close();
?>