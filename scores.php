<?php
// scores.php
require_once 'db.php';

// Check if user is logged in
if (!is_logged_in()) {
    header("Location: login.php");
    exit();
}

// Only admin, teachers, and students can access this page
$allowed_roles = ['admin', 'teacher', 'student'];
if (!in_array($_SESSION['role'], $allowed_roles)) {
    header("Location: dashboard.php");
    exit();
}

$message = '';
$error = '';

// Helper function to check if subject exists
function subject_exists($subject_id, $conn) {
    $stmt = $conn->prepare("SELECT id FROM subjects WHERE id = ?");
    $stmt->bind_param("i", $subject_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $exists = $result->num_rows > 0;
    $stmt->close();
    return $exists;
}

// Helper function to check if student exists
function student_exists($student_id, $conn) {
    $stmt = $conn->prepare("SELECT id FROM students WHERE id = ?");
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $exists = $result->num_rows > 0;
    $stmt->close();
    return $exists;
}

// Helper function to check if score exists for student-subject-term
function score_exists($student_id, $subject_id, $term, $exclude_id = null, $conn) {
    if ($exclude_id) {
        $stmt = $conn->prepare("SELECT id FROM scores WHERE student_id = ? AND subject_id = ? AND term = ? AND id != ?");
        $stmt->bind_param("iisi", $student_id, $subject_id, $term, $exclude_id);
    } else {
        $stmt = $conn->prepare("SELECT id FROM scores WHERE student_id = ? AND subject_id = ? AND term = ?");
        $stmt->bind_param("iis", $student_id, $subject_id, $term);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $exists = $result->num_rows > 0;
    $stmt->close();
    return $exists;
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Handle Add/Edit Score
    if (isset($_POST['action'])) {
        $action = $_POST['action'];
        
        if ($action === 'add' || $action === 'edit') {
            $student_id = (int)$_POST['student_id'] ?? 0;
            $subject_id = (int)$_POST['subject_id'] ?? 0;
            $score_value = (int)$_POST['score'] ?? 0;
            $term = trim($_POST['term'] ?? '');
            
            // Validate required fields
            if ($student_id <= 0 || $subject_id <= 0) {
                $error = "Student and Subject are required!";
            } elseif (empty($term)) {
                $error = "Term is required!";
            } elseif ($score_value < 0 || $score_value > 100) {
                $error = "Score must be between 0 and 100!";
            } elseif (!student_exists($student_id, $conn)) {
                $error = "Selected student does not exist!";
            } elseif (!subject_exists($subject_id, $conn)) {
                $error = "Selected subject does not exist!";
            } else {
                $score_id = $action === 'edit' ? (int)$_POST['score_id'] : null;
                
                // Check if score already exists for this student-subject-term
                if (score_exists($student_id, $subject_id, $term, $score_id, $conn)) {
                    $error = "A score for this student in this subject and term already exists!";
                } else {
                    if ($action === 'add') {
                        // Add new score
                        $stmt = $conn->prepare("
                            INSERT INTO scores (student_id, subject_id, score, term) 
                            VALUES (?, ?, ?, ?)
                        ");
                        $stmt->bind_param("iiis", $student_id, $subject_id, $score_value, $term);
                        
                        if ($stmt->execute()) {
                            $message = "Score added successfully!";
                        } else {
                            $error = "Error adding score: " . $conn->error;
                        }
                        $stmt->close();
                    } else {
                        // Edit existing score
                        $stmt = $conn->prepare("
                            UPDATE scores 
                            SET student_id = ?, subject_id = ?, score = ?, term = ?
                            WHERE id = ?
                        ");
                        $stmt->bind_param("iiisi", $student_id, $subject_id, $score_value, $term, $score_id);
                        
                        if ($stmt->execute()) {
                            $message = "Score updated successfully!";
                        } else {
                            $error = "Error updating score: " . $conn->error;
                        }
                        $stmt->close();
                    }
                }
            }
        } 
        elseif ($action === 'delete' && isset($_POST['score_id'])) {
            // Delete score
            $score_id = (int)$_POST['score_id'];
            
            $stmt = $conn->prepare("DELETE FROM scores WHERE id = ?");
            $stmt->bind_param("i", $score_id);
            
            if ($stmt->execute()) {
                $message = "Score deleted successfully!";
            } else {
                $error = "Error deleting score: " . $conn->error;
            }
            $stmt->close();
        }
        elseif ($action === 'bulk_upload') {
            // Handle bulk upload (simplified version)
            if (isset($_FILES['scores_file']) && $_FILES['scores_file']['error'] === UPLOAD_ERR_OK) {
                $file_content = file_get_contents($_FILES['scores_file']['tmp_name']);
                $lines = explode("\n", $file_content);
                $success_count = 0;
                $error_count = 0;
                
                // Start transaction for bulk upload
                $conn->begin_transaction();
                
                try {
                    foreach ($lines as $index => $line) {
                        if ($index === 0 || empty(trim($line))) continue; // Skip header and empty lines
                        
                        $data = str_getcsv($line);
                        if (count($data) >= 4) {
                            $student_id = (int)$data[0];
                            $subject_id = (int)$data[1];
                            $score_value = (int)$data[2];
                            $term = trim($data[3]);
                            
                            // Basic validation
                            if ($student_id > 0 && $subject_id > 0 && 
                                $score_value >= 0 && $score_value <= 100 && 
                                !empty($term)) {
                                
                                // Check if score exists
                                if (!score_exists($student_id, $subject_id, $term, null, $conn)) {
                                    $stmt = $conn->prepare("
                                        INSERT INTO scores (student_id, subject_id, score, term) 
                                        VALUES (?, ?, ?, ?)
                                    ");
                                    $stmt->bind_param("iiis", $student_id, $subject_id, $score_value, $term);
                                    if ($stmt->execute()) {
                                        $success_count++;
                                    } else {
                                        $error_count++;
                                    }
                                    $stmt->close();
                                } else {
                                    $error_count++;
                                }
                            } else {
                                $error_count++;
                            }
                        }
                    }
                    
                    $conn->commit();
                    $message = "Bulk upload completed: $success_count scores added, $error_count errors.";
                } catch (Exception $e) {
                    $conn->rollback();
                    $error = "Error during bulk upload: " . $e->getMessage();
                }
            } else {
                $error = "Please select a valid CSV file to upload.";
            }
        }
    }
}

// Get all scores with related information
// Updated query to match your database schema - subjects don't have teacher_id
$scores_query = "
    SELECT s.*, 
           stu.index_number,
           u_stu.full_name as student_name,
           u_stu.username as student_username,
           sub.subject_name,
           cls.class_name,
           cls.teacher_id as class_teacher_id
    FROM scores s
    JOIN students stu ON s.student_id = stu.id
    JOIN users u_stu ON stu.user_id = u_stu.id
    JOIN subjects sub ON s.subject_id = sub.id
    LEFT JOIN classes cls ON stu.class_id = cls.id
";

// Add filters if requested
$where_clauses = [];
$params = [];
$types = "";

// Search filter
if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search = "%" . $_GET['search'] . "%";
    $where_clauses[] = "(u_stu.full_name LIKE ? OR u_stu.username LIKE ? OR sub.subject_name LIKE ?)";
    $params = array_merge($params, [$search, $search, $search]);
    $types .= "sss";
}

// Student filter
if (isset($_GET['student_id']) && !empty($_GET['student_id'])) {
    $where_clauses[] = "s.student_id = ?";
    $params[] = $_GET['student_id'];
    $types .= "i";
}

// Subject filter
if (isset($_GET['subject_id']) && !empty($_GET['subject_id'])) {
    $where_clauses[] = "s.subject_id = ?";
    $params[] = $_GET['subject_id'];
    $types .= "i";
}

// Class filter
if (isset($_GET['class_id']) && !empty($_GET['class_id'])) {
    $where_clauses[] = "stu.class_id = ?";
    $params[] = $_GET['class_id'];
    $types .= "i";
}

// Term filter
if (isset($_GET['term']) && !empty($_GET['term'])) {
    $where_clauses[] = "s.term = ?";
    $params[] = $_GET['term'];
    $types .= "s";
}

// Teacher filter (for teachers) - based on class teacher
if ($_SESSION['role'] === 'teacher') {
    $teacher_info = get_teacher_info($_SESSION['user_id'], $conn);
    if (!empty($teacher_info)) {
        $where_clauses[] = "cls.teacher_id = ?";
        $params[] = $teacher_info['id'];
        $types .= "i";
    }
}

// Student filter (for students)
if ($_SESSION['role'] === 'student') {
    $student_info = get_student_info($_SESSION['user_id'], $conn);
    if (!empty($student_info)) {
        $where_clauses[] = "s.student_id = ?";
        $params[] = $student_info['id'];
        $types .= "i";
    }
}

// Build final query
if (!empty($where_clauses)) {
    $scores_query .= " WHERE " . implode(" AND ", $where_clauses);
}
$scores_query .= " ORDER BY s.created_at DESC";

// Prepare and execute query
if (!empty($params)) {
    $stmt = $conn->prepare($scores_query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
} else {
    $stmt = $conn->prepare($scores_query);
    $stmt->execute();
}
$scores_result = $stmt->get_result();

// Get all students for dropdown
$students_query = "
    SELECT s.id, u.full_name, s.index_number, c.class_name
    FROM students s
    JOIN users u ON s.user_id = u.id
    LEFT JOIN classes c ON s.class_id = c.id
    ORDER BY u.full_name
";
$students_result = $conn->query($students_query);

// Get all subjects for dropdown
$subjects_query = "
    SELECT s.id, s.subject_name, c.class_name
    FROM subjects s
    LEFT JOIN classes c ON s.class_id = c.id
    ORDER BY s.subject_name
";
$subjects_result = $conn->query($subjects_query);

// Get all classes for dropdown
$classes_query = "SELECT id, class_name FROM classes ORDER BY class_name";
$classes_result = $conn->query($classes_query);

// Get unique terms
$terms_query = "SELECT DISTINCT term FROM scores ORDER BY term";
$terms_result = $conn->query($terms_query);

// Get edit score data if requested
$edit_score = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $edit_stmt = $conn->prepare("
        SELECT s.*, stu.id as student_id, sub.id as subject_id
        FROM scores s
        JOIN students stu ON s.student_id = stu.id
        JOIN subjects sub ON s.subject_id = sub.id
        WHERE s.id = ?
    ");
    $edit_stmt->bind_param("i", $edit_id);
    $edit_stmt->execute();
    $edit_result = $edit_stmt->get_result();
    $edit_score = $edit_result->fetch_assoc();
    $edit_stmt->close();
}

// Get statistics
$stats_query = "
    SELECT 
        COUNT(*) as total_scores,
        AVG(score) as average_score,
        MAX(score) as highest_score,
        MIN(score) as lowest_score,
        COUNT(DISTINCT student_id) as total_students,
        COUNT(DISTINCT subject_id) as total_subjects
    FROM scores
";
$stats_result = $conn->query($stats_query);
$stats = $stats_result->fetch_assoc();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Scores - School Management System</title>
    <style>
        /* Base Styles */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, sans-serif;
            line-height: 1.6;
            color: #333333ff;
            background-color: #f5f5f5;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
        }

        /* Header */
        .header {
            background: linear-gradient(135deg, #3027b0ff 0%, #3c3ab7ff 100%);
            color: white;
            padding: 1.5rem;
            border-radius: 10px;
            margin-bottom: 2rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        .header h1 {
            font-size: 1.8rem;
            margin-bottom: 0.5rem;
        }

        .header-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .nav-links {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .nav-links a {
            color: white;
            text-decoration: none;
            padding: 0.5rem 1rem;
            border-radius: 5px;
            background: rgba(255, 255, 255, 0.2);
            /* transition: background 0.3s; */
        }

        .nav-links a:hover {
            background: rgba(124, 135, 238, 0.3);
        }

        /* Messages */
        .message {
            padding: 1rem;
            margin-bottom: 1.5rem;
            border-radius: 8px;
            animation: slideIn 0.3s ease-out;
        }

        .success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Main Content Layout */
        .main-content {
            display: grid;
            grid-template-columns: 1fr;
            gap: 2rem;
        }

        @media (min-width: 992px) {
            .main-content {
                grid-template-columns: 350px 1fr;
            }
        }

        /* Filter Section */
        .filter-section {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            height: fit-content;
            position: sticky;
            top: 20px;
        }

        .filter-section h2 {
            color: #4a5568;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #3027b0ff;
            font-size: 1.3rem;
        }

        /* Form Styles */
        .form-section {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
        }

        .form-section h2 {
            color: #4a5568;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #090549be;
        }

        .form-group {
            margin-bottom: 1rem;
        }

        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            color: #4a5568;
            font-weight: 500;
        }

        .form-group label.required::after {
            content: " *";
            color: #e53e3e;
        }

        .form-control {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            font-size: 1rem;
            transition: border-color 0.3s, box-shadow 0.3s;
        }

        .form-control:focus {
            outline: none;
            border-color: #1c12a5ff;
            box-shadow: 0 0 0 3px rgba(53, 39, 176, 0.1);
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        @media (min-width: 768px) {
            .form-row {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        /* Buttons */
        .btn {
            display: inline-block;
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 6px;
            font-size: 1rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            text-align: center;
        }

        .btn-primary {
            background: linear-gradient(135deg, #251baaff 0%, #3a66b7ff 100%);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(46, 30, 184, 0.4);
        }

        .btn-secondary {
            background: #6c757d;
            color: white;
        }

        .btn-secondary:hover {
            background: #5a6268;
        }

        .btn-danger {
            background: #dc3545;
            color: white;
        }

        .btn-danger:hover {
            background: #c82333;
        }

        .btn-info {
            background: #17a2b8;
            color: white;
        }

        .btn-info:hover {
            background: #138496;
        }

        .btn-warning {
            background: #ffc107;
            color: #212529;
        }

        .btn-warning:hover {
            background: #e0a800;
        }

        .btn-success {
            background: #28a745;
            color: white;
        }

        .btn-success:hover {
            background: #218838;
        }

        .btn-small {
            padding: 0.375rem 0.75rem;
            font-size: 0.875rem;
        }

        .btn-group {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        .btn-full {
            width: 100%;
            margin-top: 1rem;
        }

        /* Quick Actions */
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .action-card {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            text-align: center;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s;
        }

        .action-card:hover {
            transform: translateY(-5px);
        }

        .action-card i {
            font-size: 2rem;
            margin-bottom: 1rem;
            color: #180ea5ff;
        }

        .action-card h3 {
            margin-bottom: 0.5rem;
            color: #4a5568;
        }

        /* Table Styles */
        .table-responsive {
            overflow-x: auto;
            margin-bottom: 2rem;
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
        }

        .data-table th {
            background: linear-gradient(135deg, #3c27b0ff 0%, #2f3cecff 100%);
            color: white;
            padding: 1rem;
            text-align: left;
            font-weight: 500;
            position: sticky;
            top: 0;
        }

        .data-table td {
            padding: 1rem;
            border-bottom: 1px solid #e2e8f0;
        }

        .data-table tr:last-child td {
            border-bottom: none;
        }

        .data-table tr:hover {
            background-color: #f8f9fa;
        }

        /* Badges */
        .badge {
            display: inline-block;
            padding: 0.25rem 0.5rem;
            border-radius: 20px;
            font-size: 0.75rem;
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

        .badge-info {
            background-color: #d1ecf1;
            color: #0c5460;
        }

        .badge-primary {
            background-color: #d1ecf1;
            color: #0c5460;
        }

        .badge-inactive {
            background-color: #e2e3e5;
            color: #383d41;
        }

        /* Score Indicators */
        .score-excellent {
            color: #28a745;
            font-weight: bold;
        }

        .score-good {
            color: #17a2b8;
            font-weight: bold;
        }

        .score-average {
            color: #ffc107;
            font-weight: bold;
        }

        .score-poor {
            color: #dc3545;
            font-weight: bold;
        }

        /* Status Indicators */
        .status-active {
            color: #0a0549ff;
            font-weight: 600;
        }

        .status-inactive {
            color: #dc3545;
            font-weight: 600;
        }

        .avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #276eb0ff 0%, #2826b8ff 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 1.2rem;
        }

        /* Score Card View (for mobile) */
        .score-cards {
            display: none;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 1rem;
        }

        .score-card {
            background: white;
            border-radius: 10px;
            padding: 1.5rem;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            border-left: 4px solid #0f068fff;
        }

        .score-card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 1px solid #e2e8f0;
        }

        .score-card-info h3 {
            margin-bottom: 0.25rem;
            color: #4a5568;
        }

        .score-card-info p {
            color: #718096;
            font-size: 0.875rem;
        }

        .score-card-details {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 0.75rem;
            margin-bottom: 1rem;
        }

        .detail-item label {
            display: block;
            color: #3867adff;
            font-size: 0.75rem;
            margin-bottom: 0.25rem;
        }

        .detail-item span {
            font-weight: 500;
            color: #284f92ff;
        }

        .score-value {
            font-size: 1.5rem;
            font-weight: bold;
            text-align: center;
            padding: 0.5rem;
            border-radius: 8px;
            margin: 0.5rem 0;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .container {
                padding: 10px;
            }

            .header h1 {
                font-size: 1.5rem;
            }

            .nav-links {
                flex-direction: column;
                gap: 0.5rem;
            }

            .form-section {
                padding: 1rem;
            }

            .data-table {
                display: none;
            }

            .score-cards {
                display: grid;
            }

            .action-card {
                padding: 1rem;
            }

            .filter-section {
                position: static;
            }

            .form-row {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 480px) {
            .header h1 {
                font-size: 1.2rem;
            }

            .form-control,
            .btn {
                padding: 0.5rem;
            }

            .score-card {
                padding: 1rem;
            }

            .score-card-details {
                grid-template-columns: 1fr;
            }

            .quick-actions {
                grid-template-columns: 1fr;
            }
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: #296aa3ff;
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            color: #dee2e6;
        }

        /* Print Styles */
        @media print {
            .nav-links,
            .form-section,
            .btn-group,
            .filter-section,
            .quick-actions,
            .action-buttons {
                display: none;
            }

            .data-table {
                box-shadow: none;
                border: 1px solid #ddd;
            }

            .score-cards {
                display: none;
            }
        }

        /* Search and Filter */
        .search-box {
            position: relative;
            margin-bottom: 1rem;
        }

        .search-box input {
            padding-left: 2.5rem;
        }

        .search-icon {
            position: absolute;
            left: 0.75rem;
            top: 50%;
            transform: translateY(-50%);
            color: #2f5792ff;
        }

        .filter-tags {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin-top: 1rem;
        }

        .filter-tag {
            background: #e2e8f0;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.875rem;
            color: #254a8aff;
        }

        .filter-tag .remove {
            margin-left: 0.5rem;
            cursor: pointer;
            color: #e53e3e;
        }

        /* Statistics */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            text-align: center;
        }

        .stat-card h3 {
            color: #1b386bff;
            margin-bottom: 0.5rem;
            font-size: 0.875rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .stat-card .value {
            font-size: 2rem;
            font-weight: bold;
            color: #0a0549ff;
        }

        .stat-card .subtext {
            color: #234b86ff;
            font-size: 0.875rem;
            margin-top: 0.5rem;
        }

        /* File Upload */
        .file-upload {
            border: 2px dashed #e2e8f0;
            border-radius: 8px;
            padding: 2rem;
            text-align: center;
            transition: border-color 0.3s;
        }

        .file-upload:hover {
            border-color: #0a0549ff;
        }

        .file-upload input[type="file"] {
            display: none;
        }

        .file-upload label {
            display: inline-block;
            padding: 0.75rem 1.5rem;
            background: #f8f9fa;
            border-radius: 6px;
            cursor: pointer;
            transition: background 0.3s;
        }

        .file-upload label:hover {
            background: #e9ecef;
        }

        .file-info {
            margin-top: 1rem;
            font-size: 0.875rem;
            color: #2e538bff;
        }

        /* Score Color Classes */
        .score-90-100 { background-color: #d4edda; color: #150d85ff; }
        .score-80-89 { background-color: #c3e6cb; color: #150d85ff; }
        .score-70-79 { background-color: #d1ecf1; color: #0d3896ff; }
        .score-60-69 { background-color: #bee5eb; color: #1e2cf0ff; }
        .score-50-59 { background-color: #fff3cd; color: #856404; }
        .score-40-49 { background-color: #ffeaa7; color: #856404; }
        .score-0-39 { background-color: #f8d7da; color: #8d252fff; }

        /* Action Buttons Container */
        .action-buttons {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        /* Progress Bar */
        .progress {
            height: 10px;
            background-color: #e9ecef;
            border-radius: 5px;
            overflow: hidden;
            margin: 0.5rem 0;
        }

        .progress-bar {
            height: 100%;
            background: linear-gradient(135deg, #9C27B0 0%, #673AB7 100%);
            border-radius: 5px;
            transition: width 0.3s ease;
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <h1>📊 Manage Scores</h1>
            <div class="header-info">
                <div class="nav-links">
                    <a href="dashboard.php">Dashboard</a>
                    <a href="students.php">Students</a>
                    <a href="subjects.php">Subjects</a>
                    <a href="classes.php">Classes</a>
                    <?php if ($_SESSION['role'] === 'admin'): ?>
                        <a href="users.php">Users</a>
                        <a href="teachers.php">Teachers</a>
                    <?php endif; ?>
                    <a href="logout.php">Logout</a>
                </div>
            </div>
        </div>

        <!-- Messages -->
        <?php if ($message): ?>
            <div class="message success"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="message error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <h3>Total Scores</h3>
                <div class="value"><?php echo $stats['total_scores']; ?></div>
                <div class="subtext">Recorded scores</div>
            </div>
            <div class="stat-card">
                <h3>Average Score</h3>
                <div class="value"><?php echo number_format($stats['average_score'] ?? 0, 1); ?></div>
                <div class="subtext">Overall average</div>
            </div>
            <div class="stat-card">
                <h3>Highest Score</h3>
                <div class="value"><?php echo $stats['highest_score'] ?? 'N/A'; ?></div>
                <div class="subtext">Best performance</div>
            </div>
            <div class="stat-card">
                <h3>Total Students</h3>
                <div class="value"><?php echo $stats['total_students']; ?></div>
                <div class="subtext">With scores</div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="quick-actions">
            <div class="action-card">
                <div>➕</div>
                <h3>Add New Score</h3>
                <p>Record a student's score</p>
                <a href="#add-form" class="btn btn-primary btn-small">Add Now</a>
            </div>
            <div class="action-card">
                <div>📤</div>
                <h3>Bulk Upload</h3>
                <p>Upload multiple scores</p>
                <a href="#bulk-form" class="btn btn-info btn-small">Upload</a>
            </div>
            <div class="action-card">
                <div>📊</div>
                <h3>View Reports</h3>
                <p>Performance analysis</p>
                <a href="reports.php?type=scores" class="btn btn-warning btn-small">View</a>
            </div>
            <div class="action-card">
                <div>📋</div>
                <h3>Export Data</h3>
                <p>Download score sheets</p>
                <button onclick="exportScores()" class="btn btn-success btn-small">Export</button>
            </div>
        </div>

        <div class="main-content">
            <!-- Filter Section -->
            <div class="filter-section">
                <h2>🔍 Filter Scores</h2>
                <form method="GET" action="">
                    <div class="form-group">
                        <div class="search-box">
                            <span class="search-icon">🔍</span>
                            <input type="text" 
                                   name="search" 
                                   class="form-control" 
                                   placeholder="Search by student, subject..."
                                   value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Student</label>
                        <select name="student_id" class="form-control">
                            <option value="">All Students</option>
                            <?php while ($student = $students_result->fetch_assoc()): ?>
                                <option value="<?php echo $student['id']; ?>"
                                    <?php if (isset($_GET['student_id']) && $_GET['student_id'] == $student['id']) echo 'selected'; ?>>
                                    <?php echo htmlspecialchars($student['full_name'] . ' (' . $student['index_number'] . ')'); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                        <?php $students_result->data_seek(0); // Reset pointer ?>
                    </div>
                    
                    <div class="form-group">
                        <label>Subject</label>
                        <select name="subject_id" class="form-control">
                            <option value="">All Subjects</option>
                            <?php while ($subject = $subjects_result->fetch_assoc()): ?>
                                <option value="<?php echo $subject['id']; ?>"
                                    <?php if (isset($_GET['subject_id']) && $_GET['subject_id'] == $subject['id']) echo 'selected'; ?>>
                                    <?php echo htmlspecialchars($subject['subject_name'] . ($subject['class_name'] ? ' - ' . $subject['class_name'] : '')); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                        <?php $subjects_result->data_seek(0); // Reset pointer ?>
                    </div>
                    
                    <div class="form-group">
                        <label>Class</label>
                        <select name="class_id" class="form-control">
                            <option value="">All Classes</option>
                            <?php while ($class = $classes_result->fetch_assoc()): ?>
                                <option value="<?php echo $class['id']; ?>"
                                    <?php if (isset($_GET['class_id']) && $_GET['class_id'] == $class['id']) echo 'selected'; ?>>
                                    <?php echo htmlspecialchars($class['class_name']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                        <?php $classes_result->data_seek(0); // Reset pointer ?>
                    </div>
                    
                    <div class="form-group">
                        <label>Term</label>
                        <select name="term" class="form-control">
                            <option value="">All Terms</option>
                            <?php while ($term = $terms_result->fetch_assoc()): ?>
                                <option value="<?php echo $term['term']; ?>"
                                    <?php if (isset($_GET['term']) && $_GET['term'] == $term['term']) echo 'selected'; ?>>
                                    <?php echo htmlspecialchars($term['term']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                        <?php $terms_result->data_seek(0); // Reset pointer ?>
                    </div>
                    
                    <div class="btn-group">
                        <button type="submit" class="btn btn-primary">Apply Filters</button>
                        <a href="scores.php" class="btn btn-secondary">Clear</a>
                    </div>
                    
                    <?php if (isset($_GET['search']) || isset($_GET['student_id']) || isset($_GET['subject_id']) || isset($_GET['class_id']) || isset($_GET['term'])): ?>
                        <div class="filter-tags">
                            <?php if (isset($_GET['search']) && !empty($_GET['search'])): ?>
                                <span class="filter-tag">
                                    Search: <?php echo htmlspecialchars($_GET['search']); ?>
                                    <span class="remove" onclick="removeFilter('search')">×</span>
                                </span>
                            <?php endif; ?>
                            <?php if (isset($_GET['student_id']) && !empty($_GET['student_id'])): 
                                $student_stmt = $conn->prepare("SELECT u.full_name FROM students s JOIN users u ON s.user_id = u.id WHERE s.id = ?");
                                $student_stmt->bind_param("i", $_GET['student_id']);
                                $student_stmt->execute();
                                $student_result = $student_stmt->get_result();
                                $student_name = $student_result->fetch_assoc()['full_name'] ?? 'Unknown';
                                $student_stmt->close();
                            ?>
                                <span class="filter-tag">
                                    Student: <?php echo htmlspecialchars($student_name); ?>
                                    <span class="remove" onclick="removeFilter('student_id')">×</span>
                                </span>
                            <?php endif; ?>
                            <?php if (isset($_GET['subject_id']) && !empty($_GET['subject_id'])): 
                                $subject_stmt = $conn->prepare("SELECT subject_name FROM subjects WHERE id = ?");
                                $subject_stmt->bind_param("i", $_GET['subject_id']);
                                $subject_stmt->execute();
                                $subject_result = $subject_stmt->get_result();
                                $subject_name = $subject_result->fetch_assoc()['subject_name'] ?? 'Unknown';
                                $subject_stmt->close();
                            ?>
                                <span class="filter-tag">
                                    Subject: <?php echo htmlspecialchars($subject_name); ?>
                                    <span class="remove" onclick="removeFilter('subject_id')">×</span>
                                </span>
                            <?php endif; ?>
                            <?php if (isset($_GET['class_id']) && !empty($_GET['class_id'])): 
                                $class_stmt = $conn->prepare("SELECT class_name FROM classes WHERE id = ?");
                                $class_stmt->bind_param("i", $_GET['class_id']);
                                $class_stmt->execute();
                                $class_result = $class_stmt->get_result();
                                $class_name = $class_result->fetch_assoc()['class_name'] ?? 'Unknown';
                                $class_stmt->close();
                            ?>
                                <span class="filter-tag">
                                    Class: <?php echo htmlspecialchars($class_name); ?>
                                    <span class="remove" onclick="removeFilter('class_id')">×</span>
                                </span>
                            <?php endif; ?>
                            <?php if (isset($_GET['term']) && !empty($_GET['term'])): ?>
                                <span class="filter-tag">
                                    Term: <?php echo htmlspecialchars($_GET['term']); ?>
                                    <span class="remove" onclick="removeFilter('term')">×</span>
                                </span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </form>
            </div>

            <!-- Main Content Area -->
            <div>
                <!-- Add/Edit Score Form -->
                <div class="form-section" id="add-form">
                    <h2><?php echo $edit_score ? '✏️ Edit Score' : '➕ Add New Score'; ?></h2>
                    <form method="POST" action="">
                        <input type="hidden" name="action" value="<?php echo $edit_score ? 'edit' : 'add'; ?>">
                        <?php if ($edit_score): ?>
                            <input type="hidden" name="score_id" value="<?php echo $edit_score['id']; ?>">
                        <?php endif; ?>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label class="required">Student</label>
                                <select name="student_id" class="form-control" required>
                                    <option value="">-- Select Student --</option>
                                    <?php while ($student = $students_result->fetch_assoc()): ?>
                                        <option value="<?php echo $student['id']; ?>"
                                            <?php if ($edit_score && $edit_score['student_id'] == $student['id']) echo 'selected'; ?>>
                                            <?php echo htmlspecialchars($student['full_name'] . ' (' . $student['index_number'] . ') - ' . $student['class_name']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                                <?php $students_result->data_seek(0); // Reset pointer ?>
                            </div>
                            
                            <div class="form-group">
                                <label class="required">Subject</label>
                                <select name="subject_id" class="form-control" required>
                                    <option value="">-- Select Subject --</option>
                                    <?php while ($subject = $subjects_result->fetch_assoc()): ?>
                                        <option value="<?php echo $subject['id']; ?>"
                                            <?php if ($edit_score && $edit_score['subject_id'] == $subject['id']) echo 'selected'; ?>>
                                            <?php echo htmlspecialchars($subject['subject_name'] . ($subject['class_name'] ? ' - ' . $subject['class_name'] : '')); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                                <?php $subjects_result->data_seek(0); // Reset pointer ?>
                            </div>
                            
                            <div class="form-group">
                                <label class="required">Score (0-100)</label>
                                <input type="number" 
                                       name="score" 
                                       class="form-control" 
                                       min="0" 
                                       max="100" 
                                       step="0.1"
                                       required 
                                       placeholder="Enter score"
                                       value="<?php echo $edit_score ? htmlspecialchars($edit_score['score']) : ''; ?>">
                                <div class="progress">
                                    <div class="progress-bar" id="score-progress" style="width: <?php echo $edit_score ? $edit_score['score'] : 0; ?>%"></div>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label class="required">Term</label>
                                <input type="text" 
                                       name="term" 
                                       class="form-control" 
                                       required 
                                       placeholder="e.g., Term 1, Mid-term, Final"
                                       value="<?php echo $edit_score ? htmlspecialchars($edit_score['term']) : ''; ?>">
                            </div>
                        </div>
                        
                        <div class="btn-group">
                            <button type="submit" class="btn btn-primary">
                                <?php echo $edit_score ? 'Update Score' : 'Add Score'; ?>
                            </button>
                            <?php if ($edit_score): ?>
                                <a href="scores.php" class="btn btn-secondary">Cancel</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>

                <!-- Bulk Upload Form -->
                <div class="form-section" id="bulk-form">
                    <h2>📤 Bulk Upload Scores</h2>
                    <form method="POST" action="" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="bulk_upload">
                        
                        <div class="form-group">
                            <label>Upload CSV File</label>
                            <div class="file-upload">
                                <input type="file" id="scores_file" name="scores_file" accept=".csv" required>
                                <label for="scores_file">
                                    📁 Choose CSV File
                                </label>
                                <div class="file-info" id="file-info">No file chosen</div>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label>CSV Format</label>
                            <div style="background: #f8f9fa; padding: 1rem; border-radius: 6px; font-size: 0.875rem;">
                                <p><strong>Required columns:</strong> student_id, subject_id, score, term</p>
                                <p><strong>Example:</strong></p>
                                <pre style="background: white; padding: 0.5rem; border-radius: 4px; overflow-x: auto;">
student_id,subject_id,score,term
1,5,85,Term 1
1,6,92,Term 1
2,5,78,Term 1</pre>
                            </div>
                        </div>
                        
                        <div class="btn-group">
                            <button type="submit" class="btn btn-info">Upload Scores</button>
                            <a href="sample_scores.csv" class="btn btn-secondary" download>Download Sample</a>
                        </div>
                    </form>
                </div>

                <!-- Action Buttons for Scores List -->
                <div class="action-buttons">
                    <h2 style="margin: 0;">📋 Scores List</h2>
                    <div class="btn-group">
                        <button onclick="printScores()" class="btn btn-small btn-secondary">Print</button>
                        <button onclick="exportScores()" class="btn btn-small btn-success">Export CSV</button>
                        <button onclick="calculateAverage()" class="btn btn-small btn-info">Calculate Average</button>
                    </div>
                </div>

                <!-- Scores List -->
                <div class="form-section">
                    <div class="table-responsive">
                        <?php if ($scores_result->num_rows > 0): ?>
                            <!-- Desktop Table -->
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Student</th>
                                        <th>Subject</th>
                                        <th>Score</th>
                                        <th>Grade</th>
                                        <th>Term</th>
                                        <th>Class</th>
                                        <th>Date</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($score = $scores_result->fetch_assoc()): 
                                        $score_class = '';
                                        if ($score['score'] >= 90) $score_class = 'score-90-100';
                                        elseif ($score['score'] >= 80) $score_class = 'score-80-89';
                                        elseif ($score['score'] >= 70) $score_class = 'score-70-79';
                                        elseif ($score['score'] >= 60) $score_class = 'score-60-69';
                                        elseif ($score['score'] >= 50) $score_class = 'score-50-59';
                                        elseif ($score['score'] >= 40) $score_class = 'score-40-49';
                                        else $score_class = 'score-0-39';
                                    ?>
                                        <tr>
                                            <td><?php echo $score['id']; ?></td>
                                            <td>
                                                <div style="display: flex; align-items: center; gap: 10px;">
                                                    <div class="avatar">
                                                        <?php echo strtoupper(substr($score['student_name'], 0, 1)); ?>
                                                    </div>
                                                    <div>
                                                        <strong><?php echo htmlspecialchars($score['student_name']); ?></strong>
                                                        <div style="font-size: 0.875rem; color: #666;">
                                                            <?php echo htmlspecialchars($score['index_number']); ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td><?php echo htmlspecialchars($score['subject_name']); ?></td>
                                            <td>
                                                <div class="score-value <?php echo $score_class; ?>">
                                                    <?php echo $score['score']; ?>
                                                </div>
                                            </td>
                                            <td>
                                                <?php 
                                                if ($score['score'] >= 90) echo 'A+';
                                                elseif ($score['score'] >= 80) echo 'A';
                                                elseif ($score['score'] >= 70) echo 'B';
                                                elseif ($score['score'] >= 60) echo 'C';
                                                elseif ($score['score'] >= 50) echo 'D';
                                                elseif ($score['score'] >= 40) echo 'E';
                                                else echo 'F';
                                                ?>
                                            </td>
                                            <td>
                                                <span class="badge badge-info"><?php echo htmlspecialchars($score['term']); ?></span>
                                            </td>
                                            <td>
                                                <?php if ($score['class_name']): ?>
                                                    <span class="badge badge-primary"><?php echo htmlspecialchars($score['class_name']); ?></span>
                                                <?php else: ?>
                                                    <span class="badge badge-warning">No Class</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo date('M d, Y', strtotime($score['created_at'])); ?></td>
                                            <td>
                                                <div class="btn-group">
                                                    <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'teacher'): ?>
                                                        <a href="scores.php?edit=<?php echo $score['id']; ?>" 
                                                           class="btn btn-small btn-primary">Edit</a>
                                                        <form method="POST" action="" style="display: inline;">
                                                            <input type="hidden" name="action" value="delete">
                                                            <input type="hidden" name="score_id" value="<?php echo $score['id']; ?>">
                                                            <button type="submit" 
                                                                    class="btn btn-small btn-danger"
                                                                    onclick="return confirm('Are you sure you want to delete this score?');">
                                                                Delete
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                    <a href="score_details.php?id=<?php echo $score['id']; ?>" 
                                                       class="btn btn-small btn-secondary">View</a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>

                            <!-- Mobile Cards -->
                            <div class="score-cards">
                                <?php $scores_result->data_seek(0); // Reset pointer for cards ?>
                                <?php while ($score = $scores_result->fetch_assoc()): 
                                    $score_class = '';
                                    if ($score['score'] >= 90) $score_class = 'score-90-100';
                                    elseif ($score['score'] >= 80) $score_class = 'score-80-89';
                                    elseif ($score['score'] >= 70) $score_class = 'score-70-79';
                                    elseif ($score['score'] >= 60) $score_class = 'score-60-69';
                                    elseif ($score['score'] >= 50) $score_class = 'score-50-59';
                                    elseif ($score['score'] >= 40) $score_class = 'score-40-49';
                                    else $score_class = 'score-0-39';
                                ?>
                                    <div class="score-card">
                                        <div class="score-card-header">
                                            <div class="score-card-info">
                                                <h3><?php echo htmlspecialchars($score['student_name']); ?></h3>
                                                <p><?php echo htmlspecialchars($score['subject_name']); ?></p>
                                            </div>
                                            <div class="score-value <?php echo $score_class; ?>">
                                                <?php echo $score['score']; ?>
                                            </div>
                                        </div>
                                        
                                        <div class="score-card-details">
                                            <div class="detail-item">
                                                <label>Index No.</label>
                                                <span><?php echo htmlspecialchars($score['index_number']); ?></span>
                                            </div>
                                            <div class="detail-item">
                                                <label>Term</label>
                                                <span><?php echo htmlspecialchars($score['term']); ?></span>
                                            </div>
                                            <div class="detail-item">
                                                <label>Class</label>
                                                <span>
                                                    <?php if ($score['class_name']): ?>
                                                        <?php echo htmlspecialchars($score['class_name']); ?>
                                                    <?php else: ?>
                                                        No Class
                                                    <?php endif; ?>
                                                </span>
                                            </div>
                                            <div class="detail-item">
                                                <label>Date</label>
                                                <span><?php echo date('M d, Y', strtotime($score['created_at'])); ?></span>
                                            </div>
                                            <div class="detail-item">
                                                <label>Grade</label>
                                                <span>
                                                    <?php 
                                                    if ($score['score'] >= 90) echo 'A+';
                                                    elseif ($score['score'] >= 80) echo 'A';
                                                    elseif ($score['score'] >= 70) echo 'B';
                                                    elseif ($score['score'] >= 60) echo 'C';
                                                    elseif ($score['score'] >= 50) echo 'D';
                                                    elseif ($score['score'] >= 40) echo 'E';
                                                    else echo 'F';
                                                    ?>
                                                </span>
                                            </div>
                                        </div>
                                        
                                        <div class="btn-group">
                                            <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'teacher'): ?>
                                                <a href="scores.php?edit=<?php echo $score['id']; ?>" 
                                                   class="btn btn-small btn-primary">Edit</a>
                                            <?php endif; ?>
                                            <a href="score_details.php?id=<?php echo $score['id']; ?>" 
                                               class="btn btn-small btn-secondary">View</a>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            </div>
                        <?php else: ?>
                            <div class="empty-state">
                                <div>📊</div>
                                <h3>No Scores Found</h3>
                                <p><?php echo isset($_GET['search']) ? 'Try a different search term' : 'Add your first score using the form above'; ?></p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Auto-hide messages after 5 seconds
        setTimeout(function() {
            var messages = document.querySelectorAll('.message');
            messages.forEach(function(message) {
                message.style.opacity = '0';
                message.style.transition = 'opacity 0.5s';
                setTimeout(function() {
                    message.style.display = 'none';
                }, 500);
            });
        }, 5000);

        // Remove filter
        function removeFilter(filterName) {
            const url = new URL(window.location);
            url.searchParams.delete(filterName);
            window.location.href = url.toString();
        }

        // Export scores function
        function exportScores() {
            // Get current filters
            const search = "<?php echo $_GET['search'] ?? ''; ?>";
            const studentId = "<?php echo $_GET['student_id'] ?? ''; ?>";
            const subjectId = "<?php echo $_GET['subject_id'] ?? ''; ?>";
            const classId = "<?php echo $_GET['class_id'] ?? ''; ?>";
            const term = "<?php echo $_GET['term'] ?? ''; ?>";
            
            // Build export URL
            let exportUrl = 'export_scores.php?';
            if (search) exportUrl += 'search=' + encodeURIComponent(search) + '&';
            if (studentId) exportUrl += 'student_id=' + studentId + '&';
            if (subjectId) exportUrl += 'subject_id=' + subjectId + '&';
            if (classId) exportUrl += 'class_id=' + classId + '&';
            if (term) exportUrl += 'term=' + encodeURIComponent(term);
            
            // Open in new tab
            window.open(exportUrl, '_blank');
        }

        // Print scores
        function printScores() {
            window.print();
        }

        // Calculate average
        function calculateAverage() {
            const scores = document.querySelectorAll('.score-value');
            let total = 0;
            let count = 0;
            
            scores.forEach(function(scoreElement) {
                const score = parseInt(scoreElement.textContent);
                if (!isNaN(score)) {
                    total += score;
                    count++;
                }
            });
            
            if (count > 0) {
                const average = total / count;
                alert(`Average Score: ${average.toFixed(1)}\nTotal Scores: ${count}`);
            } else {
                alert('No scores found to calculate average.');
            }
        }

        // Form validation
        document.addEventListener('DOMContentLoaded', function() {
            const forms = document.querySelectorAll('form');
            forms.forEach(function(form) {
                form.addEventListener('submit', function(e) {
                    const requiredFields = form.querySelectorAll('[required]');
                    let isValid = true;
                    
                    requiredFields.forEach(function(field) {
                        if (!field.value.trim()) {
                            isValid = false;
                            field.style.borderColor = '#e53e3e';
                        } else {
                            field.style.borderColor = '';
                        }
                    });
                    
                    if (!isValid) {
                        e.preventDefault();
                        alert('Please fill all required fields!');
                    }
                });
            });

            // Score input progress bar
            const scoreInput = document.querySelector('input[name="score"]');
            const progressBar = document.getElementById('score-progress');
            
            if (scoreInput && progressBar) {
                scoreInput.addEventListener('input', function() {
                    const value = Math.min(100, Math.max(0, parseInt(this.value) || 0));
                    progressBar.style.width = value + '%';
                    
                    // Update color based on score
                    if (value >= 90) progressBar.style.background = 'linear-gradient(135deg, #28a745 0%, #155724 100%)';
                    else if (value >= 80) progressBar.style.background = 'linear-gradient(135deg, #28a745 0%, #28a745 100%)';
                    else if (value >= 70) progressBar.style.background = 'linear-gradient(135deg, #17a2b8 0%, #0c5460 100%)';
                    else if (value >= 60) progressBar.style.background = 'linear-gradient(135deg, #17a2b8 0%, #17a2b8 100%)';
                    else if (value >= 50) progressBar.style.background = 'linear-gradient(135deg, #ffc107 0%, #856404 100%)';
                    else if (value >= 40) progressBar.style.background = 'linear-gradient(135deg, #ffc107 0%, #ffc107 100%)';
                    else progressBar.style.background = 'linear-gradient(135deg, #dc3545 0%, #721c24 100%)';
                });
            }

            // File upload display
            const fileInput = document.getElementById('scores_file');
            const fileInfo = document.getElementById('file-info');
            
            if (fileInput && fileInfo) {
                fileInput.addEventListener('change', function() {
                    if (this.files.length > 0) {
                        fileInfo.textContent = this.files[0].name + ' (' + (this.files[0].size / 1024).toFixed(2) + ' KB)';
                    } else {
                        fileInfo.textContent = 'No file chosen';
                    }
                });
            }
        });

        // Quick score calculation
        function quickCalculate() {
            const scoreInput = document.querySelector('input[name="score"]');
            if (scoreInput) {
                // This could be extended to calculate based on other criteria
                alert('Quick calculation feature can be implemented here.');
            }
        }

        // Bulk upload validation
        function validateBulkUpload() {
            const fileInput = document.getElementById('scores_file');
            if (!fileInput || !fileInput.files.length) {
                alert('Please select a CSV file to upload.');
                return false;
            }
            
            const fileName = fileInput.files[0].name.toLowerCase();
            if (!fileName.endsWith('.csv')) {
                alert('Please upload a CSV file.');
                return false;
            }
            
            return confirm('Are you sure you want to upload this file? This will add multiple scores to the system.');
        }

        // Grade calculator
        function calculateGrade(score) {
            if (score >= 90) return 'A+';
            if (score >= 80) return 'A';
            if (score >= 70) return 'B';
            if (score >= 60) return 'C';
            if (score >= 50) return 'D';
            if (score >= 40) return 'E';
            return 'F';
        }
    </script>
</body>
</html>
<?php 
// Close connections
$stmt->close();
$conn->close(); 
?>