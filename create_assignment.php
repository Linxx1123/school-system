
<?php
// create_assignment.php - Create new assignment
require_once 'db.php';

// Check if user is logged in
require_login();

// Get user info from session
$user_id = get_user_id();
$username = get_username();
$full_name = get_full_name();
$role = get_user_role();

// Check if user has permission to create assignments
if (!in_array($role, ['admin', 'teacher'])) {
    header("Location: dashboard.php");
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

// Initialize variables
$errors = [];
$success_message = '';
$form_data = [
    'title' => '',
    'description' => '',
    'subject' => '',
    'class_id' => '',
    'teacher_id' => $role == 'teacher' ? $user_id : '',
    'due_date' => date('Y-m-d', strtotime('+7 days')),
    'max_score' => 100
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
    } elseif (strtotime($form_data['due_date']) < time()) {
        $errors['due_date'] = 'Due date cannot be in the past';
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

    // If no errors, create assignment
    if (empty($errors)) {
        $stmt = $conn->prepare("
            INSERT INTO assignments 
            (title, description, subject, class_id, teacher_id, due_date, max_score, created_at, updated_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
        ");
        
        // Convert empty class_id to NULL
        $class_id = !empty($form_data['class_id']) ? $form_data['class_id'] : NULL;
        
        $stmt->bind_param(
            "sssiisi",
            $form_data['title'],
            $form_data['description'],
            $form_data['subject'],
            $class_id,
            $form_data['teacher_id'],
            $form_data['due_date'],
            $form_data['max_score']
        );

        if ($stmt->execute()) {
            $assignment_id = $conn->insert_id;
            $success_message = "Assignment created successfully!";
            
            // Clear form data on success
            $form_data = [
                'title' => '',
                'description' => '',
                'subject' => '',
                'class_id' => '',
                'teacher_id' => $role == 'teacher' ? $user_id : '',
                'due_date' => date('Y-m-d', strtotime('+7 days')),
                'max_score' => 100
            ];
        } else {
            $errors['database'] = "Failed to create assignment: " . $conn->error;
        }
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Assignment - School Management System</title>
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
            max-width: 1200px;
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
        
        /* Form Container */
        .form-container {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 20px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        
        .form-header {
            background: linear-gradient(135deg, #4361ee, #3a0ca3);
            color: white;
            padding: 1.5rem 2rem;
        }
        
        .form-header h2 {
            margin: 0;
            font-size: 1.5rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .form-body {
            padding: 2rem;
        }
        
        /* Form Grid */
        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        /* Form Groups */
        .form-group {
            margin-bottom: 1.5rem;
        }
        
        .form-group.full-width {
            grid-column: 1 / -1;
        }
        
        .form-label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            color: #2c3e50;
            font-size: 0.95rem;
        }
        
        .form-label .required {
            color: #e74c3c;
        }
        
        .form-label i {
            margin-right: 8px;
            color: #3498db;
        }
        
        /* Form Controls */
        .form-control {
            width: 100%;
            padding: 0.75rem 1rem;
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
        
        .form-control.is-invalid {
            border-color: #e74c3c;
        }
        
        .form-control.is-invalid:focus {
            box-shadow: 0 0 0 3px rgba(231, 76, 60, 0.1);
        }
        
        textarea.form-control {
            min-height: 120px;
            resize: vertical;
        }
        
        /* Error Messages */
        .error-message {
            color: #e74c3c;
            font-size: 0.85rem;
            margin-top: 0.25rem;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .error-message i {
            font-size: 0.8rem;
        }
        
        /* Success Message */
        .success-message {
            background: linear-gradient(135deg, #27ae60, #219653);
            color: white;
            padding: 1rem 1.5rem;
            border-radius: 6px;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 10px;
            animation: slideIn 0.5s ease;
        }
        
        /* Info Box */
        .info-box {
            background: #f8f9fa;
            border-left: 4px solid #3498db;
            padding: 1.5rem;
            border-radius: 0 6px 6px 0;
            margin-bottom: 2rem;
            grid-column: 1 / -1;
        }
        
        .info-box h4 {
            margin-bottom: 0.5rem;
            color: #2c3e50;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .info-box ul {
            padding-left: 1.5rem;
            color: #666;
        }
        
        .info-box li {
            margin-bottom: 0.5rem;
        }
        
        /* Character Counter */
        .char-counter {
            text-align: right;
            font-size: 0.85rem;
            color: #666;
            margin-top: 0.25rem;
        }
        
        .char-counter.near-limit {
            color: #f39c12;
        }
        
        .char-counter.over-limit {
            color: #e74c3c;
        }
        
        /* Buttons */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 0.75rem 1.5rem;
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
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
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
        
        .btn-lg {
            padding: 1rem 2rem;
            font-size: 1.125rem;
        }
        
        .btn-block {
            width: 100%;
            display: flex;
        }
        
        /* Form Actions */
        .form-actions {
            display: flex;
            gap: 1rem;
            justify-content: flex-end;
            padding-top: 2rem;
            border-top: 1px solid #e9ecef;
        }
        
        /* Preview Section */
        .preview-section {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 1.5rem;
            margin-top: 2rem;
            border: 1px dashed #dee2e6;
            display: none;
        }
        
        .preview-section.show {
            display: block;
            animation: fadeIn 0.5s ease;
        }
        
        .preview-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }
        
        .preview-content {
            background: white;
            border-radius: 6px;
            padding: 1.5rem;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }
        
        /* Assignment Preview */
        .assignment-preview {
            max-width: 800px;
            margin: 0 auto;
        }
        
        .preview-title {
            color: #2c3e50;
            font-size: 1.5rem;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #3498db;
        }
        
        .preview-meta {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
            padding: 1rem;
            background: #f8f9fa;
            border-radius: 6px;
        }
        
        .preview-meta-item {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .preview-meta-item i {
            color: #3498db;
            width: 20px;
        }
        
        .preview-description {
            line-height: 1.6;
            color: #555;
        }
        
        /* Alert */
        .alert {
            padding: 1rem 1.5rem;
            border-radius: 6px;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 10px;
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
        
        /* Animations */
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        @keyframes slideIn {
            from { transform: translateY(-20px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
        
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            10%, 30%, 50%, 70%, 90% { transform: translateX(-5px); }
            20%, 40%, 60%, 80% { transform: translateX(5px); }
        }
        
        .shake {
            animation: shake 0.5s ease;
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
        
        /* Responsive Design */
        @media (max-width: 992px) {
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .form-group.full-width {
                grid-column: 1;
            }
        }
        
        @media (max-width: 768px) {
            .container {
                padding: 0 15px;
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
            
            .form-body {
                padding: 1.5rem;
            }
            
            .form-actions {
                flex-direction: column;
            }
            
            .form-actions .btn {
                width: 100%;
            }
            
            .page-header {
                flex-direction: column;
                align-items: stretch;
            }
        }
        
        @media (max-width: 576px) {
            .container {
                padding: 0 10px;
            }
            
            .nav-links {
                flex-direction: column;
                width: 100%;
            }
            
            .nav-links a {
                width: 100%;
                justify-content: center;
            }
            
            .form-header {
                padding: 1rem 1.5rem;
            }
            
            .preview-meta {
                grid-template-columns: 1fr;
            }
        }
        
        @media (max-width: 480px) {
            .logo {
                font-size: 1.25rem;
            }
            
            .logo i {
                font-size: 1.5rem;
            }
            
            .page-header h1 {
                font-size: 1.75rem;
            }
        }
        
        /* Custom Select Styling */
        .select-wrapper {
            position: relative;
        }
        
        .select-wrapper::after {
            content: '\f078';
            font-family: 'Font Awesome 6 Free';
            font-weight: 900;
            position: absolute;
            right: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: #666;
            pointer-events: none;
        }
        
        .select-wrapper select {
            appearance: none;
            padding-right: 3rem;
        }
        
        /* Date Input Styling */
        .date-wrapper {
            position: relative;
        }
        
        .date-wrapper i {
            position: absolute;
            right: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: #666;
            pointer-events: none;
        }
        
        .date-wrapper input[type="date"] {
            padding-right: 3rem;
        }
        
        /* Help Text */
        .help-text {
            font-size: 0.85rem;
            color: #666;
            margin-top: 0.25rem;
        }
        
        /* Badge */
        .badge {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.875rem;
            font-weight: 500;
            text-align: center;
        }
        
        .badge-primary {
            background-color: #d1ecf1;
            color: #0c5460;
        }
        
        .badge-warning {
            background-color: #fff3cd;
            color: #856404;
        }
        
        /* Tooltip */
        .tooltip {
            position: relative;
            display: inline-block;
        }
        
        .tooltip .tooltip-text {
            visibility: hidden;
            width: 200px;
            background-color: #333;
            color: #fff;
            text-align: center;
            border-radius: 6px;
            padding: 5px;
            position: absolute;
            z-index: 1;
            bottom: 125%;
            left: 50%;
            transform: translateX(-50%);
            opacity: 0;
            transition: opacity 0.3s;
            font-size: 0.85rem;
        }
        
        .tooltip:hover .tooltip-text {
            visibility: visible;
            opacity: 1;
        }
        
        /* Loading Overlay */
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(255, 255, 255, 0.9);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 9999;
            display: none;
        }
        
        .loading-overlay.show {
            display: flex;
            animation: fadeIn 0.3s ease;
        }
        
        .loading-spinner {
            width: 50px;
            height: 50px;
            border: 3px solid #f3f3f3;
            border-top: 3px solid #3498db;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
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
                <?php if ($role == 'admin'): ?>
                    <a href="admin_dashboard.php">
                        <i class="fas fa-cogs"></i> Admin
                    </a>
                <?php elseif ($role == 'teacher'): ?>
                    <a href="teacher_dashboard.php">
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
                <h1><i class="fas fa-plus-circle"></i> Create New Assignment</h1>
                <div>
                    <a href="assignment.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i> Back to Assignments
                    </a>
                </div>
            </div>
            
            <!-- Success Message -->
            <?php if ($success_message): ?>
                <div class="success-message">
                    <i class="fas fa-check-circle"></i>
                    <div>
                        <strong>Success!</strong> <?php echo $success_message; ?>
                        <?php if (isset($assignment_id)): ?>
                            <div class="mt-1">
                                <a href="assignment.php?id=<?php echo $assignment_id; ?>" class="btn btn-sm btn-warning">
                                    <i class="fas fa-eye"></i> View Assignment
                                </a>
                                <a href="edit_assignment.php?id=<?php echo $assignment_id; ?>" class="btn btn-sm btn-info">
                                    <i class="fas fa-edit"></i> Edit Assignment
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- Database Error -->
            <?php if (isset($errors['database'])): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $errors['database']; ?>
                </div>
            <?php endif; ?>
            
            <!-- Form Container -->
            <div class="form-container">
                <div class="form-header">
                    <h2><i class="fas fa-file-alt"></i> Assignment Details</h2>
                </div>
                
                <div class="form-body">
                    <!-- Info Box -->
                    <div class="info-box">
                        <h4><i class="fas fa-info-circle"></i> Assignment Creation Tips</h4>
                        <ul>
                            <li>Provide a clear and descriptive title</li>
                            <li>Include detailed instructions and requirements</li>
                            <li>Set realistic due dates and maximum scores</li>
                            <li>Specify the subject to help students organize their work</li>
                            <li>Assign to specific classes or leave blank for all classes</li>
                        </ul>
                    </div>
                    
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
                                       placeholder="Enter assignment title (e.g., 'Math Homework - Chapter 5')"
                                       value="<?php echo htmlspecialchars($form_data['title']); ?>"
                                       maxlength="200"
                                       required>
                                <?php if (isset($errors['title'])): ?>
                                    <div class="error-message">
                                        <i class="fas fa-exclamation-circle"></i> <?php echo $errors['title']; ?>
                                    </div>
                                <?php endif; ?>
                                <div class="char-counter" id="titleCounter">0/200 characters</div>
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
                                <div class="char-counter" id="descriptionCounter">0 characters</div>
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
                                    <span class="badge badge-warning ml-1">Default: 100</span>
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
                        </div>
                        
                        <!-- Form Actions -->
                        <div class="form-actions">
                            <button type="button" class="btn btn-secondary" onclick="window.location.href='all_assignment.php'">
                                <i class="fas fa-times"></i> Cancel
                            </button>
                            <button type="button" class="btn btn-warning" onclick="showPreview()">
                                <i class="fas fa-eye"></i> Preview
                            </button>
                            <button type="submit" class="btn btn-success btn-lg">
                                <i class="fas fa-plus"></i> Create Assignment
                            </button>
                        </div>
                    </form>
                    
                    <!-- Preview Section -->
                    <div class="preview-section" id="previewSection">
                        <div class="preview-header">
                            <h3><i class="fas fa-eye"></i> Assignment Preview</h3>
                            <button type="button" class="btn btn-secondary btn-sm" onclick="hidePreview()">
                                <i class="fas fa-times"></i> Close Preview
                            </button>
                        </div>
                        <div class="preview-content">
                            <div class="assignment-preview" id="assignmentPreview">
                                <!-- Preview content will be inserted here by JavaScript -->
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Loading Overlay -->
            <div class="loading-overlay" id="loadingOverlay">
                <div class="loading-spinner"></div>
            </div>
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
            // Trigger initially
            titleInput.dispatchEvent(new Event('input'));
        }
        
        if (descriptionInput) {
            descriptionInput.addEventListener('input', function() {
                const length = this.value.length;
                descriptionCounter.textContent = `${length} characters`;
                descriptionCounter.className = length > 1000 ? 'char-counter near-limit' : 
                                              length > 2000 ? 'char-counter over-limit' : 'char-counter';
            });
            // Trigger initially
            descriptionInput.dispatchEvent(new Event('input'));
        }
        
        // Preview functionality
        function showPreview() {
            const form = document.getElementById('assignmentForm');
            const previewSection = document.getElementById('previewSection');
            const previewContent = document.getElementById('assignmentPreview');
            
            // Get form values
            const title = form.querySelector('[name="title"]').value || 'Untitled Assignment';
            const description = form.querySelector('[name="description"]').value || 'No description provided.';
            const subject = form.querySelector('[name="subject"]').value || 'General';
            const dueDate = form.querySelector('[name="due_date"]').value;
            const maxScore = form.querySelector('[name="max_score"]').value || '100';
            
            // Get selected class name
            const classSelect = form.querySelector('[name="class_id"]');
            const selectedClass = classSelect ? classSelect.options[classSelect.selectedIndex].text : 'All Classes';
            
            // Format date
            const formattedDate = dueDate ? new Date(dueDate).toLocaleDateString('en-US', {
                weekday: 'long',
                year: 'numeric',
                month: 'long',
                day: 'numeric'
            }) : 'Not set';
            
            // Calculate days until due
            let daysUntilDue = 'N/A';
            if (dueDate) {
                const today = new Date();
                const due = new Date(dueDate);
                const diffTime = due - today;
                const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));
                daysUntilDue = diffDays > 0 ? `${diffDays} days` : 'Today';
            }
            
            // Build preview HTML
            previewContent.innerHTML = `
                <h3 class="preview-title">${escapeHtml(title)}</h3>
                
                <div class="preview-meta">
                    <div class="preview-meta-item">
                        <i class="fas fa-book"></i>
                        <span><strong>Subject:</strong> ${escapeHtml(subject)}</span>
                    </div>
                    <div class="preview-meta-item">
                        <i class="fas fa-school"></i>
                        <span><strong>Class:</strong> ${escapeHtml(selectedClass)}</span>
                    </div>
                    <div class="preview-meta-item">
                        <i class="fas fa-calendar-day"></i>
                        <span><strong>Due Date:</strong> ${formattedDate}</span>
                    </div>
                    <div class="preview-meta-item">
                        <i class="fas fa-clock"></i>
                        <span><strong>Time Remaining:</strong> ${daysUntilDue}</span>
                    </div>
                    <div class="preview-meta-item">
                        <i class="fas fa-chart-bar"></i>
                        <span><strong>Maximum Score:</strong> ${maxScore} points</span>
                    </div>
                    <div class="preview-meta-item">
                        <i class="fas fa-user-tie"></i>
                        <span><strong>Created By:</strong> <?php echo htmlspecialchars($full_name); ?></span>
                    </div>
                </div>
                
                <div class="preview-description">
                    <h4><i class="fas fa-align-left"></i> Description & Instructions:</h4>
                    <div style="white-space: pre-wrap;">${escapeHtml(description)}</div>
                </div>
                
                <div class="alert alert-info mt-3">
                    <i class="fas fa-info-circle"></i>
                    This is a preview of how the assignment will appear to students.
                </div>
            `;
            
            // Show preview
            previewSection.classList.add('show');
            previewSection.scrollIntoView({ behavior: 'smooth' });
        }
        
        function hidePreview() {
            document.getElementById('previewSection').classList.remove('show');
        }
        
        // Helper function to escape HTML
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
        
        // Form validation and submission
        const form = document.getElementById('assignmentForm');
        const loadingOverlay = document.getElementById('loadingOverlay');
        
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
                } else {
                    // Show loading overlay
                    loadingOverlay.classList.add('show');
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
        
        // Auto-set min date for due date
        document.addEventListener('DOMContentLoaded', function() {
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
            
            // Keyboard shortcuts
            document.addEventListener('keydown', function(e) {
                // Ctrl+Enter to submit form
                if (e.ctrlKey && e.key === 'Enter') {
                    e.preventDefault();
                    form.querySelector('button[type="submit"]').click();
                }
                
                // Ctrl+P for preview
                if (e.ctrlKey && e.key === 'p') {
                    e.preventDefault();
                    showPreview();
                }
                
                // Escape to close preview
                if (e.key === 'Escape') {
                    hidePreview();
                }
            });
            
            // Auto-save draft (every 30 seconds)
            let autoSaveTimer;
            const formInputs = form.querySelectorAll('input, textarea, select');
            
            formInputs.forEach(input => {
                input.addEventListener('input', function() {
                    clearTimeout(autoSaveTimer);
                    autoSaveTimer = setTimeout(saveDraft, 30000);
                });
            });
            
            function saveDraft() {
                const draft = {};
                formInputs.forEach(input => {
                    draft[input.name] = input.value;
                });
                localStorage.setItem('assignment_draft', JSON.stringify(draft));
                console.log('Draft saved');
            }
            
            // Load draft on page load
            const savedDraft = localStorage.getItem('assignment_draft');
            if (savedDraft) {
                try {
                    const draft = JSON.parse(savedDraft);
                    if (confirm('You have a saved draft. Load it?')) {
                        formInputs.forEach(input => {
                            if (draft[input.name] !== undefined) {
                                input.value = draft[input.name];
                                // Trigger input events for counters
                                input.dispatchEvent(new Event('input'));
                            }
                        });
                    }
                } catch (e) {
                    console.error('Error loading draft:', e);
                }
            }
            
            // Clear draft on successful submission
            if (<?php echo $success_message ? 'true' : 'false'; ?>) {
                localStorage.removeItem('assignment_draft');
            }
        });
    </script>
</body>
</html>
