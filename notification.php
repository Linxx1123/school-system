<?php
// notification.php
require_once 'db.php';

// Check if user is logged in
if (!is_logged_in()) {
    header("Location: login.php");
    exit();
}

// Get user info
$user_id = $_SESSION['user_id'] ?? 0;
$username = $_SESSION['username'] ?? '';
$full_name = $_SESSION['full_name'] ?? '';
$role = $_SESSION['role'] ?? 'student';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Mark notification as read
    if (isset($_POST['mark_as_read'])) {
        $notification_id = sanitize_input($_POST['notification_id']);
        
        // Check if already read
        $check_stmt = $conn->prepare("SELECT id FROM notification_reads WHERE notification_id = ? AND user_id = ?");
        $check_stmt->bind_param("ii", $notification_id, $user_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows === 0) {
            // Mark as read
            $stmt = $conn->prepare("INSERT INTO notification_reads (notification_id, user_id) VALUES (?, ?)");
            $stmt->bind_param("ii", $notification_id, $user_id);
            $stmt->execute();
            $stmt->close();
            
            $_SESSION['success_message'] = "Notification marked as read!";
        }
        $check_stmt->close();
        
        header("Location: notification.php");
        exit();
    }
    
    // Mark all as read
    if (isset($_POST['mark_all_read'])) {
        // Get unread notifications for current user
        $stmt = $conn->prepare("
            SELECT n.id 
            FROM notifications n
            LEFT JOIN notification_reads nr ON n.id = nr.notification_id AND nr.user_id = ?
            WHERE nr.id IS NULL 
            AND (n.audience = 'all' OR n.audience = ? OR (n.audience = 'admins' AND ? = 'admin') 
                OR (n.audience = 'teachers' AND ? = 'teacher') OR (n.audience = 'students' AND ? = 'student'))
            AND (n.expires_at IS NULL OR n.expires_at >= NOW())
            AND n.is_active = 1
        ");
        $stmt->bind_param("issss", $user_id, $role, $role, $role, $role);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $marked_count = 0;
        while ($row = $result->fetch_assoc()) {
            $mark_stmt = $conn->prepare("INSERT INTO notification_reads (notification_id, user_id) VALUES (?, ?)");
            $mark_stmt->bind_param("ii", $row['id'], $user_id);
            $mark_stmt->execute();
            $mark_stmt->close();
            $marked_count++;
        }
        $stmt->close();
        
        $_SESSION['success_message'] = "{$marked_count} notifications marked as read!";
        header("Location: notification.php");
        exit();
    }
    
    // Create new notification (admin only)
    if (isset($_POST['create_notification']) && $role === 'admin') {
        $title = sanitize_input($_POST['title']);
        $message = sanitize_input($_POST['message']);
        $type = sanitize_input($_POST['type']);
        $audience = sanitize_input($_POST['audience']);
        $expires_at = !empty($_POST['expires_at']) ? $_POST['expires_at'] : null;
        
        $stmt = $conn->prepare("
            INSERT INTO notifications (title, message, type, audience, created_by, expires_at) 
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("ssssis", $title, $message, $type, $audience, $user_id, $expires_at);
        
        if ($stmt->execute()) {
            $_SESSION['success_message'] = "Notification created successfully!";
        } else {
            $_SESSION['error_message'] = "Failed to create notification: " . $conn->error;
        }
        $stmt->close();
        
        header("Location: notification.php");
        exit();
    }
}

// Get notifications for current user based on role and audience
$stmt = $conn->prepare("
    SELECT 
        n.*,
        u.full_name as created_by_name,
        CASE WHEN nr.id IS NULL THEN 0 ELSE 1 END as is_read,
        nr.read_at
    FROM notifications n
    LEFT JOIN users u ON n.created_by = u.id
    LEFT JOIN notification_reads nr ON n.id = nr.notification_id AND nr.user_id = ?
    WHERE (n.audience = 'all' OR n.audience = ? OR (n.audience = 'admins' AND ? = 'admin') 
        OR (n.audience = 'teachers' AND ? = 'teacher') OR (n.audience = 'students' AND ? = 'student'))
    AND (n.expires_at IS NULL OR n.expires_at >= NOW())
    AND n.is_active = 1
    ORDER BY 
        is_read ASC,
        n.created_at DESC,
        n.id DESC
");
$stmt->bind_param("issss", $user_id, $role, $role, $role, $role);
$stmt->execute();
$result = $stmt->get_result();
$notifications = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Count unread notifications
$unread_count = 0;
foreach ($notifications as $notification) {
    if (!$notification['is_read']) {
        $unread_count++;
    }
}

// Display success/error messages
$success_message = $_SESSION['success_message'] ?? '';
$error_message = $_SESSION['error_message'] ?? '';
unset($_SESSION['success_message'], $_SESSION['error_message']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications - School Management System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Base Styles */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --primary: #3498db;
            --primary-dark: #2980b9;
            --secondary: #2c3e50;
            --secondary-light: #34495e;
            --success: #2ecc71;
            --danger: #e74c3c;
            --warning: #f39c12;
            --info: #1abc9c;
            --light: #ecf0f1;
            --dark: #2c3e50;
            --gray: #95a5a6;
            --white: #ffffff;
            
            --shadow-sm: 0 2px 4px rgba(0,0,0,0.1);
            --shadow: 0 4px 6px rgba(0,0,0,0.1);
            --shadow-lg: 0 10px 15px rgba(0,0,0,0.1);
            
            --radius-sm: 4px;
            --radius: 8px;
            --radius-lg: 12px;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            line-height: 1.6;
            color: var(--dark);
            background-color: #f8fafc;
            min-height: 100vh;
        }

        .container {
            width: 100%;
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
        }

        /* Header */
        header {
            background: linear-gradient(135deg, var(--secondary) 0%, var(--secondary-light) 100%);
            color: var(--white);
            padding: 1rem 0;
            box-shadow: var(--shadow);
        }

        .header-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 1.5rem;
            font-weight: 700;
        }

        .logo i {
            font-size: 2rem;
            color: var(--primary);
            background: var(--white);
            padding: 10px;
            border-radius: 50%;
            box-shadow: var(--shadow);
        }

        .nav-links {
            display: flex;
            gap: 15px;
            align-items: center;
            flex-wrap: wrap;
        }

        .nav-links a {
            color: var(--white);
            text-decoration: none;
            padding: 8px 16px;
            border-radius: var(--radius);
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: 500;
        }

        .nav-links a:hover {
            background: rgba(255, 255, 255, 0.1);
            transform: translateY(-2px);
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 10px;
            background: rgba(255, 255, 255, 0.1);
            padding: 8px 16px;
            border-radius: var(--radius);
        }

        .role-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .role-student { 
            background: #e3f2fd;
            color: #1565c0;
        }

        .role-teacher { 
            background: #f3e5f5;
            color: #7b1fa2;
        }

        .role-admin { 
            background: #e8f5e9;
            color: #2e7d32;
        }

        /* Main Content */
        main {
            padding: 2rem 0;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .page-header h1 {
            display: flex;
            align-items: center;
            gap: 10px;
            color: var(--dark);
        }

        .unread-badge {
            background: var(--danger);
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 600;
        }

        /* Notifications Container */
        .notifications-container {
            display: grid;
            gap: 1.5rem;
        }

        .notification-card {
            background: var(--white);
            border-radius: var(--radius-lg);
            padding: 1.5rem;
            box-shadow: var(--shadow);
            transition: all 0.3s ease;
            position: relative;
            border-left: 4px solid var(--gray);
        }

        .notification-card.unread {
            border-left-color: var(--primary);
            background: #f8fcff;
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% { box-shadow: var(--shadow); }
            50% { box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.1); }
            100% { box-shadow: var(--shadow); }
        }

        .notification-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 1rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .notification-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--dark);
        }

        .notification-meta {
            display: flex;
            gap: 1rem;
            align-items: center;
            flex-wrap: wrap;
        }

        .notification-type {
            padding: 4px 12px;
            border-radius: var(--radius-sm);
            font-size: 0.85rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .type-info { background: #d1ecf1; color: #0c5460; }
        .type-success { background: #d4edda; color: #155724; }
        .type-warning { background: #fff3cd; color: #856404; }
        .type-danger { background: #f8d7da; color: #721c24; }

        .notification-time {
            color: var(--gray);
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .notification-audience {
            background: #e9ecef;
            padding: 4px 12px;
            border-radius: var(--radius-sm);
            font-size: 0.85rem;
            color: #495057;
        }

        .notification-message {
            margin: 1rem 0;
            color: #495057;
            line-height: 1.6;
        }

        .notification-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 1px solid var(--light);
            flex-wrap: wrap;
            gap: 1rem;
        }

        .notification-actions {
            display: flex;
            gap: 10px;
        }

        /* Create Notification Form (Admin Only) */
        .create-notification-form {
            background: var(--white);
            border-radius: var(--radius-lg);
            padding: 2rem;
            box-shadow: var(--shadow);
            margin-bottom: 2rem;
            display: none;
        }

        .create-notification-form.active {
            display: block;
            animation: slideDown 0.3s ease;
        }

        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Form Styles */
        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .form-control {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid var(--light);
            border-radius: var(--radius);
            font-size: 1rem;
            transition: all 0.3s ease;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.1);
        }

        textarea.form-control {
            min-height: 120px;
            resize: vertical;
        }

        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
        }

        /* Buttons */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 10px 20px;
            border: none;
            border-radius: var(--radius);
            font-size: 0.95rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow);
        }

        .btn-primary {
            background: var(--primary);
            color: var(--white);
        }

        .btn-primary:hover {
            background: var(--primary-dark);
        }

        .btn-success {
            background: var(--success);
            color: var(--white);
        }

        .btn-danger {
            background: var(--danger);
            color: var(--white);
        }

        .btn-secondary {
            background: var(--gray);
            color: var(--white);
        }

        .btn-outline {
            background: transparent;
            border: 2px solid var(--primary);
            color: var(--primary);
        }

        .btn-outline:hover {
            background: var(--primary);
            color: var(--white);
        }

        .btn-sm {
            padding: 6px 12px;
            font-size: 0.85rem;
        }

        /* Alerts */
        .alert {
            padding: 1rem;
            border-radius: var(--radius);
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .alert-danger {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 3rem;
            background: var(--white);
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow);
            border: 2px dashed var(--light);
        }

        .empty-state i {
            font-size: 4rem;
            color: var(--gray);
            margin-bottom: 1rem;
            opacity: 0.5;
        }

        .empty-state h3 {
            color: var(--dark);
            margin-bottom: 0.5rem;
        }

        .empty-state p {
            color: var(--gray);
            margin-bottom: 1.5rem;
        }

        /* Footer */
        footer {
            background: var(--secondary);
            color: var(--white);
            text-align: center;
            padding: 2rem 0;
            margin-top: 2rem;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .header-container {
                flex-direction: column;
            }
            
            .nav-links {
                width: 100%;
                justify-content: center;
            }
            
            .page-header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .notification-header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .notification-footer {
                flex-direction: column;
                align-items: stretch;
            }
            
            .notification-actions {
                width: 100%;
                justify-content: center;
            }
        }

        @media (max-width: 576px) {
            .container {
                padding: 0 15px;
            }
            
            .notification-card {
                padding: 1rem;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .btn {
                padding: 8px 16px;
                font-size: 0.9rem;
            }
        }

        /* Utility Classes */
        .text-center { text-align: center; }
        .mt-2 { margin-top: 1rem; }
        .mb-2 { margin-bottom: 1rem; }
        .mb-3 { margin-bottom: 1.5rem; }
        .d-flex { display: flex; }
        .justify-between { justify-content: space-between; }
        .align-center { align-items: center; }
        .gap-2 { gap: 1rem; }
        .w-100 { width: 100%; }

        /* Read Status */
        .read-status {
            font-size: 0.85rem;
            color: var(--gray);
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .read-status.read {
            color: var(--success);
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
                    <i class="fas fa-user-circle"></i>
                    <span><?php echo htmlspecialchars($full_name ?: $username); ?></span>
                    <span class="role-badge role-<?php echo $role; ?>">
                        <i class="fas fa-user-tag"></i>
                        <?php echo ucfirst($role); ?>
                    </span>
                </div>
                <a href="dashboard.php">
                    <i class="fas fa-home"></i> Dashboard
                </a>
                <?php if ($role === 'admin'): ?>
                    <a href="admin_dashboard.php">
                        <i class="fas fa-tachometer-alt"></i> Admin Panel
                    </a>
                <?php endif; ?>
                <a href="logout.php">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </nav>
        </div>
    </header>

    <main>
        <div class="container">
            <!-- Page Header -->
            <div class="page-header">
                <h1>
                    <i class="fas fa-bell"></i> Notifications
                    <?php if ($unread_count > 0): ?>
                        <span class="unread-badge"><?php echo $unread_count; ?> unread</span>
                    <?php endif; ?>
                </h1>
                
                <div class="d-flex gap-2 align-center">
                    <?php if ($unread_count > 0): ?>
                        <form method="POST" action="" style="display: inline;">
                            <button type="submit" name="mark_all_read" class="btn btn-success">
                                <i class="fas fa-check-double"></i> Mark All as Read
                            </button>
                        </form>
                    <?php endif; ?>
                    
                    <?php if ($role === 'admin'): ?>
                        <button id="toggleCreateForm" class="btn btn-primary">
                            <i class="fas fa-plus"></i> Create Notification
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Success/Error Messages -->
            <?php if (!empty($success_message)): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success_message); ?>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($error_message)): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error_message); ?>
                </div>
            <?php endif; ?>

            <!-- Create Notification Form (Admin Only) -->
            <?php if ($role === 'admin'): ?>
                <div id="createNotificationForm" class="create-notification-form">
                    <h2 class="mb-3">
                        <i class="fas fa-plus-circle"></i> Create New Notification
                    </h2>
                    
                    <form method="POST" action="">
                        <div class="form-group">
                            <label for="title">
                                <i class="fas fa-heading"></i> Title
                            </label>
                            <input type="text" id="title" name="title" class="form-control" 
                                   placeholder="Enter notification title" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="message">
                                <i class="fas fa-comment-alt"></i> Message
                            </label>
                            <textarea id="message" name="message" class="form-control" 
                                      placeholder="Enter notification message" required></textarea>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="type">
                                    <i class="fas fa-tag"></i> Type
                                </label>
                                <select id="type" name="type" class="form-control" required>
                                    <option value="info">Information</option>
                                    <option value="success">Success</option>
                                    <option value="warning">Warning</option>
                                    <option value="danger">Important</option>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label for="audience">
                                    <i class="fas fa-users"></i> Audience
                                </label>
                                <select id="audience" name="audience" class="form-control" required>
                                    <option value="all">All Users</option>
                                    <option value="students">Students Only</option>
                                    <option value="teachers">Teachers Only</option>
                                    <option value="admins">Admins Only</option>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label for="expires_at">
                                    <i class="fas fa-clock"></i> Expires At (Optional)
                                </label>
                                <input type="datetime-local" id="expires_at" name="expires_at" class="form-control">
                            </div>
                        </div>
                        
                        <div class="form-group text-center">
                            <button type="submit" name="create_notification" class="btn btn-primary">
                                <i class="fas fa-paper-plane"></i> Publish Notification
                            </button>
                            <button type="button" id="cancelCreate" class="btn btn-secondary">
                                <i class="fas fa-times"></i> Cancel
                            </button>
                        </div>
                    </form>
                </div>
            <?php endif; ?>

            <!-- Notifications List -->
            <div class="notifications-container">
                <?php if (empty($notifications)): ?>
                    <div class="empty-state">
                        <i class="fas fa-bell-slash"></i>
                        <h3>No Notifications</h3>
                        <p>You don't have any notifications at the moment.</p>
                        <p style="color: var(--gray); font-size: 0.9rem;">
                            New notifications will appear here when available.
                        </p>
                    </div>
                <?php else: ?>
                    <?php foreach ($notifications as $notification): ?>
                        <div class="notification-card <?php echo !$notification['is_read'] ? 'unread' : ''; ?>">
                            <div class="notification-header">
                                <h3 class="notification-title"><?php echo htmlspecialchars($notification['title']); ?></h3>
                                
                                <div class="notification-meta">
                                    <span class="notification-type type-<?php echo $notification['type']; ?>">
                                        <i class="fas fa-<?php 
                                            echo $notification['type'] === 'success' ? 'check-circle' : 
                                                   ($notification['type'] === 'warning' ? 'exclamation-triangle' : 
                                                   ($notification['type'] === 'danger' ? 'exclamation-circle' : 'info-circle'));
                                        ?>"></i>
                                        <?php echo ucfirst($notification['type']); ?>
                                    </span>
                                    
                                    <span class="notification-audience">
                                        <i class="fas fa-users"></i>
                                        <?php echo ucfirst($notification['audience']); ?>
                                    </span>
                                    
                                    <span class="notification-time">
                                        <i class="fas fa-calendar"></i>
                                        <?php echo date('M d, Y h:i A', strtotime($notification['created_at'])); ?>
                                    </span>
                                </div>
                            </div>
                            
                            <div class="notification-message">
                                <?php echo nl2br(htmlspecialchars($notification['message'])); ?>
                            </div>
                            
                            <div class="notification-footer">
                                <div class="read-status <?php echo $notification['is_read'] ? 'read' : ''; ?>">
                                    <?php if ($notification['is_read']): ?>
                                        <i class="fas fa-check-circle"></i> 
                                        Read on <?php echo date('M d, Y h:i A', strtotime($notification['read_at'])); ?>
                                    <?php else: ?>
                                        <i class="fas fa-clock"></i> Unread
                                    <?php endif; ?>
                                </div>
                                
                                <div class="notification-actions">
                                    <?php if (!$notification['is_read']): ?>
                                        <form method="POST" action="" style="display: inline;">
                                            <input type="hidden" name="notification_id" value="<?php echo $notification['id']; ?>">
                                            <button type="submit" name="mark_as_read" class="btn btn-success btn-sm">
                                                <i class="fas fa-check"></i> Mark as Read
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    
                                    <?php if ($notification['expires_at']): ?>
                                        <span class="notification-time">
                                            <i class="fas fa-hourglass-end"></i>
                                            Expires: <?php echo date('M d, Y', strtotime($notification['expires_at'])); ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <footer>
        <div class="container">
            <p>&copy; <?php echo date('Y'); ?> School Management System. All rights reserved.</p>
            <p style="font-size: 0.9rem; margin-top: 0.5rem; opacity: 0.8;">
                Logged in as: <strong><?php echo htmlspecialchars($full_name ?: $username); ?></strong> 
                (<?php echo htmlspecialchars($role); ?>)
            </p>
        </div>
    </footer>

    <script>
        // Toggle create notification form
        const toggleCreateFormBtn = document.getElementById('toggleCreateForm');
        const createNotificationForm = document.getElementById('createNotificationForm');
        const cancelCreateBtn = document.getElementById('cancelCreate');
        
        if (toggleCreateFormBtn && createNotificationForm) {
            toggleCreateFormBtn.addEventListener('click', function() {
                createNotificationForm.classList.toggle('active');
                if (createNotificationForm.classList.contains('active')) {
                    toggleCreateFormBtn.innerHTML = '<i class="fas fa-times"></i> Cancel';
                } else {
                    toggleCreateFormBtn.innerHTML = '<i class="fas fa-plus"></i> Create Notification';
                }
            });
            
            if (cancelCreateBtn) {
                cancelCreateBtn.addEventListener('click', function() {
                    createNotificationForm.classList.remove('active');
                    toggleCreateFormBtn.innerHTML = '<i class="fas fa-plus"></i> Create Notification';
                });
            }
        }
        
        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                alert.style.transition = 'opacity 0.5s ease';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);
        
        // Scroll to new notifications
        const unreadNotifications = document.querySelectorAll('.notification-card.unread');
        if (unreadNotifications.length > 0 && window.location.hash !== '#create') {
            unreadNotifications[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        
        // Auto-refresh notifications every 30 seconds if there are unread ones
        let unreadCount = <?php echo $unread_count; ?>;
        if (unreadCount > 0) {
            setInterval(() => {
                fetch(window.location.href)
                    .then(response => response.text())
                    .then(html => {
                        const parser = new DOMParser();
                        const newDoc = parser.parseFromString(html, 'text/html');
                        const newUnreadCount = newDoc.querySelector('.unread-badge')?.textContent || 0;
                        
                        if (newUnreadCount != unreadCount) {
                            location.reload();
                        }
                    })
                    .catch(error => console.error('Error checking for new notifications:', error));
            }, 30000);
        }
    </script>
</body>
</html>

<?php
// Close database connection
$conn->close();
?>