<?php
// scores.php
require_once 'db.php';

// Check if user is logged in
if (!is_logged_in()) {
    header("Location: login.php");
    exit();
}

// Get student information
$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

// Initialize variables
$scores = [];
$subjects = [];
$term_stats = [];
$overall_average = 0;
$student_name = $_SESSION['full_name'];

// Check if viewing specific student (for teachers/admins)
$viewing_student_id = null;
if (($user_role === 'teacher' || $user_role === 'admin') && isset($_GET['student_id'])) {
    $viewing_student_id = (int)$_GET['student_id'];
    
    // Get student info
    $student_stmt = $conn->prepare("
        SELECT u.full_name, s.index_number, c.class_name
        FROM students s
        JOIN users u ON s.user_id = u.id
        LEFT JOIN classes c ON s.class_id = c.id
        WHERE s.id = ?
    ");
    $student_stmt->bind_param("i", $viewing_student_id);
    $student_stmt->execute();
    $student_result = $student_stmt->get_result();
    
    if ($student_result->num_rows > 0) {
        $student_info = $student_result->fetch_assoc();
        $student_name = $student_info['full_name'];
        $student_class = $student_info['class_name'] ?? 'Not assigned';
        $index_number = $student_info['index_number'] ?? 'N/A';
    }
    $student_stmt->close();
}

// Get scores based on user role
if ($user_role === 'student') {
    // Student viewing their own scores
    $student_info = get_student_info($user_id, $conn);
    $student_id = $student_info['id'] ?? 0;
    
    if ($student_id) {
        // Get all scores for this student
        $scores_query = "
            SELECT sc.*, su.subject_name, su.id as subject_id
            FROM scores sc
            JOIN subjects su ON sc.subject_id = su.id
            WHERE sc.student_id = ?
            ORDER BY sc.term, su.subject_name
        ";
        
        $stmt = $conn->prepare($scores_query);
        $stmt->bind_param("i", $student_id);
        $stmt->execute();
        $scores_result = $stmt->get_result();
        
        while ($row = $scores_result->fetch_assoc()) {
            $scores[] = $row;
        }
        $stmt->close();
        
        // Get unique subjects
        $subjects_query = "
            SELECT DISTINCT su.id, su.subject_name
            FROM scores sc
            JOIN subjects su ON sc.subject_id = su.id
            WHERE sc.student_id = ?
            ORDER BY su.subject_name
        ";
        
        $stmt = $conn->prepare($subjects_query);
        $stmt->bind_param("i", $student_id);
        $stmt->execute();
        $subjects_result = $stmt->get_result();
        
        while ($row = $subjects_result->fetch_assoc()) {
            $subjects[] = $row;
        }
        $stmt->close();
    }
    
} elseif ($user_role === 'teacher' || $user_role === 'admin') {
    // Teacher/Admin viewing student scores
    if ($viewing_student_id) {
        // Get scores for specific student
        $scores_query = "
            SELECT sc.*, su.subject_name, su.id as subject_id
            FROM scores sc
            JOIN subjects su ON sc.subject_id = su.id
            WHERE sc.student_id = ?
            ORDER BY sc.term, su.subject_name
        ";
        
        $stmt = $conn->prepare($scores_query);
        $stmt->bind_param("i", $viewing_student_id);
        $stmt->execute();
        $scores_result = $stmt->get_result();
        
        while ($row = $scores_result->fetch_assoc()) {
            $scores[] = $row;
        }
        $stmt->close();
        
        // Get unique subjects
        $subjects_query = "
            SELECT DISTINCT su.id, su.subject_name
            FROM scores sc
            JOIN subjects su ON sc.subject_id = su.id
            WHERE sc.student_id = ?
            ORDER BY su.subject_name
        ";
        
        $stmt = $conn->prepare($subjects_query);
        $stmt->bind_param("i", $viewing_student_id);
        $stmt->execute();
        $subjects_result = $stmt->get_result();
        
        while ($row = $subjects_result->fetch_assoc()) {
            $subjects[] = $row;
        }
        $stmt->close();
    }
}

// Calculate statistics
if (!empty($scores)) {
    // Group scores by term
    $term_scores = [];
    foreach ($scores as $score) {
        $term = $score['term'];
        if (!isset($term_scores[$term])) {
            $term_scores[$term] = [];
        }
        $term_scores[$term][] = $score['score'];
    }
    
    // Calculate averages per term
    foreach ($term_scores as $term => $scores_list) {
        $average = array_sum($scores_list) / count($scores_list);
        $term_stats[$term] = [
            'average' => round($average, 1),
            'count' => count($scores_list),
            'total' => array_sum($scores_list)
        ];
    }
    
    // Calculate overall average
    $all_scores = array_column($scores, 'score');
    $overall_average = count($all_scores) > 0 ? round(array_sum($all_scores) / count($all_scores), 1) : 0;
}

// Get grade based on score
function getGrade($score) {
    if ($score >= 80) return ['grade' => 'A', 'color' => '#28a745'];
    if ($score >= 70) return ['grade' => 'B', 'color' => '#20c997'];
    if ($score >= 60) return ['grade' => 'C', 'color' => '#17a2b8'];
    if ($score >= 50) return ['grade' => 'D', 'color' => '#ffc107'];
    return ['grade' => 'F', 'color' => '#dc3545'];
}

// Get performance feedback
function getPerformanceFeedback($score) {
    if ($score >= 80) return "Excellent work! Keep it up!";
    if ($score >= 70) return "Good performance. Room for improvement.";
    if ($score >= 60) return "Average performance. Try harder.";
    if ($score >= 50) return "Below average. Need to improve.";
    return "Poor performance. Seek help from teacher.";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $user_role === 'student' ? 'My Scores' : 'Student Scores'; ?> - School Management System</title>
    <!-- FontAwesome CDN -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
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

        /* Student Info Card */
        .student-info-card {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
            align-items: center;
        }

        .student-avatar {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, #3027b0ff 0%, #3c3ab7ff 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 2rem;
            margin: 0 auto;
        }

        .student-details h2 {
            color: #236cebff;
            margin-bottom: 0.5rem;
        }

        .student-details p {
            color: #6c757d;
            margin-bottom: 0.25rem;
        }

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 8px;
            text-align: center;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            border: 1px solid #e2e8f0;
            transition: transform 0.3s;
        }

        .stat-card:hover {
            transform: translateY(-5px);
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: bold;
            display: block;
            margin-bottom: 0.5rem;
        }

        .stat-label {
            font-size: 0.875rem;
            color: #6c757d;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        /* Scores Table */
        .scores-section {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
        }

        .scores-section h2 {
            color: #236cebff;
            margin-bottom: 1.5rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #0b2288ff;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .table-responsive {
            overflow-x: auto;
            margin-top: 1rem;
        }

        .scores-table {
            width: 100%;
            border-collapse: collapse;
        }

        .scores-table th {
            background: #f8f9fa;
            color: #3027b0ff;
            padding: 1rem;
            text-align: left;
            font-weight: 500;
            border-bottom: 2px solid #e2e8f0;
            position: sticky;
            top: 0;
        }

        .scores-table td {
            padding: 1rem;
            border-bottom: 1px solid #e2e8f0;
        }

        .scores-table tr:last-child td {
            border-bottom: none;
        }

        .scores-table tr:hover {
            background-color: #f8f9fa;
        }

        /* Grade Badge */
        .grade-badge {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-weight: bold;
            font-size: 0.875rem;
            color: white;
            text-align: center;
            min-width: 40px;
        }

        /* Progress Bar */
        .progress-container {
            width: 100%;
            background: #e9ecef;
            border-radius: 10px;
            overflow: hidden;
            height: 10px;
            margin-top: 0.5rem;
        }

        .progress-bar {
            height: 100%;
            border-radius: 10px;
            transition: width 0.3s ease;
        }

        /* Term Performance */
        .term-performance {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1rem;
            margin-top: 1rem;
        }

        .term-card {
            background: white;
            padding: 1rem;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            border-left: 4px solid #3027b0ff;
        }

        .term-card h4 {
            color: #3027b0ff;
            margin-bottom: 0.5rem;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: #6c757d;
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            color: #dee2e6;
        }

        .empty-state h3 {
            margin-bottom: 0.5rem;
            color: #495057;
        }

        .empty-state p {
            color: #6c757d;
            max-width: 400px;
            margin: 0 auto 1.5rem;
        }

        /* Print Button */
        .print-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            background: linear-gradient(135deg, #3027b0ff 0%, #3c3ab7ff 100%);
            color: white;
            border: none;
            border-radius: 6px;
            font-size: 1rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
        }

        .print-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(2, 18, 90, 0.4);
        }

        /* Button Styles */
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
            background: linear-gradient(135deg, #3027b0ff 0%, #3c3ab7ff 100%);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(2, 18, 90, 0.4);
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

            .scores-table {
                font-size: 0.875rem;
            }

            .scores-table th,
            .scores-table td {
                padding: 0.75rem 0.5rem;
            }

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .student-info-card {
                grid-template-columns: 1fr;
                text-align: center;
            }
        }

        @media (max-width: 480px) {
            .header h1 {
                font-size: 1.2rem;
            }

            .stats-grid {
                grid-template-columns: 1fr;
            }

            .term-performance {
                grid-template-columns: 1fr;
            }
        }

        /* Print Styles */
        @media print {
            .nav-links,
            .print-btn,
            .btn {
                display: none;
            }

            .scores-table {
                font-size: 12px;
            }

            .header {
                background: white !important;
                color: black !important;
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
            <h1><i class="fas fa-chart-line"></i> <?php echo $user_role === 'student' ? 'My Academic Scores' : 'Student Academic Scores'; ?></h1>
            <div class="subtitle">Academic Year 2023-2024</div>
            <div class="nav-links">
                <a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a>
                <?php if ($user_role === 'student'): ?>
                    <a href="assignments.php"><i class="fas fa-file-alt"></i> Assignments</a>
                    <a href="profile.php"><i class="fas fa-user"></i> Profile</a>
                <?php elseif ($user_role === 'teacher' || $user_role === 'admin'): ?>
                    <a href="classes.php"><i class="fas fa-chalkboard-teacher"></i> Classes</a>
                    <a href="students.php"><i class="fas fa-users"></i> Students</a>
                    <?php if ($viewing_student_id): ?>
                        <a href="add_score.php?student_id=<?php echo $viewing_student_id; ?>"><i class="fas fa-plus-circle"></i> Add Score</a>
                    <?php endif; ?>
                <?php endif; ?>
                <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </div>

        <!-- Student Information -->
        <div class="student-info-card">
            <div class="student-avatar">
                <?php echo strtoupper(substr($student_name, 0, 2)); ?>
            </div>
            <div class="student-details">
                <h2><?php echo htmlspecialchars($student_name); ?></h2>
                <?php if (isset($student_class)): ?>
                    <p><strong>Class:</strong> <?php echo htmlspecialchars($student_class); ?></p>
                <?php endif; ?>
                <?php if (isset($index_number)): ?>
                    <p><strong>Index Number:</strong> <?php echo htmlspecialchars($index_number); ?></p>
                <?php endif; ?>
                <p><strong>Role:</strong> <?php echo ucfirst($user_role); ?></p>
            </div>
            <div style="text-align: right;">
                <button onclick="window.print()" class="print-btn">
                    <i class="fas fa-print"></i> Print Scores
                </button>
            </div>
        </div>

        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card" style="border-top: 4px solid #3027b0ff;">
                <span class="stat-number" style="color: #3027b0ff;"><?php echo count($scores); ?></span>
                <span class="stat-label">Total Scores</span>
            </div>
            
            <div class="stat-card" style="border-top: 4px solid #28a745;">
                <span class="stat-number" style="color: #28a745;"><?php echo count(array_unique(array_column($scores, 'subject_id'))); ?></span>
                <span class="stat-label">Subjects</span>
            </div>
            
            <div class="stat-card" style="border-top: 4px solid #17a2b8;">
                <span class="stat-number" style="color: #17a2b8;"><?php echo count($term_stats); ?></span>
                <span class="stat-label">Terms</span>
            </div>
            
            <div class="stat-card" style="border-top: 4px solid #ffc107;">
                <span class="stat-number" style="color: #ffc107;"><?php echo $overall_average; ?>%</span>
                <span class="stat-label">Overall Average</span>
            </div>
        </div>

        <?php if (!empty($scores)): ?>
            <!-- All Scores Table -->
            <div class="scores-section">
                <h2><i class="fas fa-table"></i> All Scores</h2>
                <div class="table-responsive">
                    <table class="scores-table">
                        <thead>
                            <tr>
                                <th>Subject</th>
                                <th>Term</th>
                                <th>Score</th>
                                <th>Grade</th>
                                <th>Performance</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($scores as $score): 
                                $grade_info = getGrade($score['score']);
                                $feedback = getPerformanceFeedback($score['score']);
                            ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($score['subject_name']); ?></strong>
                                    </td>
                                    <td>
                                        <span class="badge badge-info">Term <?php echo htmlspecialchars($score['term']); ?></span>
                                    </td>
                                    <td>
                                        <strong><?php echo $score['score']; ?>%</strong>
                                        <div class="progress-container">
                                            <div class="progress-bar" 
                                                 style="width: <?php echo $score['score']; ?>%; background: <?php echo $grade_info['color']; ?>;">
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="grade-badge" style="background: <?php echo $grade_info['color']; ?>;">
                                            <?php echo $grade_info['grade']; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <small style="color: <?php echo $grade_info['color']; ?>;">
                                            <?php echo $feedback; ?>
                                        </small>
                                    </td>
                                    <td>
                                        <?php echo date('M d, Y', strtotime($score['created_at'])); ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Term Performance -->
            <?php if (!empty($term_stats)): ?>
                <div class="scores-section">
                    <h2><i class="fas fa-chart-bar"></i> Term Performance</h2>
                    <div class="term-performance">
                        <?php foreach ($term_stats as $term => $stats): 
                            $grade_info = getGrade($stats['average']);
                        ?>
                            <div class="term-card">
                                <h4>Term <?php echo htmlspecialchars($term); ?></h4>
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem;">
                                    <span style="font-size: 1.5rem; font-weight: bold; color: <?php echo $grade_info['color']; ?>;">
                                        <?php echo $stats['average']; ?>%
                                    </span>
                                    <span class="grade-badge" style="background: <?php echo $grade_info['color']; ?>;">
                                        <?php echo $grade_info['grade']; ?>
                                    </span>
                                </div>
                                <div class="progress-container">
                                    <div class="progress-bar" 
                                         style="width: <?php echo $stats['average']; ?>%; background: <?php echo $grade_info['color']; ?>;">
                                    </div>
                                </div>
                                <small style="color: #6c757d; display: block; margin-top: 0.5rem;">
                                    <?php echo $stats['count']; ?> scores • Total: <?php echo $stats['total']; ?>
                                </small>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Subject Performance -->
            <?php if (!empty($subjects)): ?>
                <div class="scores-section">
                    <h2><i class="fas fa-book"></i> Subject Performance</h2>
                    <div class="term-performance">
                        <?php foreach ($subjects as $subject): 
                            // Get average for this subject
                            $subject_scores = array_filter($scores, function($s) use ($subject) {
                                return $s['subject_id'] == $subject['id'];
                            });
                            
                            if (empty($subject_scores)) continue;
                            
                            $subject_average = round(array_sum(array_column($subject_scores, 'score')) / count($subject_scores), 1);
                            $grade_info = getGrade($subject_average);
                        ?>
                            <div class="term-card">
                                <h4><?php echo htmlspecialchars($subject['subject_name']); ?></h4>
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem;">
                                    <span style="font-size: 1.5rem; font-weight: bold; color: <?php echo $grade_info['color']; ?>;">
                                        <?php echo $subject_average; ?>%
                                    </span>
                                    <span class="grade-badge" style="background: <?php echo $grade_info['color']; ?>;">
                                        <?php echo $grade_info['grade']; ?>
                                    </span>
                                </div>
                                <div class="progress-container">
                                    <div class="progress-bar" 
                                         style="width: <?php echo $subject_average; ?>%; background: <?php echo $grade_info['color']; ?>;">
                                    </div>
                                </div>
                                <small style="color: #6c757d; display: block; margin-top: 0.5rem;">
                                    <?php echo count($subject_scores); ?> scores
                                </small>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Performance Summary -->
            <div class="scores-section">
                <h2><i class="fas fa-chart-pie"></i> Performance Summary</h2>
                <div style="background: #f8f9fa; padding: 1.5rem; border-radius: 8px; margin-top: 1rem;">
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 1rem;">
                        <div>
                            <h4 style="color: #3027b0ff; margin-bottom: 1rem;">Grade Distribution</h4>
                            <?php
                            $grade_counts = ['A' => 0, 'B' => 0, 'C' => 0, 'D' => 0, 'F' => 0];
                            foreach ($scores as $score) {
                                $grade = getGrade($score['score'])['grade'];
                                $grade_counts[$grade]++;
                            }
                            ?>
                            <?php foreach ($grade_counts as $grade => $count): 
                                $percentage = count($scores) > 0 ? round(($count / count($scores)) * 100, 1) : 0;
                                $color = getGrade($grade === 'A' ? 80 : ($grade === 'B' ? 70 : ($grade === 'C' ? 60 : ($grade === 'D' ? 50 : 0))))['color'];
                            ?>
                                <div style="margin-bottom: 0.75rem;">
                                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.25rem;">
                                        <span style="font-weight: 500;">Grade <?php echo $grade; ?></span>
                                        <span><?php echo $count; ?> (<?php echo $percentage; ?>%)</span>
                                    </div>
                                    <div class="progress-container">
                                        <div class="progress-bar" style="width: <?php echo $percentage; ?>%; background: <?php echo $color; ?>;"></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <div>
                            <h4 style="color: #3027b0ff; margin-bottom: 1rem;">Overall Performance</h4>
                            <?php
                            $performance_feedback = getPerformanceFeedback($overall_average);
                            $overall_grade = getGrade($overall_average);
                            ?>
                            <div style="text-align: center; padding: 1rem;">
                                <div style="font-size: 3rem; color: <?php echo $overall_grade['color']; ?>; margin-bottom: 1rem;">
                                    <?php echo $overall_average; ?>%
                                </div>
                                <div class="grade-badge" style="background: <?php echo $overall_grade['color']; ?>; font-size: 1.2rem; padding: 0.5rem 1rem; margin-bottom: 1rem;">
                                    Grade: <?php echo $overall_grade['grade']; ?>
                                </div>
                                <p style="color: #6c757d; font-style: italic;">
                                    <?php echo $performance_feedback; ?>
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        <?php else: ?>
            <!-- Empty State -->
            <div class="scores-section">
                <h2><i class="fas fa-chart-line"></i> Academic Scores</h2>
                <div class="empty-state">
                    <i class="fas fa-chart-line"></i>
                    <h3>No Scores Available</h3>
                    <p>
                        <?php if ($user_role === 'student'): ?>
                            Your scores will appear here once they are entered by your teachers.
                        <?php else: ?>
                            This student doesn't have any scores yet.
                        <?php endif; ?>
                    </p>
                    <?php if ($user_role === 'teacher' || $user_role === 'admin'): ?>
                        <a href="add_score.php?student_id=<?php echo $viewing_student_id; ?>" class="btn btn-primary">
                            <i class="fas fa-plus-circle"></i> Add First Score
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script>
        // Print functionality
        function printScores() {
            window.print();
        }

        // Auto-hide messages (if any)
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

        // Add hover effects to table rows
        document.addEventListener('DOMContentLoaded', function() {
            var rows = document.querySelectorAll('.scores-table tbody tr');
            rows.forEach(function(row) {
                row.addEventListener('mouseenter', function() {
                    this.style.backgroundColor = '#f0f7ff';
                });
                row.addEventListener('mouseleave', function() {
                    this.style.backgroundColor = '';
                });
            });
        });

        // Sort table functionality (optional enhancement)
        function sortTable(columnIndex) {
            var table = document.querySelector('.scores-table');
            var tbody = table.querySelector('tbody');
            var rows = Array.from(tbody.querySelectorAll('tr'));
            
            rows.sort(function(a, b) {
                var aValue = a.children[columnIndex].textContent;
                var bValue = b.children[columnIndex].textContent;
                
                if (columnIndex === 2 || columnIndex === 3) {
                    // Sort by numeric value for score column
                    aValue = parseInt(aValue);
                    bValue = parseInt(bValue);
                    return bValue - aValue; // Descending order
                }
                
                return aValue.localeCompare(bValue);
            });
            
            // Remove existing rows
            while (tbody.firstChild) {
                tbody.removeChild(tbody.firstChild);
            }
            
            // Append sorted rows
            rows.forEach(function(row) {
                tbody.appendChild(row);
            });
        }
    </script>
</body>
</html>
<?php $conn->close(); ?>