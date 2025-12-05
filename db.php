<?php
// db.php - Database connection file with all required functions
session_start();

// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'school_db');

// Create connection
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Set charset to UTF-8
$conn->set_charset("utf8mb4");

// Function to sanitize input
function sanitize_input($data) {
    if (empty($data)) return '';
    return htmlspecialchars(strip_tags(trim($data)), ENT_QUOTES, 'UTF-8');
}

// Check if user is logged in
function is_logged_in() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

// Check user role
function check_role($allowed_roles) {
    if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], $allowed_roles)) {
        header("Location: login.php");
        exit();
    }
}

// Log login attempt
function log_login_attempt($username, $status, $conn) {
    $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN';
    $stmt = $conn->prepare("INSERT INTO login_logs (username, ip_address, status) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $username, $ip_address, $status);
    $stmt->execute();
    $stmt->close();
}

// Get user info by ID
function get_user_info($user_id, $conn) {
    $stmt = $conn->prepare("SELECT id, username, email, full_name, role, is_active FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();
    return $user ?: [];
}

// Get student info by user_id
function get_student_info($user_id, $conn) {
    $stmt = $conn->prepare("SELECT s.* FROM students s WHERE s.user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $student = $result->fetch_assoc();
    $stmt->close();
    return $student ?: [];
}

// Get teacher info by user_id
function get_teacher_info($user_id, $conn) {
    $stmt = $conn->prepare("SELECT t.* FROM teachers t WHERE t.user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $teacher = $result->fetch_assoc();
    $stmt->close();
    return $teacher ?: [];
}

// Check if username exists
function username_exists($username, $conn) {
    $stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();
    $exists = $result->num_rows > 0;
    $stmt->close();
    return $exists;
}

// Check if email exists
function email_exists($email, $conn) {
    $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    $exists = $result->num_rows > 0;
    $stmt->close();
    return $exists;
}

// Redirect if not logged in
function require_login() {
    if (!is_logged_in()) {
        header("Location: login.php");
        exit();
    }
}

// Redirect if logged in
function redirect_if_logged_in() {
    if (is_logged_in()) {
        header("Location: dashboard.php");
        exit();
    }
}

// Get user role
function get_user_role() {
    return $_SESSION['role'] ?? null;
}

// Get user ID
function get_user_id() {
    return $_SESSION['user_id'] ?? null;
}

// Get username
function get_username() {
    return $_SESSION['username'] ?? null;
}

// Get full name
function get_full_name() {
    return $_SESSION['full_name'] ?? null;
}

// Logout function
function logout() {
    session_unset();
    session_destroy();
    header("Location: login.php");
    exit();
}
?>