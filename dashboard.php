<?php
// dashboard.php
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

// Get user data from database to ensure we have latest info
$user_info = get_user_info($user_id, $conn);
if (empty($user_info)) {
    // User not found in database, logout
    session_destroy();
    header("Location: login.php?error=User not found");
    exit();
}

// Update session with fresh data from database
$_SESSION['username'] = $user_info['username'];
$_SESSION['full_name'] = $user_info['full_name'];
$_SESSION['role'] = $user_info['role'];

// Reassign variables
$username = $user_info['username'];
$full_name = $user_info['full_name'];
$role = $user_info['role'];

// Get user-specific data based on role
$user_data = [];
$specific_data = [];

if ($role === 'student') {
    // Get student info
    $user_data = get_student_info($user_id, $conn);
    
    if (!empty($user_data)) {
        // Get student scores
        $score_stmt = $conn->prepare("
            SELECT sub.subject_name, sc.score, sc.term 
            FROM scores sc
            JOIN subjects sub ON sc.subject_id = sub.id
            WHERE sc.student_id = ?
            ORDER BY sc.created_at DESC
            LIMIT 5
        ");
        $score_stmt->bind_param("i", $user_data['id']);
        $score_stmt->execute();
        $scores_result = $score_stmt->get_result();
        $specific_data['scores'] = $scores_result->fetch_all(MYSQLI_ASSOC);
        $score_stmt->close();
    }
    
} elseif ($role === 'teacher') {
    // Get teacher info
    $user_data = get_teacher_info($user_id, $conn);
    
    if (!empty($user_data)) {
        // Get assigned classes
        $class_stmt = $conn->prepare("
            SELECT c.* FROM classes c 
            WHERE c.teacher_id = ?
            ORDER BY c.created_at DESC
            LIMIT 5
        ");
        $class_stmt->bind_param("i", $user_data['id']);
        $class_stmt->execute();
        $classes_result = $class_stmt->get_result();
        $specific_data['classes'] = $classes_result->fetch_all(MYSQLI_ASSOC);
        $class_stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - School Management System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- <link rel="stylesheet" href="style.css"> -->
    <style>
        /* style.css - Responsive School Management System CSS */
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
    --success-dark: #27ae60;
    --danger: #e74c3c;
    --danger-dark: #c0392b;
    --warning: #f39c12;
    --warning-dark: #d35400;
    --info: #1abc9c;
    --light: #ecf0f1;
    --dark: #2c3e50;
    --gray: #95a5a6;
    --gray-light: #bdc3c7;
    --white: #ffffff;
    --black: #333333;
    
    --shadow-sm: 0 2px 4px rgba(0,0,0,0.1);
    --shadow: 0 4px 6px rgba(0,0,0,0.1);
    --shadow-lg: 0 10px 15px rgba(0,0,0,0.1);
    --shadow-xl: 0 20px 25px rgba(0,0,0,0.1);
    
    --radius-sm: 4px;
    --radius: 8px;
    --radius-lg: 12px;
    --radius-xl: 16px;
    
    --transition: all 0.3s ease;
}

/* Base Styles */
body {
    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    line-height: 1.6;
    color: var(--black);
    background-color: #f8fafc;
    min-height: 100vh;
}

.container {
    width: 100%;
    max-width: 1200px;
    margin: 0 auto;
    padding: 0 20px;
}

/* Typography */
h1, h2, h3, h4, h5, h6 {
    font-weight: 600;
    line-height: 1.3;
    margin-bottom: 1rem;
    color: var(--dark);
}

h1 { font-size: 2.5rem; }
h2 { font-size: 2rem; }
h3 { font-size: 1.75rem; }
h4 { font-size: 1.5rem; }
h5 { font-size: 1.25rem; }
h6 { font-size: 1rem; }

p {
    margin-bottom: 1rem;
}

a {
    color: var(--primary);
    text-decoration: none;
    transition: var(--transition);
}

a:hover {
    color: var(--primary-dark);
}

/* Header Styles */
header {
    background: linear-gradient(135deg, var(--secondary) 0%, var(--secondary-light) 100%);
    color: var(--white);
    padding: 1rem 0;
    box-shadow: var(--shadow);
    position: sticky;
    top: 0;
    z-index: 1000;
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

.logo span {
    font-size: 1.25rem;
}

/* Navigation */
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
    transition: var(--transition);
    display: flex;
    align-items: center;
    gap: 8px;
    font-weight: 500;
    white-space: nowrap;
}

.nav-links a:hover {
    background: rgba(255, 255, 255, 0.1);
    transform: translateY(-2px);
}

.nav-links a i {
    font-size: 1rem;
}

/* User Info */
.user-info {
    display: flex;
    align-items: center;
    gap: 10px;
    background: rgba(255, 255, 255, 0.1);
    padding: 8px 16px;
    border-radius: var(--radius);
    backdrop-filter: blur(10px);
}

.user-info i {
    font-size: 1.25rem;
    color: var(--primary);
}

.user-info span {
    font-weight: 500;
}

/* Role Badges */
.role-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 0.8rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.role-student { 
    background: linear-gradient(135deg, #e3f2fd 0%, #bbdefb 100%);
    color: #1565c0;
    border: 1px solid #90caf9;
}

.role-teacher { 
    background: linear-gradient(135deg, #f3e5f5 0%, #e1bee7 100%);
    color: #7b1fa2;
    border: 1px solid #ce93d8;
}

.role-admin { 
    background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%);
    color: #2e7d32;
    border: 1px solid #a5d6a7;
}

/* Main Content */
main {
    padding: 2rem 0;
    min-height: calc(100vh - 160px);
}

/* Welcome Header */
.welcome-header {
    background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
    color: var(--white);
    padding: 2rem;
    border-radius: var(--radius-lg);
    margin-bottom: 2rem;
    text-align: center;
    box-shadow: var(--shadow);
    position: relative;
    overflow: hidden;
}

.welcome-header::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" preserveAspectRatio="none"><path d="M0,0 L100,0 L100,100 Z" fill="rgba(255,255,255,0.1)"/></svg>');
    background-size: cover;
}

.welcome-header h1 {
    color: var(--white);
    margin: 0 0 0.5rem 0;
    font-size: 2.5rem;
    position: relative;
    z-index: 1;
}

.welcome-header h1 i {
    margin-right: 10px;
    font-size: 2.2rem;
}

.welcome-header p {
    color: rgba(255, 255, 255, 0.9);
    margin: 0;
    font-size: 1.1rem;
    position: relative;
    z-index: 1;
}

/* Cards */
.card {
    background: var(--white);
    border-radius: var(--radius-lg);
    padding: 1.5rem;
    box-shadow: var(--shadow);
    transition: var(--transition);
    border: 1px solid var(--gray-light);
    margin-bottom: 1.5rem;
}

.card:hover {
    transform: translateY(-5px);
    box-shadow: var(--shadow-lg);
}

.card-header {
    display: flex;
    align-items: center;
    gap: 15px;
    margin-bottom: 1.5rem;
    padding-bottom: 1rem;
    border-bottom: 2px solid var(--light);
}

.card-icon {
    font-size: 2.5rem;
    color: var(--primary);
    background: linear-gradient(135deg, var(--light) 0%, #e0e0e0 100%);
    width: 60px;
    height: 60px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
}

.card-title {
    font-size: 1.5rem;
    color: var(--dark);
    margin: 0;
}

/* User Card */
.user-card {
    background: var(--white);
    border-radius: var(--radius-lg);
    padding: 2rem;
    box-shadow: var(--shadow-lg);
    margin-bottom: 2rem;
}

.user-card-header {
    display: flex;
    align-items: center;
    gap: 20px;
    margin-bottom: 1.5rem;
}

.user-avatar {
    width: 80px;
    height: 80px;
    background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 2rem;
    color: var(--white);
    box-shadow: var(--shadow);
}

.btn-v-s{
    position: absolute;
    width: 200px;
    height: 50px;
}

.user-info-details {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 1.5rem;
    padding: 1.5rem;
    background: var(--light);
    border-radius: var(--radius);
}

.info-item {
    padding: 1rem;
    background: var(--white);
    border-radius: var(--radius);
    border: 1px solid var(--gray-light);
}

.info-label {
    font-weight: 600;
    color: var(--gray);
    font-size: 0.9rem;
    margin-bottom: 0.5rem;
    display: flex;
    align-items: center;
    gap: 6px;
}

.info-label i {
    font-size: 0.9rem;
}

.info-value {
    font-size: 1.1rem;
    color: var(--dark);
    font-weight: 500;
}

/* Dashboard Cards Grid */
.dashboard-cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 1.5rem;
    margin-bottom: 2rem;
}

.dashboard-card {
    background: var(--white);
    border-radius: var(--radius-lg);
    padding: 1.5rem;
    box-shadow: var(--shadow);
    transition: var(--transition);
    text-align: center;
    border-top: 4px solid var(--primary);
}

.dashboard-card:hover {
    transform: translateY(-5px);
    box-shadow: var(--shadow-lg);
}

.dashboard-card .card-icon {
    margin: 0 auto 1rem;
    width: 70px;
    height: 70px;
}

.dashboard-card .card-title {
    font-size: 1rem;
    color: var(--gray);
    margin-bottom: 0.5rem;
}

.dashboard-card .card-value {
    font-size: 2rem;
    font-weight: 700;
    color: var(--dark);
    margin-bottom: 1rem;
}

/* Tables */
.table-container {
    background: var(--white);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow);
    overflow: hidden;
    margin-bottom: 1.5rem;
}

table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.95rem;
}

thead {
    background: linear-gradient(135deg, var(--secondary) 0%, var(--secondary-light) 100%);
    color: var(--white);
}

thead th {
    padding: 1rem;
    text-align: left;
    font-weight: 600;
    border: none;
}

thead th i {
    margin-right: 8px;
}

tbody tr {
    border-bottom: 1px solid var(--gray-light);
    transition: var(--transition);
}

tbody tr:hover {
    background: var(--light);
}

tbody td {
    padding: 1rem;
    border: none;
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
    transition: var(--transition);
    text-decoration: none;
    text-align: center;
    white-space: nowrap;
}

.btn i {
    font-size: 0.9rem;
}

.btn:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow);
}

.btn:active {
    transform: translateY(0);
}

.btn-primary {
    background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
    color: var(--white);
}

.btn-primary:hover {
    background: linear-gradient(135deg, var(--primary-dark) 0%, #2471a3 100%);
}

.btn-secondary {
    background: linear-gradient(135deg, var(--secondary) 0%, var(--secondary-light) 100%);
    color: var(--white);
}

.btn-secondary:hover {
    background: linear-gradient(135deg, var(--secondary-light) 0%, #3d566e 100%);
}

.btn-success {
    background: linear-gradient(135deg, var(--success) 0%, var(--success-dark) 100%);
    color: var(--white);
}

.btn-success:hover {
    background: linear-gradient(135deg, var(--success-dark) 0%, #229954 100%);
}

.btn-danger {
    background: linear-gradient(135deg, var(--danger) 0%, var(--danger-dark) 100%);
    color: var(--white);
}

.btn-danger:hover {
    background: linear-gradient(135deg, var(--danger-dark) 0%, #a93226 100%);
}

.btn-warning {
    background: linear-gradient(135deg, var(--warning) 0%, var(--warning-dark) 100%);
    color: var(--white);
}

.btn-warning:hover {
    background: linear-gradient(135deg, var(--warning-dark) 0%, #ba4a00 100%);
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

.btn-full {
    width: 100%;
}

.btn-sm {
    padding: 6px 12px;
    font-size: 0.85rem;
}

.btn-lg {
    padding: 14px 28px;
    font-size: 1.1rem;
}

/* Form Styles */
.form-container {
    max-width: 500px;
    margin: 0 auto;
}

.form-group {
    margin-bottom: 1.5rem;
}

.form-group label {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 0.5rem;
    font-weight: 600;
    color: var(--dark);
    font-size: 0.95rem;
}

.form-group label i {
    color: var(--primary);
    font-size: 0.9rem;
}

.form-control {
    width: 100%;
    padding: 12px 16px;
    border: 2px solid var(--gray-light);
    border-radius: var(--radius);
    font-size: 1rem;
    transition: var(--transition);
    background: var(--white);
}

.form-control:focus {
    outline: none;
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.1);
}

.form-control::placeholder {
    color: var(--gray);
}

.input-with-icon {
    position: relative;
}

.input-with-icon i {
    position: absolute;
    left: 15px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--gray);
    font-size: 1rem;
}

.input-with-icon .form-control {
    padding-left: 45px;
}

.password-toggle {
    position: absolute;
    right: 15px;
    top: 50%;
    transform: translateY(-50%);
    cursor: pointer;
    color: var(--gray);
    background: none;
    border: none;
    font-size: 1rem;
}

.password-toggle:hover {
    color: var(--primary);
}

/* Alerts */
.alert {
    padding: 1rem;
    border-radius: var(--radius);
    margin-bottom: 1.5rem;
    display: flex;
    align-items: center;
    gap: 12px;
    animation: slideDown 0.3s ease;
    border: 1px solid transparent;
}

@keyframes slideDown {
    from {
        opacity: 0;
        transform: translateY(-10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.alert i {
    font-size: 1.25rem;
}

.alert-success {
    background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%);
    color: #155724;
    border-color: #c3e6cb;
}

.alert-danger {
    background: linear-gradient(135deg, #f8d7da 0%, #f5c6cb 100%);
    color: #721c24;
    border-color: #f5c6cb;
}

.alert-warning {
    background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%);
    color: #856404;
    border-color: #ffeaa7;
}

.alert-info {
    background: linear-gradient(135deg, #d1ecf1 0%, #bee5eb 100%);
    color: #0c5460;
    border-color: #bee5eb;
}

/* Empty States */
.empty-state {
    text-align: center;
    padding: 3rem;
    background: var(--light);
    border-radius: var(--radius-lg);
    margin: 2rem 0;
    border: 2px dashed var(--gray-light);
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
    background: linear-gradient(135deg, var(--secondary) 0%, var(--secondary-light) 100%);
    color: var(--white);
    text-align: center;
    padding: 2rem 0;
    margin-top: 2rem;
}

footer p {
    margin: 0;
    opacity: 0.9;
}

footer .container {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 1rem;
}

/* Login/Register Pages */
.auth-page {
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    padding: 20px;
}

.auth-container {
    width: 100%;
    max-width: 450px;
    animation: slideUp 0.5s ease;
}

@keyframes slideUp {
    from {
        opacity: 0;
        transform: translateY(20px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.auth-logo {
    text-align: center;
    margin-bottom: 2rem;
    color: var(--white);
}

.auth-logo i {
    font-size: 4rem;
    margin-bottom: 1rem;
    background: rgba(255, 255, 255, 0.1);
    padding: 20px;
    border-radius: 50%;
    backdrop-filter: blur(10px);
}

.auth-logo h1 {
    color: var(--white);
    font-size: 2rem;
    margin: 0;
}

.auth-card {
    background: var(--white);
    border-radius: var(--radius-xl);
    padding: 2.5rem;
    box-shadow: var(--shadow-xl);
}

.auth-header {
    text-align: center;
    margin-bottom: 2rem;
}

.auth-header h2 {
    color: var(--dark);
    margin: 0 0 0.5rem 0;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
}

.auth-header p {
    color: var(--gray);
    margin: 0;
    font-size: 0.95rem;
}

/* Demo Info */
.demo-info {
    background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
    border-radius: var(--radius);
    padding: 1.25rem;
    margin-top: 1.5rem;
    border: 1px solid var(--gray-light);
}

.demo-info h4 {
    color: var(--dark);
    margin-bottom: 0.75rem;
    font-size: 1rem;
    display: flex;
    align-items: center;
    gap: 8px;
}

.demo-info p {
    margin: 0.5rem 0;
    font-size: 0.85rem;
    color: var(--gray);
}

.demo-info strong {
    color: var(--dark);
}

/* Role Selection */
.role-selection {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
    gap: 10px;
    margin-top: 10px;
}

.role-option {
    text-align: center;
    padding: 1.25rem;
    border: 2px solid var(--gray-light);
    border-radius: var(--radius);
    cursor: pointer;
    transition: var(--transition);
    background: var(--white);
}

.role-option:hover {
    border-color: var(--primary);
    background: var(--light);
}

.role-option.selected {
    border-color: var(--primary);
    background: var(--primary);
    color: var(--white);
}

.role-option i {
    font-size: 2rem;
    margin-bottom: 0.75rem;
}

.role-option div {
    font-weight: 600;
    font-size: 0.95rem;
}
a{
    text-decoration: none;
    color: #ffff;
}

/* Responsive Design */

/* Tablets and Small Laptops (768px - 1024px) */
@media (max-width: 1024px) {
    .container {
        padding: 0 15px;
    }
    
    h1 { font-size: 2.25rem; }
    h2 { font-size: 1.75rem; }
    h3 { font-size: 1.5rem; }
    
    .welcome-header {
        padding: 1.5rem;
    }
    
    .welcome-header h1 {
        font-size: 2rem;
    }
    
    .user-info-details {
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 1rem;
        padding: 1rem;
    }
    
    .dashboard-cards {
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    }
}

/* Mobile Landscape (576px - 768px) */
@media (max-width: 768px) {
    .header-container {
        flex-direction: column;
        gap: 15px;
    }
    
    .logo {
        font-size: 1.25rem;
    }
    
    .logo span {
        font-size: 1.1rem;
    }
    
    .nav-links {
        width: 100%;
        justify-content: center;
        gap: 10px;
    }
    
    .nav-links a {
        padding: 6px 12px;
        font-size: 0.9rem;
    }
    
    .user-info {
        padding: 6px 12px;
        font-size: 0.9rem;
    }
    
    .welcome-header {
        padding: 1.25rem;
    }
    
    .welcome-header h1 {
        font-size: 1.75rem;
    }
    
    .welcome-header h1 i {
        font-size: 1.5rem;
    }
    
    .user-card-header {
        flex-direction: column;
        text-align: center;
        gap: 15px;
    }
    
    .user-info-details {
        grid-template-columns: 1fr;
    }
    
    .dashboard-cards {
        grid-template-columns: 1fr;
    }
    
    .auth-card {
        padding: 1.5rem;
    }
    
    .role-selection {
        grid-template-columns: 1fr;
    }
    
    table {
        display: block;
        overflow-x: auto;
        white-space: nowrap;
    }
}

/* Mobile Portrait (up to 576px) */
@media (max-width: 576px) {
    .container {
        padding: 0 10px;
    }
    
    h1 { font-size: 1.75rem; }
    h2 { font-size: 1.5rem; }
    h3 { font-size: 1.25rem; }
    
    .logo {
        font-size: 1.1rem;
    }
    
    .logo i {
        font-size: 1.5rem;
        padding: 8px;
    }
    
    .nav-links {
        flex-direction: column;
        width: 100%;
    }
    
    .nav-links a {
        width: 100%;
        justify-content: center;
    }
    
    .user-info {
        width: 100%;
        justify-content: center;
    }
    
    .welcome-header {
        padding: 1rem;
        margin-bottom: 1rem;
    }
    
    .welcome-header h1 {
        font-size: 1.5rem;
    }
    
    .welcome-header p {
        font-size: 1rem;
    }
    
    .card {
        padding: 1rem;
    }
    
    .card-header {
        flex-direction: column;
        text-align: center;
        gap: 10px;
    }
    
    .card-icon {
        width: 50px;
        height: 50px;
        font-size: 1.5rem;
    }
    
    .user-avatar {
        width: 60px;
        height: 60px;
        font-size: 1.5rem;
    }
    
    .info-value {
        font-size: 1rem;
    }
    
    .btn {
        padding: 8px 16px;
        font-size: 0.9rem;
    }
    
    .auth-container {
        padding: 10px;
    }
    
    .auth-card {
        padding: 1.25rem;
    }
    
    .auth-logo i {
        font-size: 3rem;
        padding: 15px;
    }
    
    .auth-logo h1 {
        font-size: 1.5rem;
    }
    
    .form-control {
        padding: 10px 14px;
    }
    
    footer {
        padding: 1.5rem 0;
    }
    
    footer p {
        font-size: 0.9rem;
    }
}

/* Extra Small Devices (up to 400px) */
@media (max-width: 400px) {
    .welcome-header h1 {
        font-size: 1.25rem;
    }
    
    .welcome-header p {
        font-size: 0.9rem;
    }
    
    .card-title {
        font-size: 1.25rem;
    }
    
    .info-item {
        padding: 0.75rem;
    }
    
    .info-label, .info-value {
        font-size: 0.9rem;
    }
    
    .dashboard-card .card-value {
        font-size: 1.75rem;
    }
    
    .role-option {
        padding: 1rem;
    }
    
    .role-option i {
        font-size: 1.5rem;
    }
}

/* Print Styles */
@media print {
    .nav-links,
    footer,
    .btn,
    .password-toggle {
        display: none !important;
    }
    
    .card {
        box-shadow: none !important;
        border: 1px solid #000;
    }
    
    a {
        color: #000 !important;
        text-decoration: underline;
    }
}

/* Utility Classes */
.text-center { text-align: center; }
.text-left { text-align: left; }
.text-right { text-align: right; }

.mt-1 { margin-top: 0.5rem; }
.mt-2 { margin-top: 1rem; }
.mt-3 { margin-top: 1.5rem; }
.mt-4 { margin-top: 2rem; }

.mb-1 { margin-bottom: 0.5rem; }
.mb-2 { margin-bottom: 1rem; }
.mb-3 { margin-bottom: 1.5rem; }
.mb-4 { margin-bottom: 2rem; }

.p-1 { padding: 0.5rem; }
.p-2 { padding: 1rem; }
.p-3 { padding: 1.5rem; }
.p-4 { padding: 2rem; }

.d-flex { display: flex; }
.d-grid { display: grid; }
.d-block { display: block; }
.d-inline { display: inline; }
.d-inline-block { display: inline-block; }

.flex-column { flex-direction: column; }
.flex-row { flex-direction: row; }
.flex-wrap { flex-wrap: wrap; }
.flex-nowrap { flex-wrap: nowrap; }

.justify-center { justify-content: center; }
.justify-start { justify-content: flex-start; }
.justify-end { justify-content: flex-end; }
.justify-between { justify-content: space-between; }
.justify-around { justify-content: space-around; }

.align-center { align-items: center; }
.align-start { align-items: flex-start; }
.align-end { align-items: flex-end; }
.align-stretch { align-items: stretch; }

.gap-1 { gap: 0.5rem; }
.gap-2 { gap: 1rem; }
.gap-3 { gap: 1.5rem; }
.gap-4 { gap: 2rem; }

.w-100 { width: 100%; }
.h-100 { height: 100%; }

/* Loading Spinner */
.spinner {
    display: inline-block;
    width: 20px;
    height: 20px;
    border: 3px solid rgba(52, 152, 219, 0.3);
    border-top: 3px solid var(--primary);
    border-radius: 50%;
    animation: spin 1s linear infinite;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

/* Animation Classes */
.fade-in {
    animation: fadeIn 0.5s ease;
}

.slide-up {
    animation: slideUp 0.5s ease;
}

.slide-down {
    animation: slideDown 0.3s ease;
}

/* Custom Scrollbar */
::-webkit-scrollbar {
    width: 10px;
    height: 10px;
}

::-webkit-scrollbar-track {
    background: var(--light);
    border-radius: var(--radius);
}

::-webkit-scrollbar-thumb {
    background: var(--gray);
    border-radius: var(--radius);
}

::-webkit-scrollbar-thumb:hover {
    background: var(--gray-light);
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
                    <span><?php echo htmlspecialchars($full_name ?: $username); ?> 
                    <span class="role-badge role-<?php echo $role; ?>">
                        <i class="fas fa-user-tag"></i>
                        <?php echo ucfirst($role); ?>
                    </span></span>
                </div>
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
            <div class="welcome-header">
                <h1><i class="fas fa-home"></i> Welcome, <?php echo htmlspecialchars($full_name ?: $username); ?>!</h1>
                <p>Welcome to your personal dashboard</p>
            </div>
            
            <!-- User Information Card -->
            <div class="user-card">
                <div class="user-card-header">
                    <div class="user-avatar">
                        <i class="fas fa-user"></i>
                    </div>
                    <div>
                        <h2 style="margin: 0 0 5px 0; color: #2c3e50;">Your Profile</h2>
                        <p style="margin: 0; color: #666;">Account information and details</p>
                    </div>
                </div>
                
                <div class="user-info-details">
                    <div class="info-item">
                        <div class="info-label">Username</div>
                        <div class="info-value"><?php echo htmlspecialchars($username); ?></div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Role</div>
                        <div class="info-value">
                            <span class="role-badge role-<?php echo $role; ?>">
                                <i class="fas fa-user-tag"></i>
                                <?php echo ucfirst($role); ?>
                            </span>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Full Name</div>
                        <div class="info-value"><?php echo htmlspecialchars($full_name ?: 'Not set'); ?></div>
                    </div>
                    
                    <?php if ($role === 'student' && !empty($user_data)): ?>
                        <div class="info-item">
                            <div class="info-label">Index Number</div>
                            <div class="info-value"><?php echo htmlspecialchars($user_data['index_number'] ?? 'Not assigned'); ?></div>
                        </div>
                        
                        <div class="info-item">
                            <div class="info-label">Class</div>
                            <div class="info-value"><?php echo htmlspecialchars($user_data['class'] ?? 'Not assigned'); ?></div>
                        </div>
                    <?php elseif ($role === 'teacher' && !empty($user_data)): ?>
                        <div class="info-item">
                            <div class="info-label">Specialty</div>
                            <div class="info-value"><?php echo htmlspecialchars($user_data['specialty'] ?? 'General'); ?></div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Role-specific Content -->
            <?php if ($role === 'student'): ?>
                <?php if (!empty($specific_data['scores'])): ?>
                    <div class="card">
                        <h3 style="margin-bottom: 1rem; color: var(--dark-color);">
                            <i class="fas fa-chart-line"></i> Recent Scores
                        </h3>
                        <div class="table-container">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Subject</th>
                                        <th>Score</th>
                                        <th>Term</th>
                                        <th>Grade</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($specific_data['scores'] as $score): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($score['subject_name']); ?></td>
                                            <td><?php echo htmlspecialchars($score['score']); ?></td>
                                            <td><?php echo htmlspecialchars($score['term']); ?></td>
                                            <td>
                                                <?php 
                                                $score_value = $score['score'];
                                                if ($score_value >= 90) {
                                                    $grade = 'A+';
                                                    $color = 'success';
                                                } elseif ($score_value >= 80) {
                                                    $grade = 'A';
                                                    $color = 'success';
                                                } elseif ($score_value >= 70) {
                                                    $grade = 'B';
                                                    $color = 'warning';
                                                } elseif ($score_value >= 60) {
                                                    $grade = 'C';
                                                    $color = 'warning';
                                                } elseif ($score_value >= 50) {
                                                    $grade = 'D';
                                                    $color = 'danger';
                                                } else {
                                                    $grade = 'F';
                                                    $color = 'danger';
                                                }
                                                ?>
                                                <span class="btn btn-<?php echo $color; ?>" style="padding: 5px 10px; font-size: 0.9rem;">
                                                    <?php echo $grade; ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php else: ?>
                    <!-- <div class="empty-state">

                        <a href="view_grade.php"><button class="btn btn-primary">View Scores</button></a>

                    </div><i class="fas fa-chart-line"></i> -->
                <?php endif; ?>
                
            <?php elseif ($role === 'teacher'): ?>
                <?php if (!empty($specific_data['classes'])): ?>
                    <div class="card">
                        <h3 style="margin-bottom: 1rem; color: var(--dark-color);">
                            <i class="fas fa-chalkboard-teacher"></i> Your Classes
                        </h3>
                        <div class="table-container">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Class Name</th>
                                        <th>Created Date</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($specific_data['classes'] as $class): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($class['class_name']); ?></td>
                                            <td><?php echo date('Y-m-d', strtotime($class['created_at'])); ?></td>
                                            <td>
                                                <!-- <button class="btn btn-primary" style="padding: 5px 10px; font-size: 0.9rem;">
                                                    <i class="fas fa-eye"></i> View
                                                </button> -->
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-chalkboard-teacher"></i>
                        <h3>No Classes Assigned</h3>
                        <p>You haven't been assigned to any classes yet.</p>
                    </div>
                <?php endif; ?>
                
            <?php elseif ($role === 'admin'): ?>
                <div style="text-align: center; padding: 2rem;">
                    <i class="fas fa-star" style="font-size: 4rem; color: var(--warning-color); margin-bottom: 1rem;"></i>
                    <h3 style="margin-bottom: 1rem;">Admin Access</h3>
                    <p>You have administrative privileges. Visit the admin dashboard for full control.</p>
                    <a href="admin_dashboard.php" class="btn btn-primary" style="margin-top: 1rem;">
                        <i class="fas fa-tachometer-alt"></i> Go to Admin Dashboard
                    </a>
                </div>
                <div class="card">
                        <div class="card-icon">
                            <i class="fas fa-tasks"></i>
                        </div>
                        <div class="card-title">Classes</div>
                        <button class="btn btn-secondary" style="margin-top: 1rem; width: 100%;">
                            <i class="fas fa-plus"></i> <a href="classes.php">Manage</a>
                        </button>
                    </div>
            <?php endif; ?>
            
            <!-- Quick Actions -->
            <div class="dashboard-cards">
                <div class="card">
                    <div class="card-icon">
                        <i class="fas fa-user-cog"></i>
                    </div>
                    <div class="card-title">Profile Settings</div>
                    <button  class="btn btn-secondary" style="margin-top: 1rem; width: 100%;">
                        <i class="fas fa-edit"></i> <a href="edith.php">Edit Profile</a>
                    </button>
                </div>
                
                <div class="card">
                    <div class="card-icon">
                        <i class="fas fa-bell"></i>
                    </div>
                    <div class="card-title">Notifications</div>
                    <button class="btn btn-secondary" style="margin-top: 1rem; width: 100%;">
                        <i class="fas fa-envelope"></i><a href="notification.php">View Notifications</a> 
                    </button>
                </div>
                
                <?php if ($role === 'student'): ?>
                    <div class="card">
                        <div class="card-icon">
                            <i class="fas fa-calendar-alt"></i>
                        </div>
                        <div class="card-title">Assignments</div>
                        <button class="btn btn-secondary" style="margin-top: 1rem; width: 100%;">
                            <i class="fas fa-assignment"></i> <a href="assignment.php">Veiw Assignments</a>
                        </button>
                    </div>
                <?php elseif ($role === 'teacher'): ?>
                    <div class="card">
                        <div class="card-icon">
                            <i class="fas fa-tasks"></i>
                        </div>
                        <div class="card-title">Assignments</div>
                        <button class="btn btn-secondary" style="margin-top: 1rem; width: 100%;">
                            <i class="fas fa-plus"></i> <a href="create_assignment.php">Create Assignment</a>
                        </button>
                    </div>
                    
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
</body>
</html>