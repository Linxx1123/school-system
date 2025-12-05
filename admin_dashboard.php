<?php
// admin_dashboard.php
require_once 'db.php';

// Check if user is logged in and is admin
require_login();
check_role(['admin']);

// Get user info from session
$user_id = get_user_id();
$username = get_username();
$full_name = get_full_name();
$role = get_user_role();

// Initialize messages
$success_message = '';
$error_message = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Assign teacher to class
    if (isset($_POST['assign_teacher'])) {
        $teacher_id = sanitize_input($_POST['teacher_id']);
        $class_id = sanitize_input($_POST['class_id']);
        
        $stmt = $conn->prepare("UPDATE classes SET teacher_id = ? WHERE id = ?");
        $stmt->bind_param("ii", $teacher_id, $class_id);
        if ($stmt->execute()) {
            $success_message = "Teacher assigned to class successfully!";
        } else {
            $error_message = "Failed to assign teacher to class: " . $conn->error;
        }
        $stmt->close();
    }
    
    // Update notification
    if (isset($_POST['update_notification'])) {
        $notification_id = sanitize_input($_POST['notification_id']);
        $title = sanitize_input($_POST['title']);
        $message = sanitize_input($_POST['message']);
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        
        $stmt = $conn->prepare("UPDATE notifications SET title = ?, message = ?, is_active = ?, updated_at = NOW() WHERE id = ?");
        $stmt->bind_param("ssii", $title, $message, $is_active, $notification_id);
        if ($stmt->execute()) {
            $success_message = "Notification updated successfully!";
        } else {
            $error_message = "Failed to update notification: " . $conn->error;
        }
        $stmt->close();
    }
    
    // Add new notification
    if (isset($_POST['add_notification'])) {
        $title = sanitize_input($_POST['new_title']);
        $message = sanitize_input($_POST['new_message']);
        $is_active = isset($_POST['new_is_active']) ? 1 : 0;
        
        $stmt = $conn->prepare("INSERT INTO notifications (title, message, is_active, created_by) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssii", $title, $message, $is_active, $user_id);
        if ($stmt->execute()) {
            $success_message = "Notification added successfully!";
        } else {
            $error_message = "Failed to add notification: " . $conn->error;
        }
        $stmt->close();
    }
    
    // Delete notification
    if (isset($_POST['delete_notification'])) {
        $notification_id = sanitize_input($_POST['notification_id']);
        
        $stmt = $conn->prepare("DELETE FROM notifications WHERE id = ?");
        $stmt->bind_param("i", $notification_id);
        if ($stmt->execute()) {
            $success_message = "Notification deleted successfully!";
        } else {
            $error_message = "Failed to delete notification: " . $conn->error;
        }
        $stmt->close();
    }
}

// Get statistics
$stats = [];

// Total users
$result = $conn->query("SELECT COUNT(*) as total FROM users WHERE is_active = 1");
$stats['total_users'] = $result ? $result->fetch_assoc()['total'] : 0;

// Total students
$result = $conn->query("SELECT COUNT(*) as total FROM students");
$stats['total_students'] = $result ? $result->fetch_assoc()['total'] : 0;

// Total teachers
$result = $conn->query("SELECT COUNT(*) as total FROM teachers");
$stats['total_teachers'] = $result ? $result->fetch_assoc()['total'] : 0;

// Total classes
$result = $conn->query("SELECT COUNT(*) as total FROM classes");
$stats['total_classes'] = $result ? $result->fetch_assoc()['total'] : 0;

// Total assignments
$result = $conn->query("SELECT COUNT(*) as total FROM assignments");
$stats['total_assignments'] = $result ? $result->fetch_assoc()['total'] : 0;

// Total notifications
$result = $conn->query("SELECT COUNT(*) as total FROM notifications");
$stats['total_notifications'] = $result ? $result->fetch_assoc()['total'] : 0;

// Recent login attempts
$result = $conn->query("SELECT * FROM login_logs ORDER BY attempt_time DESC LIMIT 10");
$recent_logins = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];

// Get active users
$result = $conn->query("SELECT username, full_name, role, last_login FROM users WHERE is_active = 1 ORDER BY created_at DESC LIMIT 10");
$active_users = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];

// Get teachers for assignment (with user info)
$teachers = $conn->query("
    SELECT t.id, u.full_name 
    FROM teachers t 
    JOIN users u ON t.user_id = u.id 
    ORDER BY u.full_name
");
$teachers_list = $teachers ? $teachers->fetch_all(MYSQLI_ASSOC) : [];

// Get classes for assignment (with teacher info)
$classes = $conn->query("
    SELECT c.id, c.class_name, u.full_name as teacher_name 
    FROM classes c 
    LEFT JOIN teachers t ON c.teacher_id = t.id 
    LEFT JOIN users u ON t.user_id = u.id 
    ORDER BY c.class_name
");
$classes_list = $classes ? $classes->fetch_all(MYSQLI_ASSOC) : [];

// Get notifications (with creator info)
$notifications = $conn->query("
    SELECT n.*, u.full_name as created_by_name 
    FROM notifications n 
    LEFT JOIN users u ON n.created_by = u.id 
    ORDER BY n.created_at DESC LIMIT 10
");
$notifications_list = $notifications ? $notifications->fetch_all(MYSQLI_ASSOC) : [];

// Get recent assignments (with teacher and class info)
$assignments = $conn->query("
    SELECT a.*, 
           u.full_name as teacher_name,
           c.class_name
    FROM assignments a 
    JOIN users u ON a.teacher_id = u.id 
    LEFT JOIN classes c ON a.class_id = c.id 
    ORDER BY a.due_date DESC LIMIT 10
");
$assignments_list = $assignments ? $assignments->fetch_all(MYSQLI_ASSOC) : [];

// Get unassigned classes
$unassigned_classes = $conn->query("SELECT COUNT(*) as count FROM classes WHERE teacher_id IS NULL OR teacher_id = 0");
$unassigned_count = $unassigned_classes ? $unassigned_classes->fetch_assoc()['count'] : 0;

// Get assignment submissions count
$submissions_result = $conn->query("SELECT COUNT(*) as count FROM assignment_submissions");
$total_submissions = $submissions_result ? $submissions_result->fetch_assoc()['count'] : 0;

// Get pending submissions (not graded)
$pending_result = $conn->query("SELECT COUNT(*) as count FROM assignment_submissions WHERE score IS NULL");
$pending_submissions = $pending_result ? $pending_result->fetch_assoc()['count'] : 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - School Management System</title>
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
        
        /* Dashboard Header */
        .dashboard-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            flex-wrap: wrap;
            gap: 16px;
        }
        
        .dashboard-header h1 {
            margin: 0;
            color: #2c3e50;
            font-size: 1.8rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .welcome-message {
            background: linear-gradient(135deg, #4361ee, #3a0ca3);
            color: white;
            padding: 12px 16px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            gap: 10px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }
        
        /* Quick Stats */
        .quick-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }
        
        .quick-stat {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            display: flex;
            align-items: center;
            gap: 15px;
            transition: all 0.3s ease;
        }
        
        .quick-stat:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.12);
        }
        
        .quick-stat-icon {
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, #4361ee, #3a0ca3);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
        }
        
        .quick-stat-content h4 {
            margin: 0;
            color: #2c3e50;
            font-size: 1.5rem;
            font-weight: 600;
        }
        
        .quick-stat-content p {
            margin: 5px 0 0 0;
            color: #6c757d;
            font-size: 0.85rem;
        }
        
        /* Progress Container */
        .progress-container {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            margin-bottom: 24px;
        }
        
        .progress-container h3 {
            margin-bottom: 16px;
            color: #2c3e50;
            font-size: 1.2rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .progress-bar {
            height: 10px;
            background: #e9ecef;
            border-radius: 5px;
            overflow: hidden;
            margin: 12px 0;
        }
        
        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #27ae60, #2ecc71);
            border-radius: 5px;
            transition: width 0.5s ease;
        }
        
        /* Dashboard Cards */
        .dashboard-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 32px;
        }
        
        .card {
            background: white;
            border-radius: 8px;
            padding: 24px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            position: relative;
            transition: all 0.3s ease;
        }
        
        .card-highlight {
            border-left: 4px solid #3498db;
        }
        
        .card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.12);
        }
        
        .card-icon {
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, #3498db, #2980b9);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
            margin-bottom: 16px;
        }
        
        .card-title {
            color: #6c757d;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 8px;
        }
        
        .card-value {
            color: #2c3e50;
            font-size: 2.2rem;
            font-weight: 700;
            margin-bottom: 8px;
        }
        
        .card-footer {
            color: #95a5a6;
            font-size: 0.85rem;
        }
        
        .stat-badge {
            position: absolute;
            top: 15px;
            right: 15px;
            background: linear-gradient(135deg, #e74c3c, #c0392b);
            color: white;
            border-radius: 50%;
            width: 28px;
            height: 28px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8rem;
            font-weight: bold;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.2);
        }
        
        /* Tabs */
        .tabs {
            display: flex;
            gap: 8px;
            margin-bottom: 24px;
            flex-wrap: wrap;
            border-bottom: 1px solid #dee2e6;
            padding-bottom: 1px;
        }
        
        .tab-btn {
            padding: 12px 20px;
            background-color: #f8f9fa;
            border: 1px solid #dee2e6;
            border-bottom: none;
            border-radius: 8px 8px 0 0;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: 600;
            color: #495057;
            font-size: 0.95rem;
            white-space: nowrap;
        }
        
        .tab-btn:hover {
            background-color: #e9ecef;
            transform: translateY(-1px);
        }
        
        .tab-btn.active {
            background-color: white;
            border-bottom: 3px solid #3498db;
            color: #3498db;
            box-shadow: 0 -2px 5px rgba(0, 0, 0, 0.05);
        }
        
        .tab-content {
            display: none;
            animation: fadeIn 0.5s ease;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .tab-content.active {
            display: block;
        }
        
        /* Form Elements */
        .form-container {
            background: white;
            border-radius: 8px;
            padding: 24px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            margin-bottom: 24px;
        }
        
        .form-container h3 {
            margin-bottom: 20px;
            color: #2c3e50;
            font-size: 1.3rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .form-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }
        
        @media (min-width: 768px) {
            .form-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #495057;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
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
        
        .form-control-sm {
            padding: 6px 10px;
            font-size: 0.9rem;
        }
        
        textarea.form-control {
            min-height: 100px;
            resize: vertical;
        }
        
        select.form-control {
            background-color: white;
            cursor: pointer;
        }
        
        .checkbox-label {
            display: flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            font-weight: normal;
            margin-bottom: 0;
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
        
        .btn-outline-primary {
            background: transparent;
            border: 1px solid #3498db;
            color: #3498db;
        }
        
        .btn-outline-primary:hover {
            background: #3498db;
            color: white;
        }
        
        /* Table */
        .table-container {
            background: white;
            border-radius: 8px;
            padding: 24px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            margin-bottom: 24px;
        }
        
        .table-container h3 {
            margin-bottom: 16px;
            color: #2c3e50;
            font-size: 1.2rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .table-responsive {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            margin-bottom: 20px;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 800px;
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
        
        /* Badges */
        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 0.8rem;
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
        
        .badge-secondary {
            background-color: #e2e3e5;
            color: #383d41;
        }
        
        .badge-info {
            background-color: #d1ecf1;
            color: #0c5460;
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
        
        .empty-state h4 {
            margin-bottom: 8px;
            font-size: 1.3rem;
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
        .d-none { display: none; }
        .align-items-center { align-items: center; }
        .justify-content-between { justify-content: space-between; }
        .justify-content-end { justify-content: flex-end; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .text-muted { color: #666; }
        .gap-1 { gap: 8px; }
        .gap-2 { gap: 16px; }
        .mt-2 { margin-top: 16px; }
        .mt-3 { margin-top: 24px; }
        .mt-4 { margin-top: 32px; }
        .mb-2 { margin-bottom: 16px; }
        .mb-3 { margin-bottom: 24px; }
        .mb-4 { margin-bottom: 32px; }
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
            
            .dashboard-header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .welcome-message {
                width: 100%;
            }
            
            .quick-stats {
                grid-template-columns: 1fr;
            }
            
            .dashboard-cards {
                grid-template-columns: 1fr;
            }
            
            .tabs {
                overflow-x: auto;
                padding-bottom: 5px;
            }
            
            .tab-btn {
                white-space: nowrap;
                padding: 10px 15px;
                font-size: 0.9rem;
            }
            
            .empty-state {
                padding: 30px 15px;
            }
            
            .empty-state i {
                font-size: 2.5rem;
            }
            
            .action-buttons {
                flex-direction: column;
            }
            
            .action-buttons .btn {
                width: 100%;
                justify-content: center;
            }
        }
        
        /* Tablet (768px - 992px) */
        @media (min-width: 768px) and (max-width: 992px) {
            .dashboard-cards {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .quick-stats {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        
        /* Desktop (min-width: 992px) */
        @media (min-width: 992px) {
            .container {
                padding: 0 24px;
            }
            
            .dashboard-cards {
                grid-template-columns: repeat(3, 2fr);
            }
            
            .quick-stats {
                grid-template-columns: repeat(4, 1fr);
            }
        }
        
        /* Large Desktop (min-width: 1200px) */
        @media (min-width: 1200px) {
            .container {
                max-width: 1400px;
            }
            
            .dashboard-cards {
                grid-template-columns: repeat(6, 1fr);
            }
        }
    </style>
</head>
<body>
    <!-- Header -->
    <header>
        <div class="container header-container">
            <div class="logo">
                <i class="fas fa-graduation-cap"></i>
                <span>School Management System</span>
            </div>
            <nav class="nav-links">
                <div class="user-info">
                    <i class="fas fa-user-shield"></i>
                    <span><?php echo htmlspecialchars($full_name); ?> (Admin)</span>
                </div>
                <a href="dashboard.php">
                    <i class="fas fa-home"></i> Dashboard
                </a>
                <a href="create_assignment.php">
                    <i class="fas fa-tasks"></i> Create Assignment
                </a>
                <a href="logout.php" onclick="return confirm('Are you sure you want to logout?')">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </nav>
        </div>
    </header>

    <main>
        <div class="container">
            <!-- Success/Error Messages -->
            <?php if (!empty($success_message)): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> <?php echo $success_message; ?>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($error_message)): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $error_message; ?>
                </div>
            <?php endif; ?>

            <!-- Dashboard Header -->
            <div class="dashboard-header">
                <h1>
                    <i class="fas fa-tachometer-alt"></i> Admin Dashboard
                </h1>
                <div class="welcome-message">
                    <i class="fas fa-user-circle"></i>
                    <div>
                        <strong>Welcome, <?php echo htmlspecialchars($full_name); ?>!</strong>
                        <small>Last login: <?php echo isset($_SESSION['last_login']) ? htmlspecialchars($_SESSION['last_login']) : 'First time'; ?></small>
                    </div>
                </div>
            </div>
            
            <!-- Quick Stats -->
            <div class="quick-stats">
                <div class="quick-stat">
                    <div class="quick-stat-icon">
                        <i class="fas fa-file-import"></i>
                    </div>
                    <div class="quick-stat-content">
                        <h4><?php echo $total_submissions; ?></h4>
                        <p>Total Submissions</p>
                    </div>
                </div>
                <div class="quick-stat">
                    <div class="quick-stat-icon">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="quick-stat-content">
                        <h4><?php echo $pending_submissions; ?></h4>
                        <p>Pending Grading</p>
                    </div>
                </div>
                <div class="quick-stat">
                    <div class="quick-stat-icon">
                        <i class="fas fa-school"></i>
                    </div>
                    <div class="quick-stat-content">
                        <h4><?php echo $unassigned_count; ?></h4>
                        <p>Unassigned Classes</p>
                    </div>
                </div>
                <div class="quick-stat">
                    <div class="quick-stat-icon">
                        <i class="fas fa-bell"></i>
                    </div>
                    <div class="quick-stat-content">
                        <h4><?php echo $stats['total_notifications']; ?></h4>
                        <p>Active Notifications</p>
                    </div>
                </div>
            </div>
            
            <!-- Assignment Progress -->
            <?php if ($total_submissions > 0): ?>
            <div class="progress-container">
                <h3><i class="fas fa-chart-line"></i> Assignment Progress</h3>
                <p>Grading Completion: <?php echo $total_submissions - $pending_submissions; ?> of <?php echo $total_submissions; ?> assignments graded</p>
                <div class="progress-bar">
                    <div class="progress-fill" style="width: <?php echo $total_submissions > 0 ? (($total_submissions - $pending_submissions) / $total_submissions * 100) : 0; ?>%"></div>
                </div>
                <div class="d-flex justify-content-between">
                    <span><?php echo $total_submissions > 0 ? round(($total_submissions - $pending_submissions) / $total_submissions * 100, 1) : 0; ?>% Complete</span>
                    <span><?php echo $pending_submissions; ?> Pending</span>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Dashboard Cards -->
            <div class="dashboard-cards">
                <div class="card card-highlight">
                    <div class="card-icon">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="card-title">Total Users</div>
                    <div class="card-value"><?php echo $stats['total_users']; ?></div>
                    <div class="card-footer">Active accounts</div>
                </div>
                
                <div class="card card-highlight">
                    <div class="card-icon">
                        <i class="fas fa-user-graduate"></i>
                    </div>
                    <div class="card-title">Total Students</div>
                    <div class="card-value"><?php echo $stats['total_students']; ?></div>
                    <div class="card-footer">Enrolled students</div>
                </div>
                
                <div class="card card-highlight">
                    <div class="card-icon">
                        <i class="fas fa-chalkboard-teacher"></i>
                    </div>
                    <div class="card-title">Total Teachers</div>
                    <div class="card-value"><?php echo $stats['total_teachers']; ?></div>
                    <div class="card-footer">Teaching staff</div>
                </div>
                
                <div class="card card-highlight">
                    <div class="card-icon">
                        <i class="fas fa-school"></i>
                    </div>
                    <div class="card-title">Total Classes</div>
                    <div class="card-value"><?php echo $stats['total_classes']; ?></div>
                    <div class="card-footer">Available classes</div>
                    <?php if ($unassigned_count > 0): ?>
                        <div class="stat-badge" title="<?php echo $unassigned_count; ?> unassigned classes">
                            <?php echo $unassigned_count; ?>
                        </div>
                    <?php endif; ?>
                </div>
                
                <div class="card card-highlight">
                    <div class="card-icon">
                        <i class="fas fa-tasks"></i>
                    </div>
                    <div class="card-title">Total Assignments</div>
                    <div class="card-value"><?php echo $stats['total_assignments']; ?></div>
                    <div class="card-footer">Active assignments</div>
                </div>
                
                <div class="card card-highlight">
                    <div class="card-icon">
                        <i class="fas fa-bell"></i>
                    </div>
                    <div class="card-title">Total Notifications</div>
                    <div class="card-value"><?php echo $stats['total_notifications']; ?></div>
                    <div class="card-footer">System notifications</div>
                </div>
            </div>
            
            <!-- Management Tabs -->
            <div class="tabs" id="managementTabs">
                <button class="tab-btn active" onclick="switchTab('assignTeacher')">
                    <i class="fas fa-user-plus"></i> Assign Teachers
                </button>
                <button class="tab-btn" onclick="switchTab('editNotifications')">
                    <i class="fas fa-edit"></i> Manage Notifications
                </button>
                <button class="tab-btn" onclick="switchTab('viewAssignments')">
                    <i class="fas fa-eye"></i> View Assignments
                </button>
                <button class="tab-btn" onclick="switchTab('recentLogins')">
                    <i class="fas fa-history"></i> Recent Logins
                </button>
                <button class="tab-btn" onclick="switchTab('activeUsers')">
                    <i class="fas fa-user-check"></i> Active Users
                </button>
            </div>
            
            <!-- Assign Teacher to Class Tab -->
            <div id="assignTeacher" class="tab-content active">
                <div class="form-container">
                    <h3><i class="fas fa-user-plus"></i> Assign Teacher to Class</h3>
                    <form method="POST" action="">
                        <div class="form-grid">
                            <div class="form-group">
                                <label for="teacher_id"><i class="fas fa-chalkboard-teacher"></i> Select Teacher</label>
                                <select id="teacher_id" name="teacher_id" required class="form-control">
                                    <option value="">Choose a teacher...</option>
                                    <?php if (!empty($teachers_list)): ?>
                                        <?php foreach ($teachers_list as $teacher): ?>
                                            <option value="<?php echo htmlspecialchars($teacher['id']); ?>">
                                                <?php echo htmlspecialchars($teacher['full_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <option value="" disabled>No teachers found</option>
                                    <?php endif; ?>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label for="class_id"><i class="fas fa-school"></i> Select Class</label>
                                <select id="class_id" name="class_id" required class="form-control">
                                    <option value="">Choose a class...</option>
                                    <?php if (!empty($classes_list)): ?>
                                        <?php foreach ($classes_list as $class): ?>
                                            <option value="<?php echo htmlspecialchars($class['id']); ?>">
                                                <?php echo htmlspecialchars($class['class_name']); ?>
                                                <?php if (!empty($class['teacher_name'])): ?>
                                                    (Current: <?php echo htmlspecialchars($class['teacher_name']); ?>)
                                                <?php endif; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <option value="" disabled>No classes found</option>
                                    <?php endif; ?>
                                </select>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <button type="submit" name="assign_teacher" class="btn btn-primary">
                                <i class="fas fa-save"></i> Assign Teacher
                            </button>
                            <button type="reset" class="btn btn-secondary">
                                <i class="fas fa-redo"></i> Reset
                            </button>
                        </div>
                    </form>
                </div>
                
                <!-- Current Class Assignments -->
                <div class="table-container mt-4">
                    <h3><i class="fas fa-list"></i> Current Class Assignments</h3>
                    <?php if (empty($classes_list)): ?>
                        <div class="empty-state">
                            <i class="fas fa-school"></i>
                            <h4>No Classes Found</h4>
                            <p>There are no classes in the system yet.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Class Name</th>
                                        <th>Assigned Teacher</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($classes_list as $class): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($class['class_name']); ?></td>
                                            <td>
                                                <?php if (!empty($class['teacher_name'])): ?>
                                                    <span class="badge badge-success">
                                                        <i class="fas fa-check"></i> <?php echo htmlspecialchars($class['teacher_name']); ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge badge-warning">
                                                        <i class="fas fa-exclamation-triangle"></i> Not Assigned
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if (!empty($class['teacher_name'])): ?>
                                                    <span class="badge badge-success">Assigned</span>
                                                <?php else: ?>
                                                    <span class="badge badge-danger">Unassigned</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="action-buttons">
                                                    <button onclick="assignToClass(<?php echo $class['id']; ?>)" 
                                                            class="btn btn-primary btn-sm">
                                                        <i class="fas fa-user-plus"></i> Assign
                                                    </button>
                                                    <?php if (!empty($class['teacher_name'])): ?>
                                                        <button onclick="removeAssignment(<?php echo $class['id']; ?>)" 
                                                                class="btn btn-danger btn-sm">
                                                            <i class="fas fa-user-minus"></i> Remove
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Manage Notifications Tab -->
            <div id="editNotifications" class="tab-content">
                <div class="form-container">
                    <h3><i class="fas fa-plus-circle"></i> Add New Notification</h3>
                    <form method="POST" action="">
                        <div class="form-group">
                            <label for="new_title"><i class="fas fa-heading"></i> Notification Title</label>
                            <input type="text" id="new_title" name="new_title" required 
                                   placeholder="Enter notification title..." class="form-control">
                        </div>
                        
                        <div class="form-group">
                            <label for="new_message"><i class="fas fa-comment-alt"></i> Notification Message</label>
                            <textarea id="new_message" name="new_message" required 
                                      placeholder="Enter notification message..." class="form-control" rows="4"></textarea>
                        </div>
                        
                        <div class="form-group">
                            <label class="checkbox-label">
                                <input type="checkbox" name="new_is_active" checked> 
                                <i class="fas fa-toggle-on"></i> Active Notification
                            </label>
                        </div>
                        
                        <div class="form-group">
                            <button type="submit" name="add_notification" class="btn btn-success">
                                <i class="fas fa-plus"></i> Add Notification
                            </button>
                            <button type="reset" class="btn btn-secondary">
                                <i class="fas fa-redo"></i> Clear Form
                            </button>
                        </div>
                    </form>
                </div>
                
                <!-- Edit Existing Notifications -->
                <?php if (!empty($notifications_list)): ?>
                    <div class="table-container mt-4">
                        <h3><i class="fas fa-edit"></i> Manage Notifications</h3>
                        <div class="table-responsive">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Title</th>
                                        <th>Message</th>
                                        <th>Status</th>
                                        <th>Created By</th>
                                        <th>Created</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($notifications_list as $notification): ?>
                                    <tr>
                                        <form method="POST" action="">
                                            <input type="hidden" name="notification_id" value="<?php echo htmlspecialchars($notification['id']); ?>">
                                            <td>
                                                <input type="text" name="title" value="<?php echo htmlspecialchars($notification['title']); ?>" 
                                                       class="form-control-sm form-control" required>
                                            </td>
                                            <td>
                                                <textarea name="message" class="form-control-sm form-control" required 
                                                          rows="2" style="min-width: 200px;"><?php echo htmlspecialchars($notification['message']); ?></textarea>
                                            </td>
                                            <td>
                                                <select name="is_active" class="form-control-sm form-control">
                                                    <option value="1" <?php echo isset($notification['is_active']) && $notification['is_active'] ? 'selected' : ''; ?>>Active</option>
                                                    <option value="0" <?php echo !isset($notification['is_active']) || !$notification['is_active'] ? 'selected' : ''; ?>>Inactive</option>
                                                </select>
                                            </td>
                                            <td><?php echo htmlspecialchars($notification['created_by_name'] ?? 'System'); ?></td>
                                            <td><?php echo date('M d, Y', strtotime($notification['created_at'])); ?></td>
                                            <td>
                                                <div class="action-buttons">
                                                    <button type="submit" name="update_notification" class="btn btn-primary btn-sm" title="Update">
                                                        <i class="fas fa-save"></i>
                                                    </button>
                                                    <button type="submit" name="delete_notification" class="btn btn-danger btn-sm" 
                                                            onclick="return confirm('Are you sure you want to delete this notification?')" title="Delete">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </form>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="table-container mt-4">
                        <div class="empty-state">
                            <i class="fas fa-bell-slash"></i>
                            <h4>No Notifications</h4>
                            <p>There are no notifications in the system yet. Add one above!</p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- View Assignments Tab -->
            <div id="viewAssignments" class="tab-content">
                <?php if (!empty($assignments_list)): ?>
                    <div class="table-container">
                        <h3><i class="fas fa-tasks"></i> Recent Assignments</h3>
                        <div class="table-responsive">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Assignment Title</th>
                                        <th>Class</th>
                                        <th>Teacher</th>
                                        <th>Due Date</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($assignments_list as $assignment): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($assignment['title']); ?></td>
                                            <td><?php echo htmlspecialchars($assignment['class_name'] ?? 'General'); ?></td>
                                            <td><?php echo htmlspecialchars($assignment['teacher_name']); ?></td>
                                            <td>
                                                <?php echo date('M d, Y', strtotime($assignment['due_date'])); ?>
                                                <?php if (strtotime($assignment['due_date']) < time()): ?>
                                                    <span class="badge badge-danger ml-2">Overdue</span>
                                                <?php elseif (strtotime($assignment['due_date']) < strtotime('+3 days')): ?>
                                                    <span class="badge badge-warning ml-2">Due Soon</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if (isset($assignment['is_active']) && $assignment['is_active']): ?>
                                                    <span class="badge badge-success">Active</span>
                                                <?php else: ?>
                                                    <span class="badge badge-secondary">Inactive</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="action-buttons">
                                                    <a href="assignment.php?id=<?php echo $assignment['id']; ?>" 
                                                       class="btn btn-info btn-sm" title="View">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                    <a href="edit_assignment.php?id=<?php echo $assignment['id']; ?>" 
                                                       class="btn btn-warning btn-sm" title="Edit">
                                                        <i class="fas fa-edit"></i>
                                                    </a>
                                                    <a href="grade_assignment.php?id=<?php echo $assignment['id']; ?>" 
                                                       class="btn btn-success btn-sm" title="Grade">
                                                        <i class="fas fa-check-circle"></i>
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <div class="text-right mt-3">
                            <a href="all_assignment.php" class="btn btn-primary">
                                <i class="fas fa-list"></i> View All Assignments
                            </a>
                            <a href="assignment_submissions.php" class="btn btn-info">
                                <i class="fas fa-file-import"></i> View Submissions
                            </a>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="table-container">
                        <div class="empty-state">
                            <i class="fas fa-tasks"></i>
                            <h4>No Assignments</h4>
                            <p>There are no assignments in the system yet.</p>
                            <a href="setup_assignment.php" class="btn btn-primary mt-2">
                                <i class="fas fa-plus"></i> Create Assignment
                            </a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Recent Login Attempts Tab -->
            <div id="recentLogins" class="tab-content">
                <?php if (!empty($recent_logins)): ?>
                    <div class="table-container">
                        <h3><i class="fas fa-history"></i> Recent Login Attempts</h3>
                        <div class="table-responsive">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Username</th>
                                        <th>IP Address</th>
                                        <th>Status</th>
                                        <th>Time</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recent_logins as $login): ?>
                                        <tr>
                                            <td>
                                                <i class="fas fa-user"></i>
                                                <?php echo htmlspecialchars($login['username']); ?>
                                            </td>
                                            <td>
                                                <i class="fas fa-network-wired"></i>
                                                <?php echo htmlspecialchars($login['ip_address']); ?>
                                            </td>
                                            <td>
                                                <span class="d-flex align-items-center gap-2">
                                                    <?php if ($login['status'] === 'SUCCESS'): ?>
                                                        <i class="fas fa-check-circle" style="color: #28a745;"></i>
                                                        <span class="badge badge-success">Success</span>
                                                    <?php else: ?>
                                                        <i class="fas fa-times-circle" style="color: #dc3545;"></i>
                                                        <span class="badge badge-danger">Failed</span>
                                                    <?php endif; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <i class="fas fa-clock"></i>
                                                <?php echo date('M d, Y H:i:s', strtotime($login['attempt_time'])); ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="table-container">
                        <div class="empty-state">
                            <i class="fas fa-history"></i>
                            <h4>No Login Logs</h4>
                            <p>There are no recent login attempts recorded.</p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Active Users Tab -->
            <div id="activeUsers" class="tab-content">
                <?php if (!empty($active_users)): ?>
                    <div class="table-container">
                        <h3><i class="fas fa-user-check"></i> Recent Active Users</h3>
                        <div class="table-responsive">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Username</th>
                                        <th>Full Name</th>
                                        <th>Role</th>
                                        <th>Last Login</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($active_users as $user): ?>
                                        <tr>
                                            <td>
                                                <i class="fas fa-user"></i>
                                                <?php echo htmlspecialchars($user['username']); ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($user['full_name']); ?></td>
                                            <td>
                                                <?php 
                                                $role_colors = [
                                                    'admin' => 'danger',
                                                    'teacher' => 'warning',
                                                    'student' => 'success',
                                                    'parent' => 'info'
                                                ];
                                                $color = $role_colors[$user['role']] ?? 'secondary';
                                                ?>
                                                <span class="badge badge-<?php echo $color; ?>">
                                                    <i class="fas fa-user-tag"></i>
                                                    <?php echo htmlspecialchars(ucfirst($user['role'])); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($user['last_login']): ?>
                                                    <i class="fas fa-sign-in-alt"></i>
                                                    <?php echo date('M d, Y H:i', strtotime($user['last_login'])); ?>
                                                    <?php 
                                                        $days_ago = floor((time() - strtotime($user['last_login'])) / (60 * 60 * 24));
                                                        if ($days_ago > 30) {
                                                            echo '<span class="badge badge-warning ml-2">' . $days_ago . ' days ago</span>';
                                                        } elseif ($days_ago > 7) {
                                                            echo '<span class="badge badge-info ml-2">' . $days_ago . ' days ago</span>';
                                                        }
                                                    ?>
                                                <?php else: ?>
                                                    <span class="badge badge-secondary">
                                                        <i class="fas fa-ban"></i> Never
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="table-container">
                        <div class="empty-state">
                            <i class="fas fa-users"></i>
                            <h4>No Active Users</h4>
                            <p>There are no active users in the system.</p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <footer>
        <div class="container">
            <p>&copy; <?php echo date('Y'); ?> School Management System. All rights reserved.</p>
            <p style="font-size: 0.9rem; margin-top: 0.5rem;">
                <i class="fas fa-user-shield"></i>
                Logged in as: <strong><?php echo htmlspecialchars($full_name); ?></strong> 
                (<?php echo htmlspecialchars($role); ?>)
            </p>
        </div>
    </footer>

    <script>
        // Tab switching functionality
        function switchTab(tabName) {
            // Hide all tab contents
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.remove('active');
            });
            
            // Remove active class from all tab buttons
            document.querySelectorAll('.tab-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            
            // Show selected tab content
            document.getElementById(tabName).classList.add('active');
            
            // Add active class to clicked tab button
            event.currentTarget.classList.add('active');
            
            // Update URL hash
            window.location.hash = tabName;
            
            // Store active tab in sessionStorage
            sessionStorage.setItem('activeTab', tabName);
        }
        
        // Function to pre-select class for assignment
        function assignToClass(classId) {
            document.getElementById('class_id').value = classId;
            document.getElementById('class_id').focus();
            
            // Switch to assign teacher tab
            switchTab('assignTeacher');
            
            // Scroll to form
            document.getElementById('assignTeacher').scrollIntoView({ behavior: 'smooth' });
        }
        
        // Function to remove teacher assignment
        function removeAssignment(classId) {
            if (confirm('Are you sure you want to remove the teacher from this class?')) {
                // Send AJAX request to remove assignment
                fetch('remove_assignment.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'class_id=' + classId
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert('Teacher removed successfully!');
                        location.reload();
                    } else {
                        alert('Error: ' + data.message);
                    }
                })
                .catch(error => {
                    alert('Network error: ' + error.message);
                });
            }
        }
        
        // Initialize the dashboard
        document.addEventListener('DOMContentLoaded', function() {
            // Set active tab based on sessionStorage or URL hash
            const savedTab = sessionStorage.getItem('activeTab');
            const hash = window.location.hash.substring(1);
            const validTabs = ['assignTeacher', 'editNotifications', 'viewAssignments', 'recentLogins', 'activeUsers'];
            
            let activeTab = 'assignTeacher'; // Default
            
            if (savedTab && validTabs.includes(savedTab)) {
                activeTab = savedTab;
            } else if (hash && validTabs.includes(hash)) {
                activeTab = hash;
            }
            
            // Activate the tab
            document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
            document.querySelectorAll('.tab-content').forEach(tab => tab.classList.remove('active'));
            
            const tabBtn = document.querySelector(`[onclick="switchTab('${activeTab}')"]`);
            if (tabBtn) {
                tabBtn.classList.add('active');
                document.getElementById(activeTab).classList.add('active');
            }
            
            // Add keyboard shortcuts
            document.addEventListener('keydown', function(e) {
                // Ctrl + 1-5 for tabs
                if (e.ctrlKey && e.key >= '1' && e.key <= '5') {
                    const tabIndex = parseInt(e.key) - 1;
                    const tabs = ['assignTeacher', 'editNotifications', 'viewAssignments', 'recentLogins', 'activeUsers'];
                    if (tabIndex < tabs.length) {
                        const event = new MouseEvent('click');
                        document.querySelector(`[onclick="switchTab('${tabs[tabIndex]}')"]`).dispatchEvent(event);
                        e.preventDefault();
                    }
                }
            });
        });
    </script>
</body>
</html>
<?php
// Close database connection
$conn->close();
?>