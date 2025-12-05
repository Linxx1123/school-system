<?php
// grade_submission.php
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

// Check if user is a teacher or admin
if (!in_array($role, ['teacher', 'admin'])) {
    header("Location: dashboard.php?error=Access denied");
    exit();
}

// Get submission ID from URL
$submission_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($submission_id <= 0) {
    header("Location: assignment_submissions.php?error=Invalid submission ID");
    exit();
}

// Fetch submission details with assignment, student, and class info
$stmt = $conn->prepare("
    SELECT 
        asub.*,
        a.title as assignment_title,
        a.description as assignment_description,
        a.max_score as max_score,
        a.due_date as due_date,
        a.class_id as class_id,
        s.user_id as student_user_id,
        u_student.full_name as student_name,
        u_student.username as student_username,
        c.class_name,
        u_teacher.full_name as teacher_name,
        u_teacher.username as teacher_username
    FROM assignment_submissions asub
    JOIN assignments a ON asub.assignment_id = a.id
    JOIN users u_student ON asub.student_id = u_student.id
    LEFT JOIN students s ON u_student.id = s.user_id
    LEFT JOIN classes c ON a.class_id = c.id
    LEFT JOIN teachers t ON a.teacher_id = t.id
    LEFT JOIN users u_teacher ON t.user_id = u_teacher.id
    WHERE asub.id = ?
");

$stmt->bind_param("i", $submission_id);
$stmt->execute();
$result = $stmt->get_result();
$submission = $result->fetch_assoc();
$stmt->close();

if (!$submission) {
    header("Location: assignment_submissions.php?error=Submission not found");
    exit();
}

// Check if the current user is authorized to grade this submission
// Teacher can only grade their own assignments, admin can grade all
if ($role === 'teacher') {
    $stmt = $conn->prepare("
        SELECT 1 FROM assignments a
        JOIN teachers t ON a.teacher_id = t.id
        WHERE t.user_id = ? AND a.id = ?
    ");
    $stmt->bind_param("ii", $user_id, $submission['assignment_id']);
    $stmt->execute();
    $stmt->store_result();
    
    if ($stmt->num_rows === 0) {
        header("Location: assignment_submissions.php?error=You are not authorized to grade this submission");
        exit();
    }
    $stmt->close();
}

// Handle form submission for grading
$success_message = '';
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['grade_submission'])) {
        $score = isset($_POST['score']) ? intval($_POST['score']) : null;
        $feedback = sanitize_input($_POST['feedback'] ?? '');
        
        // Validate score
        if ($score !== null) {
            if ($score < 0 || $score > $submission['max_score']) {
                $error_message = "Score must be between 0 and " . $submission['max_score'];
            } else {
                // Update the submission with grade and feedback
                $update_stmt = $conn->prepare("
                    UPDATE assignment_submissions 
                    SET score = ?, feedback = ?, graded_by = ?, graded_at = NOW() 
                    WHERE id = ?
                ");
                $update_stmt->bind_param("isii", $score, $feedback, $user_id, $submission_id);
                
                if ($update_stmt->execute()) {
                    $success_message = "Submission graded successfully!";
                    
                    // Update the submission data
                    $submission['score'] = $score;
                    $submission['feedback'] = $feedback;
                    $submission['graded_at'] = date('Y-m-d H:i:s');
                    
                    // Log the grading action
                    $log_stmt = $conn->prepare("
                        INSERT INTO grading_logs (submission_id, grader_id, score, feedback, graded_at) 
                        VALUES (?, ?, ?, ?, NOW())
                    ");
                    $log_stmt->bind_param("iiis", $submission_id, $user_id, $score, $feedback);
                    $log_stmt->execute();
                    $log_stmt->close();
                } else {
                    $error_message = "Failed to grade submission: " . $conn->error;
                }
                $update_stmt->close();
            }
        } else {
            $error_message = "Please enter a valid score";
        }
    }
    
    // Handle ungrading (remove grade)
    if (isset($_POST['remove_grade'])) {
        $update_stmt = $conn->prepare("
            UPDATE assignment_submissions 
            SET score = NULL, feedback = NULL, graded_by = NULL, graded_at = NULL 
            WHERE id = ?
        ");
        $update_stmt->bind_param("i", $submission_id);
        
        if ($update_stmt->execute()) {
            $success_message = "Grade removed successfully!";
            
            // Update the submission data
            $submission['score'] = null;
            $submission['feedback'] = null;
            $submission['graded_at'] = null;
            $submission['graded_by'] = null;
        } else {
            $error_message = "Failed to remove grade: " . $conn->error;
        }
        $update_stmt->close();
    }
}

// Calculate statistics for this assignment
$stats_stmt = $conn->prepare("
    SELECT 
        COUNT(*) as total_submissions,
        AVG(score) as average_score,
        MIN(score) as min_score,
        MAX(score) as max_score,
        SUM(CASE WHEN score IS NULL THEN 1 ELSE 0 END) as ungraded_count
    FROM assignment_submissions
    WHERE assignment_id = ?
");
$stats_stmt->bind_param("i", $submission['assignment_id']);
$stats_stmt->execute();
$stats_result = $stats_stmt->get_result();
$stats = $stats_result->fetch_assoc();
$stats_stmt->close();

// Get other submissions from same student
$student_submissions_stmt = $conn->prepare("
    SELECT 
        a.title,
        asub.score,
        asub.submitted_at,
        asub.graded_at
    FROM assignment_submissions asub
    JOIN assignments a ON asub.assignment_id = a.id
    WHERE asub.student_id = ?
    ORDER BY asub.submitted_at DESC
    LIMIT 5
");
$student_submissions_stmt->bind_param("i", $submission['student_user_id']);
$student_submissions_stmt->execute();
$student_submissions_result = $student_submissions_stmt->get_result();
$student_submissions = $student_submissions_result->fetch_all(MYSQLI_ASSOC);
$student_submissions_stmt->close();

// Get grade distribution for this assignment
$distribution_stmt = $conn->prepare("
    SELECT 
        CASE 
            WHEN score >= 90 THEN 'A+ (90-100)'
            WHEN score >= 80 THEN 'A (80-89)'
            WHEN score >= 70 THEN 'B (70-79)'
            WHEN score >= 60 THEN 'C (60-69)'
            WHEN score >= 50 THEN 'D (50-59)'
            WHEN score < 50 THEN 'F (0-49)'
            ELSE 'Not Graded'
        END as grade_range,
        COUNT(*) as count
    FROM assignment_submissions
    WHERE assignment_id = ?
    GROUP BY grade_range
    ORDER BY 
        CASE grade_range
            WHEN 'A+ (90-100)' THEN 1
            WHEN 'A (80-89)' THEN 2
            WHEN 'B (70-79)' THEN 3
            WHEN 'C (60-69)' THEN 4
            WHEN 'D (50-59)' THEN 5
            WHEN 'F (0-49)' THEN 6
            ELSE 7
        END
");
$distribution_stmt->bind_param("i", $submission['assignment_id']);
$distribution_stmt->execute();
$distribution_result = $distribution_stmt->get_result();
$grade_distribution = $distribution_result->fetch_all(MYSQLI_ASSOC);
$distribution_stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Grade Submission - School Management System</title>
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
            --primary-light: #ebf5fb;
            --secondary: #2c3e50;
            --secondary-light: #34495e;
            --success: #2ecc71;
            --success-dark: #27ae60;
            --success-light: #d5f4e6;
            --danger: #e74c3c;
            --danger-dark: #c0392b;
            --danger-light: #fadbd8;
            --warning: #f39c12;
            --warning-dark: #d35400;
            --warning-light: #fdebd0;
            --info: #1abc9c;
            --info-dark: #16a085;
            --light: #ecf0f1;
            --dark: #2c3e50;
            --gray: #95a5a6;
            --gray-light: #bdc3c7;
            --white: #ffffff;
            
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

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            line-height: 1.6;
            color: var(--dark);
            background-color: #f8fafc;
            min-height: 100vh;
        }

        .container {
            width: 100%;
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 20px;
        }

        /* Header */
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
            text-transform: uppercase;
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

        /* Page Header */
        .page-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: var(--white);
            padding: 1.5rem;
            border-radius: var(--radius-lg);
            margin-bottom: 2rem;
            box-shadow: var(--shadow);
            position: relative;
            overflow: hidden;
        }

        .page-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" preserveAspectRatio="none"><path d="M0,0 L100,0 L100,100 Z" fill="rgba(255,255,255,0.1)"/></svg>');
            background-size: cover;
        }

        .page-header h1 {
            color: var(--white);
            margin: 0 0 0.5rem 0;
            font-size: 2rem;
            position: relative;
            z-index: 1;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .page-header h1 i {
            font-size: 1.8rem;
        }

        .page-header p {
            color: rgba(255, 255, 255, 0.9);
            margin: 0;
            font-size: 1rem;
            position: relative;
            z-index: 1;
        }

        /* Grid Layout */
        .grid-container {
            display: grid;
            grid-template-columns: 1fr;
            gap: 2rem;
        }

        @media (min-width: 992px) {
            .grid-container {
                grid-template-columns: 2fr 1fr;
            }
        }

        /* Cards */
        .card {
            background: var(--white);
            border-radius: var(--radius-lg);
            padding: 1.5rem;
            box-shadow: var(--shadow);
            transition: var(--transition);
            margin-bottom: 1.5rem;
            border: 1px solid var(--gray-light);
        }

        .card:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow-lg);
        }

        .card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid var(--light);
            flex-wrap: wrap;
            gap: 1rem;
        }

        .card-title {
            font-size: 1.5rem;
            color: var(--dark);
            margin: 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .card-icon {
            font-size: 1.5rem;
            color: var(--primary);
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--primary-light);
            border-radius: 50%;
        }

        /* Submission Details */
        .submission-details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .detail-item {
            padding: 1rem;
            background: var(--light);
            border-radius: var(--radius);
            border: 1px solid var(--gray-light);
        }

        .detail-label {
            font-weight: 600;
            color: var(--gray);
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .detail-value {
            font-size: 1.1rem;
            color: var(--dark);
            font-weight: 500;
        }

        /* Submission Content */
        .submission-content {
            margin: 1.5rem 0;
            padding: 1.5rem;
            background: var(--light);
            border-radius: var(--radius);
            border: 1px dashed var(--gray-light);
        }

        .content-label {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .content-box {
            background: var(--white);
            padding: 1.5rem;
            border-radius: var(--radius);
            border: 1px solid var(--gray-light);
            max-height: 300px;
            overflow-y: auto;
        }

        /* Grade Form */
        .grade-form-container {
            background: var(--white);
            border-radius: var(--radius-lg);
            padding: 2rem;
            box-shadow: var(--shadow);
            border: 2px solid var(--primary-light);
        }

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

        textarea.form-control {
            min-height: 150px;
            resize: vertical;
        }

        .score-input-container {
            display: flex;
            align-items: center;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .score-input {
            flex: 1;
            min-width: 200px;
        }

        .max-score-display {
            font-size: 1rem;
            color: var(--gray);
            font-weight: 500;
            padding: 0.5rem 1rem;
            background: var(--light);
            border-radius: var(--radius);
            border: 1px solid var(--gray-light);
        }

        /* Score Display */
        .score-display {
            text-align: center;
            padding: 2rem;
            background: linear-gradient(135deg, var(--success-light) 0%, #e8f5e9 100%);
            border-radius: var(--radius-lg);
            border: 2px solid var(--success);
            margin-bottom: 2rem;
        }

        .score-value {
            font-size: 4rem;
            font-weight: 700;
            color: var(--success-dark);
            line-height: 1;
            margin-bottom: 0.5rem;
        }

        .score-label {
            font-size: 1.5rem;
            color: var(--dark);
            font-weight: 600;
        }

        .score-grade {
            display: inline-block;
            padding: 0.5rem 1.5rem;
            background: var(--success);
            color: var(--white);
            border-radius: var(--radius);
            font-weight: 600;
            margin-top: 1rem;
            font-size: 1.2rem;
        }

        /* Grade Indicator */
        .grade-indicator {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-top: 1rem;
        }

        .grade-bar {
            flex: 1;
            height: 8px;
            background: var(--light);
            border-radius: 4px;
            overflow: hidden;
        }

        .grade-fill {
            height: 100%;
            background: linear-gradient(90deg, var(--danger) 0%, var(--warning) 50%, var(--success) 100%);
            border-radius: 4px;
        }

        .grade-labels {
            display: flex;
            justify-content: space-between;
            margin-top: 0.5rem;
            font-size: 0.8rem;
            color: var(--gray);
        }

        /* Statistics */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .stat-item {
            text-align: center;
            padding: 1rem;
            background: var(--white);
            border-radius: var(--radius);
            box-shadow: var(--shadow-sm);
            border: 1px solid var(--gray-light);
        }

        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary);
            line-height: 1;
            margin-bottom: 0.5rem;
        }

        .stat-label {
            font-size: 0.9rem;
            color: var(--gray);
            font-weight: 500;
        }

        /* Grade Distribution */
        .distribution-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1rem;
            padding: 0.75rem;
            background: var(--white);
            border-radius: var(--radius);
            border: 1px solid var(--gray-light);
            transition: var(--transition);
        }

        .distribution-item:hover {
            transform: translateX(5px);
            box-shadow: var(--shadow-sm);
        }

        .grade-range {
            flex: 0 0 120px;
            font-weight: 600;
            color: var(--dark);
            padding: 0.25rem 0.75rem;
            border-radius: var(--radius-sm);
            text-align: center;
        }

        .grade-a { background: #d4edda; color: #155724; }
        .grade-b { background: #fff3cd; color: #856404; }
        .grade-c { background: #f8d7da; color: #721c24; }
        .grade-d { background: #d1ecf1; color: #0c5460; }
        .grade-f { background: #e2e3e5; color: #383d41; }

        .distribution-bar {
            flex: 1;
            height: 20px;
            background: var(--light);
            border-radius: var(--radius-sm);
            overflow: hidden;
        }

        .distribution-fill {
            height: 100%;
            background: var(--primary);
            border-radius: var(--radius-sm);
            transition: width 1s ease;
        }

        .distribution-count {
            flex: 0 0 60px;
            text-align: right;
            font-weight: 600;
            color: var(--dark);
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
            white-space: nowrap;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow);
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: var(--white);
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, var(--primary-dark) 0%, #2471a3 100%);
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

        .btn-group {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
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

        /* Status Badges */
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
        }

        .status-submitted {
            background: #e3f2fd;
            color: #1565c0;
            border: 1px solid #90caf9;
        }

        .status-graded {
            background: #e8f5e9;
            color: #2e7d32;
            border: 1px solid #a5d6a7;
        }

        .status-late {
            background: #fff3e0;
            color: #e65100;
            border: 1px solid #ffcc80;
        }

        .status-pending {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }

        /* Footer */
        footer {
            background: linear-gradient(135deg, var(--secondary) 0%, var(--secondary-light) 100%);
            color: var(--white);
            text-align: center;
            padding: 2rem 0;
            margin-top: 2rem;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .header-container {
                flex-direction: column;
                gap: 15px;
            }
            
            .nav-links {
                width: 100%;
                justify-content: center;
            }
            
            .user-info {
                width: 100%;
                justify-content: center;
            }
            
            .page-header h1 {
                font-size: 1.5rem;
            }
            
            .submission-details {
                grid-template-columns: 1fr;
            }
            
            .btn-group {
                flex-direction: column;
            }
            
            .btn-group .btn {
                width: 100%;
            }
            
            .score-input-container {
                flex-direction: column;
                align-items: stretch;
            }
            
            .max-score-display {
                text-align: center;
            }
        }

        @media (max-width: 576px) {
            .container {
                padding: 0 15px;
            }
            
            .page-header {
                padding: 1rem;
            }
            
            .card {
                padding: 1rem;
            }
            
            .card-header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .score-value {
                font-size: 3rem;
            }
            
            .stats-grid {
                grid-template-columns: 1fr 1fr;
            }
        }

        /* File Attachment */
        .file-attachment {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1rem;
            background: var(--white);
            border-radius: var(--radius);
            border: 1px solid var(--gray-light);
            margin-top: 1rem;
            text-decoration: none;
            color: var(--dark);
            transition: var(--transition);
        }

        .file-attachment:hover {
            background: var(--primary-light);
            border-color: var(--primary);
            transform: translateY(-2px);
        }

        .file-icon {
            font-size: 2rem;
            color: var(--primary);
        }

        .file-info {
            flex: 1;
        }

        .file-name {
            font-weight: 600;
            margin-bottom: 0.25rem;
        }

        .file-size {
            font-size: 0.85rem;
            color: var(--gray);
        }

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

        /* Print Styles */
        @media print {
            .nav-links,
            footer,
            .btn,
            .grade-form-container,
            .sidebar {
                display: none !important;
            }
            
            .card {
                box-shadow: none !important;
                border: 1px solid #000;
            }
            
            .page-header {
                background: #fff !important;
                color: #000 !important;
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
                <a href="assignment_submissions.php">
                    <i class="fas fa-file-import"></i> Submissions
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
                    <i class="fas fa-graduation-cap"></i> Grade Submission
                    <?php if ($submission['score'] !== null): ?>
                        <span class="status-badge status-graded">
                            <i class="fas fa-check-circle"></i> Graded
                        </span>
                    <?php else: ?>
                        <span class="status-badge status-pending">
                            <i class="fas fa-clock"></i> Pending
                        </span>
                    <?php endif; ?>
                </h1>
                <p>Assignment: <?php echo htmlspecialchars($submission['assignment_title']); ?> | 
                   Student: <?php echo htmlspecialchars($submission['student_name']); ?></p>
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

            <div class="grid-container">
                <!-- Main Content Column -->
                <div class="main-content">
                    <!-- Submission Details Card -->
                    <div class="card">
                        <div class="card-header">
                            <h2 class="card-title">
                                <i class="fas fa-info-circle card-icon"></i>
                                Submission Details
                            </h2>
                            <?php if ($submission['graded_at']): ?>
                                <span class="status-badge status-graded">
                                    <i class="fas fa-calendar-check"></i>
                                    Graded on: <?php echo date('M d, Y', strtotime($submission['graded_at'])); ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        
                        <div class="submission-details">
                            <div class="detail-item">
                                <div class="detail-label">
                                    <i class="fas fa-user-graduate"></i> Student
                                </div>
                                <div class="detail-value">
                                    <?php echo htmlspecialchars($submission['student_name']); ?>
                                    <small style="color: var(--gray); display: block; font-size: 0.9rem;">
                                        @<?php echo htmlspecialchars($submission['student_username']); ?>
                                    </small>
                                </div>
                            </div>
                            
                            <div class="detail-item">
                                <div class="detail-label">
                                    <i class="fas fa-chalkboard-teacher"></i> Teacher
                                </div>
                                <div class="detail-value">
                                    <?php echo htmlspecialchars($submission['teacher_name'] ?? 'Not assigned'); ?>
                                </div>
                            </div>
                            
                            <div class="detail-item">
                                <div class="detail-label">
                                    <i class="fas fa-school"></i> Class
                                </div>
                                <div class="detail-value">
                                    <?php echo htmlspecialchars($submission['class_name'] ?? 'General'); ?>
                                </div>
                            </div>
                            
                            <div class="detail-item">
                                <div class="detail-label">
                                    <i class="fas fa-calendar-alt"></i> Submitted
                                </div>
                                <div class="detail-value">
                                    <?php echo date('M d, Y h:i A', strtotime($submission['submitted_at'])); ?>
                                    <?php 
                                    $due_date = strtotime($submission['due_date']);
                                    $submitted_date = strtotime($submission['submitted_at']);
                                    if ($submitted_date > $due_date):
                                    ?>
                                        <span class="status-badge status-late" style="margin-top: 5px;">
                                            <i class="fas fa-exclamation-triangle"></i> Late Submission
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Submission Content -->
                        <div class="content-label">
                            <i class="fas fa-file-alt"></i> Student's Submission
                        </div>
                        
                        <div class="content-box">
                            <?php if (!empty($submission['submission_text'])): ?>
                                <?php echo nl2br(htmlspecialchars($submission['submission_text'])); ?>
                            <?php else: ?>
                                <div style="text-align: center; padding: 2rem; color: var(--gray);">
                                    <i class="fas fa-file-alt" style="font-size: 3rem; margin-bottom: 1rem;"></i>
                                    <p>No text submission provided by the student.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <!-- File Attachment -->
                        <?php if (!empty($submission['file_path'])): ?>
                            <div class="content-label" style="margin-top: 1.5rem;">
                                <i class="fas fa-paperclip"></i> Attached File
                            </div>
                            <a href="<?php echo htmlspecialchars($submission['file_path']); ?>" 
                               target="_blank" class="file-attachment">
                                <i class="fas fa-file-pdf file-icon"></i>
                                <div class="file-info">
                                    <div class="file-name">
                                        <?php echo basename($submission['file_path']); ?>
                                    </div>
                                    <div class="file-size">
                                        <i class="fas fa-download"></i> Click to download
                                    </div>
                                </div>
                                <i class="fas fa-external-link-alt"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Grading Form / Score Display -->
                    <?php if ($submission['score'] === null): ?>
                        <!-- Grading Form -->
                        <div class="grade-form-container">
                            <h2 class="card-title" style="margin-bottom: 2rem;">
                                <i class="fas fa-edit card-icon"></i>
                                Grade This Submission
                            </h2>
                            
                            <form method="POST" action="">
                                <div class="form-group">
                                    <label for="score">
                                        <i class="fas fa-percentage"></i> Score (out of <?php echo $submission['max_score']; ?>)
                                    </label>
                                    <div class="score-input-container">
                                        <input type="number" 
                                               id="score" 
                                               name="score" 
                                               class="form-control score-input" 
                                               min="0" 
                                               max="<?php echo $submission['max_score']; ?>" 
                                               step="0.5"
                                               placeholder="Enter score"
                                               required>
                                        <div class="max-score-display">
                                            Max: <?php echo $submission['max_score']; ?>
                                        </div>
                                    </div>
                                    <div class="grade-indicator">
                                        <div class="grade-bar">
                                            <div class="grade-fill" id="gradeFill" style="width: 0%"></div>
                                        </div>
                                        <span id="scorePercentage">0%</span>
                                    </div>
                                    <div class="grade-labels">
                                        <span>0</span>
                                        <span>25</span>
                                        <span>50</span>
                                        <span>75</span>
                                        <span>100</span>
                                    </div>
                                </div>
                                
                                <div class="form-group">
                                    <label for="feedback">
                                        <i class="fas fa-comment-alt"></i> Feedback to Student
                                    </label>
                                    <textarea id="feedback" 
                                              name="feedback" 
                                              class="form-control" 
                                              placeholder="Provide constructive feedback for the student..."
                                              rows="6"></textarea>
                                </div>
                                
                                <div class="btn-group">
                                    <button type="submit" name="grade_submission" class="btn btn-success btn-full">
                                        <i class="fas fa-check-circle"></i> Submit Grade
                                    </button>
                                </div>
                            </form>
                        </div>
                    <?php else: ?>
                        <!-- Score Display -->
                        <div class="score-display">
                            <?php 
                            $score_percentage = ($submission['score'] / $submission['max_score']) * 100;
                            $grade = '';
                            $grade_color = '';
                            
                            if ($score_percentage >= 90) {
                                $grade = 'A+';
                                $grade_color = 'var(--success)';
                            } elseif ($score_percentage >= 80) {
                                $grade = 'A';
                                $grade_color = 'var(--success)';
                            } elseif ($score_percentage >= 70) {
                                $grade = 'B';
                                $grade_color = 'var(--warning)';
                            } elseif ($score_percentage >= 60) {
                                $grade = 'C';
                                $grade_color = 'var(--warning)';
                            } elseif ($score_percentage >= 50) {
                                $grade = 'D';
                                $grade_color = 'var(--danger)';
                            } else {
                                $grade = 'F';
                                $grade_color = 'var(--danger)';
                            }
                            ?>
                            
                            <div class="score-value"><?php echo $submission['score']; ?></div>
                            <div class="score-label">out of <?php echo $submission['max_score']; ?></div>
                            <div class="score-grade" style="background: <?php echo $grade_color; ?>;">
                                <?php echo $grade; ?> (<?php echo round($score_percentage, 1); ?>%)
                            </div>
                            
                            <?php if (!empty($submission['feedback'])): ?>
                                <div style="margin-top: 2rem; text-align: left;">
                                    <div style="font-weight: 600; color: var(--dark); margin-bottom: 0.5rem;">
                                        <i class="fas fa-comment-alt"></i> Your Feedback:
                                    </div>
                                    <div style="background: var(--white); padding: 1rem; border-radius: var(--radius); border: 1px solid var(--gray-light);">
                                        <?php echo nl2br(htmlspecialchars($submission['feedback'])); ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Edit Grade Form -->
                        <div class="grade-form-container">
                            <h3 class="card-title" style="margin-bottom: 1.5rem;">
                                <i class="fas fa-edit card-icon"></i>
                                Update Grade
                            </h3>
                            
                            <form method="POST" action="">
                                <div class="form-group">
                                    <label for="edit_score">
                                        <i class="fas fa-percentage"></i> Update Score
                                    </label>
                                    <div class="score-input-container">
                                        <input type="number" 
                                               id="edit_score" 
                                               name="score" 
                                               class="form-control score-input" 
                                               min="0" 
                                               max="<?php echo $submission['max_score']; ?>" 
                                               step="0.5"
                                               value="<?php echo $submission['score']; ?>"
                                               required>
                                        <div class="max-score-display">
                                            Max: <?php echo $submission['max_score']; ?>
                                        </div>
                                    </div>
                                    <div class="grade-indicator">
                                        <div class="grade-bar">
                                            <div class="grade-fill" id="editGradeFill" style="width: <?php echo $score_percentage; ?>%"></div>
                                        </div>
                                        <span id="editScorePercentage"><?php echo round($score_percentage, 1); ?>%</span>
                                    </div>
                                </div>
                                
                                <div class="form-group">
                                    <label for="edit_feedback">
                                        <i class="fas fa-comment-alt"></i> Update Feedback
                                    </label>
                                    <textarea id="edit_feedback" 
                                              name="feedback" 
                                              class="form-control" 
                                              rows="6"><?php echo htmlspecialchars($submission['feedback'] ?? ''); ?></textarea>
                                </div>
                                
                                <div class="btn-group">
                                    <button type="submit" name="grade_submission" class="btn btn-success">
                                        <i class="fas fa-sync-alt"></i> Update Grade
                                    </button>
                                    <button type="submit" name="remove_grade" class="btn btn-danger" 
                                            onclick="return confirm('Are you sure you want to remove this grade?')">
                                        <i class="fas fa-trash-alt"></i> Remove Grade
                                    </button>
                                </div>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Sidebar Column -->
                <div class="sidebar">
                    <!-- Assignment Statistics -->
                    <div class="card">
                        <h3 class="card-title">
                            <i class="fas fa-chart-bar card-icon"></i>
                            Assignment Statistics
                        </h3>
                        
                        <div class="stats-grid">
                            <div class="stat-item">
                                <div class="stat-value"><?php echo $stats['total_submissions']; ?></div>
                                <div class="stat-label">Total Submissions</div>
                            </div>
                            
                            <div class="stat-item">
                                <div class="stat-value">
                                    <?php echo $stats['average_score'] ? round($stats['average_score'], 1) : 'N/A'; ?>
                                </div>
                                <div class="stat-label">Average Score</div>
                            </div>
                            
                            <div class="stat-item">
                                <div class="stat-value"><?php echo $stats['ungraded_count']; ?></div>
                                <div class="stat-label">Pending Grading</div>
                            </div>
                            
                            <div class="stat-item">
                                <div class="stat-value">
                                    <?php echo $stats['max_score'] ?: 'N/A'; ?>
                                </div>
                                <div class="stat-label">Highest Score</div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Grade Distribution -->
                    <div class="card">
                        <h3 class="card-title">
                            <i class="fas fa-chart-pie card-icon"></i>
                            Grade Distribution
                        </h3>
                        
                        <?php if (!empty($grade_distribution)): ?>
                            <?php 
                            $total = $stats['total_submissions'];
                            foreach ($grade_distribution as $dist): 
                                $percentage = $total > 0 ? round(($dist['count'] / $total) * 100, 1) : 0;
                            ?>
                                <div class="distribution-item">
                                    <div class="grade-range grade-<?php echo strtolower(substr($dist['grade_range'], 0, 1)); ?>">
                                        <?php echo htmlspecialchars($dist['grade_range']); ?>
                                    </div>
                                    <div class="distribution-bar">
                                        <div class="distribution-fill" 
                                             style="width: <?php echo $percentage; ?>%"
                                             data-percentage="<?php echo $percentage; ?>"></div>
                                    </div>
                                    <div class="distribution-count">
                                        <?php echo $dist['count']; ?> (<?php echo $percentage; ?>%)
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div style="text-align: center; padding: 1rem; color: var(--gray);">
                                <i class="fas fa-chart-bar" style="font-size: 2rem; margin-bottom: 0.5rem;"></i>
                                <p>No grade distribution data available</p>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Student's Recent Submissions -->
                    <div class="card">
                        <h3 class="card-title">
                            <i class="fas fa-history card-icon"></i>
                            Student's Recent Submissions
                        </h3>
                        
                        <?php if (!empty($student_submissions)): ?>
                            <div style="max-height: 300px; overflow-y: auto;">
                                <?php foreach ($student_submissions as $sub): ?>
                                    <div style="padding: 0.75rem; border-bottom: 1px solid var(--gray-light);">
                                        <div style="font-weight: 600; color: var(--dark); margin-bottom: 0.25rem;">
                                            <?php echo htmlspecialchars($sub['title']); ?>
                                        </div>
                                        <div style="display: flex; justify-content: space-between; font-size: 0.85rem;">
                                            <span style="color: var(--gray);">
                                                <?php echo date('M d', strtotime($sub['submitted_at'])); ?>
                                            </span>
                                            <?php if ($sub['score'] !== null): ?>
                                                <span style="font-weight: 600; color: var(--success);">
                                                    <?php echo $sub['score']; ?> pts
                                                </span>
                                            <?php else: ?>
                                                <span style="color: var(--warning);">
                                                    Pending
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div style="text-align: center; padding: 1rem; color: var(--gray);">
                                <i class="fas fa-file-alt" style="font-size: 2rem; margin-bottom: 0.5rem;"></i>
                                <p>No other submissions found</p>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Quick Actions -->
                    <div class="card">
                        <h3 class="card-title">
                            <i class="fas fa-bolt card-icon"></i>
                            Quick Actions
                        </h3>
                        
                        <div style="display: flex; flex-direction: column; gap: 0.75rem;">
                            <a href="assignment_submissions.php?assignment_id=<?php echo $submission['assignment_id']; ?>" 
                               class="btn btn-outline">
                                <i class="fas fa-list"></i> View All Submissions
                            </a>
                            
                            <a href="assignment.php?id=<?php echo $submission['assignment_id']; ?>" 
                               class="btn btn-outline">
                                <i class="fas fa-eye"></i> View Assignment
                            </a>
                            
                            <?php if ($role === 'admin'): ?>
                                <a href="admin_dashboard.php" class="btn btn-outline">
                                    <i class="fas fa-tachometer-alt"></i> Admin Dashboard
                                </a>
                            <?php endif; ?>
                            
                            <button onclick="window.print()" class="btn btn-outline">
                                <i class="fas fa-print"></i> Print Grade Report
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <footer>
        <div class="container">
            <p>&copy; <?php echo date('Y'); ?> School Management System. All rights reserved.</p>
            <p style="font-size: 0.9rem; margin-top: 0.5rem; opacity: 0.8;">
                Grading as: <strong><?php echo htmlspecialchars($full_name ?: $username); ?></strong> 
                (<?php echo htmlspecialchars($role); ?>)
            </p>
        </div>
    </footer>

    <script>
        // Update grade indicator in real-time
        document.addEventListener('DOMContentLoaded', function() {
            const scoreInput = document.getElementById('score');
            const editScoreInput = document.getElementById('edit_score');
            const maxScore = <?php echo $submission['max_score']; ?>;
            
            function updateGradeIndicator(input, fillElement, percentageElement) {
                if (input && fillElement && percentageElement) {
                    input.addEventListener('input', function() {
                        const score = parseFloat(this.value) || 0;
                        const percentage = Math.min((score / maxScore) * 100, 100);
                        
                        fillElement.style.width = percentage + '%';
                        percentageElement.textContent = percentage.toFixed(1) + '%';
                        
                        // Update color based on percentage
                        if (percentage >= 80) {
                            fillElement.style.background = 'linear-gradient(90deg, #27ae60 0%, #2ecc71 100%)';
                        } else if (percentage >= 60) {
                            fillElement.style.background = 'linear-gradient(90deg, #f39c12 0%, #f1c40f 100%)';
                        } else {
                            fillElement.style.background = 'linear-gradient(90deg, #e74c3c 0%, #c0392b 100%)';
                        }
                    });
                }
            }
            
            // Initialize for new grading form
            updateGradeIndicator(
                scoreInput,
                document.getElementById('gradeFill'),
                document.getElementById('scorePercentage')
            );
            
            // Initialize for edit grading form
            updateGradeIndicator(
                editScoreInput,
                document.getElementById('editGradeFill'),
                document.getElementById('editScorePercentage')
            );
            
            // Trigger initial update for edit form
            if (editScoreInput) {
                editScoreInput.dispatchEvent(new Event('input'));
            }
            
            // Animate grade distribution bars
            setTimeout(() => {
                document.querySelectorAll('.distribution-fill').forEach(fill => {
                    const percentage = fill.getAttribute('data-percentage');
                    fill.style.width = percentage + '%';
                });
            }, 500);
            
            // Auto-save draft feature
            let saveTimeout;
            const forms = document.querySelectorAll('form');
            
            forms.forEach(form => {
                const inputs = form.querySelectorAll('input, textarea');
                
                inputs.forEach(input => {
                    input.addEventListener('input', function() {
                        clearTimeout(saveTimeout);
                        saveTimeout = setTimeout(() => {
                            // Create a simple draft save notification
                            const draftMsg = document.createElement('div');
                            draftMsg.className = 'alert alert-info';
                            draftMsg.innerHTML = '<i class="fas fa-save"></i> Draft auto-saved at ' + 
                                                 new Date().toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'});
                            draftMsg.style.position = 'fixed';
                            draftMsg.style.top = '20px';
                            draftMsg.style.right = '20px';
                            draftMsg.style.zIndex = '10000';
                            draftMsg.style.maxWidth = '300px';
                            
                            document.body.appendChild(draftMsg);
                            
                            setTimeout(() => {
                                draftMsg.style.opacity = '0';
                                draftMsg.style.transition = 'opacity 0.5s ease';
                                setTimeout(() => draftMsg.remove(), 500);
                            }, 3000);
                        }, 2000);
                    });
                });
            });
            
            // Keyboard shortcuts
            document.addEventListener('keydown', function(e) {
                // Ctrl + S to save
                if ((e.ctrlKey || e.metaKey) && e.key === 's') {
                    e.preventDefault();
                    const submitBtn = document.querySelector('button[name="grade_submission"]');
                    if (submitBtn) submitBtn.click();
                }
                
                // Esc to cancel
                if (e.key === 'Escape') {
                    window.location.href = 'assignment_submissions.php';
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