<?php
// class_details.php
require_once 'db.php';

// Check if user is logged in
if (!is_logged_in()) {
    header("Location: login.php");
    exit();
}

// Check if class_id is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: classes.php");
    exit();
}

$class_id = (int)$_GET['id'];

// Get class details
$class_query = "
    SELECT c.*, 
           u.full_name as teacher_name,
           t.id as teacher_db_id,
           (SELECT COUNT(*) FROM students WHERE class_id = c.id) as student_count,
           (SELECT COUNT(*) FROM subjects WHERE class_id = c.id) as subject_count,
           (SELECT COUNT(*) FROM assignments WHERE class_id = c.id) as assignment_count
    FROM classes c
    LEFT JOIN teachers t ON c.teacher_id = t.id
    LEFT JOIN users u ON t.user_id = u.id
    WHERE c.id = ?
";
$stmt = $conn->prepare($class_query);
$stmt->bind_param("i", $class_id);
$stmt->execute();
$class_result = $stmt->get_result();

if ($class_result->num_rows === 0) {
    header("Location: classes.php?error=Class not found");
    exit();
}

$class = $class_result->fetch_assoc();
$stmt->close();

// Get students in this class
$students_query = "
    SELECT s.*, u.full_name, u.email, u.username 
    FROM students s
    JOIN users u ON s.user_id = u.id
    WHERE s.class_id = ?
    ORDER BY u.full_name
";
$stmt = $conn->prepare($students_query);
$stmt->bind_param("i", $class_id);
$stmt->execute();
$students_result = $stmt->get_result();
$students = [];
while ($row = $students_result->fetch_assoc()) {
    $students[] = $row;
}
$stmt->close();

// Get subjects for this class
$subjects_query = "
    SELECT * FROM subjects 
    WHERE class_id = ?
    ORDER BY subject_name
";
$stmt = $conn->prepare($subjects_query);
$stmt->bind_param("i", $class_id);
$stmt->execute();
$subjects_result = $stmt->get_result();
$subjects = [];
while ($row = $subjects_result->fetch_assoc()) {
    $subjects[] = $row;
}
$stmt->close();

// Get recent assignments for this class
$assignments_query = "
    SELECT a.*, u.full_name as teacher_name
    FROM assignments a
    JOIN users u ON a.teacher_id = u.id
    WHERE a.class_id = ?
    ORDER BY a.due_date DESC
    LIMIT 5
";
$stmt = $conn->prepare($assignments_query);
$stmt->bind_param("i", $class_id);
$stmt->execute();
$assignments_result = $stmt->get_result();
$assignments = [];
while ($row = $assignments_result->fetch_assoc()) {
    $assignments[] = $row;
}
$stmt->close();

// Get average scores for this class
$scores_query = "
    SELECT s.subject_name, 
           AVG(sc.score) as avg_score,
           COUNT(sc.id) as total_scores
    FROM subjects s
    LEFT JOIN scores sc ON s.id = sc.subject_id
    WHERE s.class_id = ?
    GROUP BY s.id
    ORDER BY s.subject_name
";
$stmt = $conn->prepare($scores_query);
$stmt->bind_param("i", $class_id);
$stmt->execute();
$scores_result = $stmt->get_result();
$scores = [];
while ($row = $scores_result->fetch_assoc()) {
    $scores[] = $row;
}
$stmt->close();

// Message handling
$message = '';
$error = '';
if (isset($_GET['message'])) {
    $message = $_GET['message'];
}
if (isset($_GET['error'])) {
    $error = $_GET['error'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($class['class_name']); ?> - Class Details</title>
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
            color: #333;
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

        .header .subtitle {
            opacity: 0.9;
            font-size: 1rem;
        }

        .nav-links {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            margin-top: 1rem;
        }

        .nav-links a {
            color: white;
            text-decoration: none;
            padding: 0.5rem 1rem;
            border-radius: 5px;
            background: rgba(255, 255, 255, 0.2);
            transition: background 0.3s;
        }

        .nav-links a:hover {
            background: rgba(255, 255, 255, 0.3);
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

        /* Content Grid */
        .content-grid {
            display: grid;
            grid-template-columns: 1fr 2fr;
            gap: 2rem;
            margin-bottom: 2rem;
        }

        @media (max-width: 1024px) {
            .content-grid {
                grid-template-columns: 1fr;
            }
        }

        /* Card Styles */
        .card {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
        }

        .card h2 {
            color: #236cebff;
            margin-bottom: 1.5rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #0b2288ff;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .card h2 i {
            font-size: 1.2em;
        }

        /* Class Info */
        .class-info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .info-item {
            background: #f8f9fa;
            padding: 1rem;
            border-radius: 8px;
            border-left: 4px solid #3027b0ff;
        }

        .info-label {
            font-size: 0.875rem;
            color: #6c757d;
            margin-bottom: 0.25rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .info-value {
            font-size: 1.1rem;
            font-weight: 500;
            color: #333;
        }

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 1rem;
            margin-top: 1.5rem;
        }

        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 8px;
            text-align: center;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            border: 1px solid #e2e8f0;
            transition: transform 0.3s, box-shadow 0.3s;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.1);
        }

        .stat-number {
            font-size: 2rem;
            font-weight: bold;
            color: #3027b0ff;
            display: block;
            margin-bottom: 0.5rem;
        }

        .stat-label {
            font-size: 0.875rem;
            color: #6c757d;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        /* Student List */
        .student-list {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 1rem;
            margin-top: 1rem;
        }

        .student-card {
            background: white;
            padding: 1rem;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            border: 1px solid #e2e8f0;
            transition: transform 0.3s;
        }

        .student-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.15);
        }

        .student-avatar {
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, #3027b0ff 0%, #3c3ab7ff 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 1.2rem;
            margin-bottom: 0.75rem;
        }

        .student-name {
            font-weight: 600;
            color: #333;
            margin-bottom: 0.25rem;
        }

        .student-email {
            font-size: 0.875rem;
            color: #6c757d;
            margin-bottom: 0.5rem;
        }

        /* Table Styles */
        .table-responsive {
            overflow-x: auto;
            margin-bottom: 1rem;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1rem;
        }

        .data-table th {
            background: #f8f9fa;
            color: #3027b0ff;
            padding: 1rem;
            text-align: left;
            font-weight: 500;
            border-bottom: 2px solid #e2e8f0;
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

        .badge-primary {
            background-color: #e3f2fd;
            color: #1976d2;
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

        /* Button Styles */
        .btn {
            display: inline-block;
            padding: 0.5rem 1rem;
            border: none;
            border-radius: 6px;
            font-size: 0.875rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            text-align: center;
        }

        .btn-primary {
            background: linear-gradient(135deg, #3027b0ff 0%, #3c3ab7ff 100%);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(2, 18, 90, 0.4);
        }

        .btn-secondary {
            background: #184164ff;
            color: white;
        }

        .btn-secondary:hover {
            background: #0d74c2ff;
        }

        .btn-small {
            padding: 0.25rem 0.5rem;
            font-size: 0.75rem;
        }

        .btn-group {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
            margin-top: 0.5rem;
        }

        /* Progress Bar */
        .progress-bar {
            width: 100%;
            height: 8px;
            background: #e2e8f0;
            border-radius: 4px;
            overflow: hidden;
            margin-top: 0.5rem;
        }

        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #3027b0ff, #3c3ab7ff);
            border-radius: 4px;
            transition: width 0.3s ease;
        }

        /* Score Indicator */
        .score-indicator {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-top: 0.25rem;
        }

        .score-value {
            font-weight: 600;
            color: #3027b0ff;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 2rem;
            color: #6c757d;
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            color: #dee2e6;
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

            .card {
                padding: 1rem;
            }

            .class-info-grid {
                grid-template-columns: 1fr;
            }

            .student-list {
                grid-template-columns: 1fr;
            }

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .data-table {
                font-size: 0.875rem;
            }

            .data-table th,
            .data-table td {
                padding: 0.75rem 0.5rem;
            }
        }

        @media (max-width: 480px) {
            .header h1 {
                font-size: 1.2rem;
            }

            .stats-grid {
                grid-template-columns: 1fr;
            }

            .btn-group {
                flex-direction: column;
            }

            .student-avatar {
                width: 40px;
                height: 40px;
                font-size: 1rem;
            }
        }

        /* Loading State */
        .loading {
            text-align: center;
            padding: 2rem;
            color: #6c757d;
        }

        .spinner {
            border: 3px solid #f3f3f3;
            border-top: 3px solid #0e37f0ff;
            border-radius: 50%;
            width: 40px;
            height: 40px;
            animation: spin 1s linear infinite;
            margin: 0 auto 1rem;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Print Styles */
        @media print {
            .nav-links,
            .btn-group {
                display: none;
            }

            .card {
                box-shadow: none;
                border: 1px solid #ddd;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <h1>📚 <?php echo htmlspecialchars($class['class_name']); ?></h1>
            <div class="subtitle">Class ID: <?php echo $class['id']; ?> | Created: <?php echo date('M d, Y', strtotime($class['created_at'])); ?></div>
            <div class="nav-links">
                <a href="dashboard.php">Dashboard</a>
                <!-- <a href="classes.php">All Classes</a> -->
                <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'teacher'): ?>
                    <a href="classes.php?edit=<?php echo $class['id']; ?>">Edit Class</a>
                    <!-- <a href="students.php?class_id=<?php echo $class['id']; ?>">Add Student</a> -->
                    <!-- <a href="create_assignment.php?class_id=<?php echo $class['id']; ?>">Add Assignment</a> -->
                <?php endif; ?>
                <a href="logout.php">Logout</a>
            </div>
        </div>

        <!-- Messages -->
        <?php if ($message): ?>
            <div class="message success"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="message error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <!-- Main Content Grid -->
        <div class="content-grid">
            <!-- Left Column -->
            <div>
                <!-- Class Information -->
                <div class="card">
                    <h2>🏫 Class Information</h2>
                    <div class="class-info-grid">
                        <div class="info-item">
                            <div class="info-label">Class Name</div>
                            <div class="info-value"><?php echo htmlspecialchars($class['class_name']); ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label">Class Teacher</div>
                            <div class="info-value">
                                <?php if ($class['teacher_name']): ?>
                                    <?php echo htmlspecialchars($class['teacher_name']); ?>
                                <?php else: ?>
                                    <span class="badge badge-warning">Not Assigned</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="info-item">
                            <div class="info-label">Class ID</div>
                            <div class="info-value">#<?php echo $class['id']; ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label">Created Date</div>
                            <div class="info-value"><?php echo date('M d, Y', strtotime($class['created_at'])); ?></div>
                        </div>
                    </div>
                    
                    <div class="stats-grid">
                        <div class="stat-card">
                            <span class="stat-number"><?php echo $class['student_count']; ?></span>
                            <span class="stat-label">Students</span>
                        </div>
                        <div class="stat-card">
                            <span class="stat-number"><?php echo $class['subject_count']; ?></span>
                            <span class="stat-label">Subjects</span>
                        </div>
                        <div class="stat-card">
                            <span class="stat-number"><?php echo $class['assignment_count']; ?></span>
                            <span class="stat-label">Assignments</span>
                        </div>
                    </div>
                </div>

                <!-- Subjects -->
                <div class="card">
                    <h2>📖 Subjects</h2>
                    <?php if (!empty($subjects)): ?>
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Subject Name</th>
                                        <th>Average Score</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($subjects as $subject): 
                                        $subject_score = null;
                                        foreach ($scores as $score) {
                                            if ($score['subject_name'] === $subject['subject_name']) {
                                                $subject_score = $score;
                                                break;
                                            }
                                        }
                                    ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($subject['subject_name']); ?></td>
                                            <td>
                                                <?php if ($subject_score && $subject_score['avg_score'] !== null): ?>
                                                    <div class="score-indicator">
                                                        <span class="score-value"><?php echo number_format($subject_score['avg_score'], 1); ?>%</span>
                                                        <div class="progress-bar">
                                                            <div class="progress-fill" style="width: <?php echo min($subject_score['avg_score'], 100); ?>%"></div>
                                                        </div>
                                                    </div>
                                                    <small style="color: #6c757d;">Based on <?php echo $subject_score['total_scores']; ?> scores</small>
                                                <?php else: ?>
                                                    <span class="badge badge-warning">No scores yet</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <div>📚</div>
                            <p>No subjects assigned to this class</p>
                            <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'teacher'): ?>
                                <a href="subjects.php?class_id=<?php echo $class['id']; ?>" class="btn btn-primary">Add Subjects</a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Right Column -->
            <div>
                <!-- Students -->
                <div class="card">
                    <h2>👥 Students (<?php echo $class['student_count']; ?>)</h2>
                    <?php if (!empty($students)): ?>
                        <div class="student-list">
                            <?php foreach ($students as $student): 
                                $initials = get_initials($student['full_name']);
                            ?>
                                <div class="student-card">
                                    <div class="student-avatar"><?php echo $initials; ?></div>
                                    <div class="student-name"><?php echo htmlspecialchars($student['full_name']); ?></div>
                                    <div class="student-email"><?php echo htmlspecialchars($student['email']); ?></div>
                                    <div class="btn-group">
                                        <a href="edith.php?id=<?php echo $student['id']; ?>" class="btn btn-small btn-primary">Profile</a>
                                        <a href="scores.php?student_id=<?php echo $student['id']; ?>" class="btn btn-small btn-secondary">Scores</a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'teacher'): ?>
                            <div style="text-align: center; margin-top: 1rem;">
                                <a href="students.php?class_id=<?php echo $class['id']; ?>" class="btn btn-primary">Add More Students</a>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="empty-state">
                            <div>👤</div>
                            <p>No students enrolled in this class</p>
                            <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'teacher'): ?>
                                <a href="students.php?class_id=<?php echo $class['id']; ?>" class="btn btn-primary">Add Students</a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Recent Assignments -->
                <div class="card">
                    <h2>📝 Recent Assignments</h2>
                    <?php if (!empty($assignments)): ?>
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Title</th>
                                        <th>Subject</th>
                                        <th>Due Date</th>
                                        <th>Teacher</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($assignments as $assignment): 
                                        $due_date = new DateTime($assignment['due_date']);
                                        $today = new DateTime();
                                        $status = '';
                                        $badge_class = '';
                                        
                                        if ($due_date < $today) {
                                            $status = 'Overdue';
                                            $badge_class = 'badge-danger';
                                        } elseif ($due_date->diff($today)->days <= 3) {
                                            $status = 'Due Soon';
                                            $badge_class = 'badge-warning';
                                        } else {
                                            $status = 'Active';
                                            $badge_class = 'badge-success';
                                        }
                                    ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($assignment['title']); ?></td>
                                            <td><?php echo htmlspecialchars($assignment['subject']); ?></td>
                                            <td><?php echo date('M d, Y', strtotime($assignment['due_date'])); ?></td>
                                            <td><?php echo htmlspecialchars($assignment['teacher_name']); ?></td>
                                            <td><span class="badge <?php echo $badge_class; ?>"><?php echo $status; ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div style="text-align: center; margin-top: 1rem;">
                            <a href="all_assignment.php?class_id=<?php echo $class['id']; ?>" class="btn btn-secondary">View All Assignments</a>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <div>📝</div>
                            <p>No assignments for this class yet</p>
                            <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'teacher'): ?>
                                <a href="create_assignment.php?class_id=<?php echo $class['id']; ?>" class="btn btn-primary">Add Assignment</a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Quick Actions -->
                <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'teacher'): ?>
                    <div class="card">
                        <h2>⚡ Quick Actions</h2>
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
                            <a href="students.php?class_id=<?php echo $class['id']; ?>" class="btn btn-primary">➕ Add Student</a>
                            <!-- <a href="create_assignment.php?class_id=<?php echo $class['id']; ?>" class="btn btn-primary">📝 Add Assignment</a> -->
                            <a href="classes.php?edit=<?php echo $class['id']; ?>" class="btn btn-secondary">✏️ Edit Class</a>
                            <a href="export_class.php?id=<?php echo $class['id']; ?>" class="btn btn-secondary">📥 Export Data</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Class Performance -->
        <div class="card">
            <h2>📊 Class Performance</h2>
            <?php if (!empty($scores) && count(array_filter($scores, function($s) { return $s['avg_score'] !== null; })) > 0): ?>
                <div style="overflow-x: auto;">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Subject</th>
                                <th>Average Score</th>
                                <th>Total Scores</th>
                                <th>Performance</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($scores as $score): 
                                if ($score['avg_score'] === null) continue;
                                $performance = '';
                                $performance_class = '';
                                
                                if ($score['avg_score'] >= 80) {
                                    $performance = 'Excellent';
                                    $performance_class = 'badge-success';
                                } elseif ($score['avg_score'] >= 60) {
                                    $performance = 'Good';
                                    $performance_class = 'badge-primary';
                                } elseif ($score['avg_score'] >= 40) {
                                    $performance = 'Fair';
                                    $performance_class = 'badge-warning';
                                } else {
                                    $performance = 'Needs Improvement';
                                    $performance_class = 'badge-danger';
                                }
                            ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($score['subject_name']); ?></td>
                                    <td>
                                        <div class="score-indicator">
                                            <span class="score-value"><?php echo number_format($score['avg_score'], 1); ?>%</span>
                                            <div class="progress-bar">
                                                <div class="progress-fill" style="width: <?php echo min($score['avg_score'], 100); ?>%"></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td><?php echo $score['total_scores']; ?></td>
                                    <td><span class="badge <?php echo $performance_class; ?>"><?php echo $performance; ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <div>📈</div>
                    <p>No performance data available for this class</p>
                    <p>Add scores to see performance metrics</p>
                </div>
            <?php endif; ?>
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

        // Student card click handler
        document.addEventListener('DOMContentLoaded', function() {
            var studentCards = document.querySelectorAll('.student-card');
            studentCards.forEach(function(card) {
                card.addEventListener('click', function(e) {
                    // Don't trigger if clicking on a button
                    if (!e.target.closest('a')) {
                        var profileLink = this.querySelector('a[href*="student_profile"]');
                        if (profileLink) {
                            window.location.href = profileLink.href;
                        }
                    }
                });
            });
        });

        // Print class details
        function printClassDetails() {
            window.print();
        }

        // Export class data
        function exportClassData() {
            window.location.href = 'export_class.php?id=<?php echo $class['id']; ?>';
        }

        // Responsive table highlighting
        document.addEventListener('DOMContentLoaded', function() {
            var tables = document.querySelectorAll('.data-table');
            tables.forEach(function(table) {
                var rows = table.getElementsByTagName('tr');
                for (var i = 1; i < rows.length; i++) {
                    rows[i].addEventListener('mouseenter', function() {
                        this.style.backgroundColor = '#f0f7ff';
                    });
                    rows[i].addEventListener('mouseleave', function() {
                        this.style.backgroundColor = '';
                    });
                }
            });
        });
    </script>
</body>
</html>
<?php 
// Helper function to get initials
function get_initials($full_name) {
    $names = explode(' ', $full_name);
    $initials = '';
    foreach ($names as $name) {
        if (!empty($name)) {
            $initials .= strtoupper($name[0]);
        }
    }
    return substr($initials, 0, 2);
}

$conn->close();
?>