<?php
// setup_assignments.php
require_once 'db.php';

// Check if user is logged in and is admin
if (!is_logged_in()) {
    header("Location: login.php");
    exit();
}

if ($_SESSION['role'] !== 'admin') {
    header("Location: dashboard.php");
    exit();
}

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['setup_assignments'])) {
    // Create assignments table
    $sql1 = "CREATE TABLE IF NOT EXISTS assignments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        teacher_id INT NOT NULL,
        title VARCHAR(200) NOT NULL,
        description TEXT,
        subject VARCHAR(100) NOT NULL,
        due_date DATE NOT NULL,
        max_score INT DEFAULT 100,
        class_id INT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE SET NULL
    )";
    
    // Create assignment submissions table
    $sql2 = "CREATE TABLE IF NOT EXISTS assignment_submissions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        assignment_id INT NOT NULL,
        student_id INT NOT NULL,
        submission_text TEXT,
        file_path VARCHAR(500),
        score INT NULL,
        feedback TEXT,
        submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        graded_at TIMESTAMP NULL,
        FOREIGN KEY (assignment_id) REFERENCES assignments(id) ON DELETE CASCADE,
        FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
        UNIQUE KEY unique_submission (assignment_id, student_id)
    )";
    
    // Add class_id to students table if not exists
    $sql3 = "ALTER TABLE students ADD COLUMN IF NOT EXISTS class_id INT NULL AFTER user_id";
    $sql4 = "ALTER TABLE students ADD FOREIGN KEY IF NOT EXISTS (class_id) REFERENCES classes(id) ON DELETE SET NULL";
    
    try {
        // Execute SQL queries
        if ($conn->query($sql1) === TRUE) {
            $success .= "✓ Assignments table created successfully<br>";
        } else {
            $error .= "✗ Error creating assignments table: " . $conn->error . "<br>";
        }
        
        if ($conn->query($sql2) === TRUE) {
            $success .= "✓ Assignment submissions table created successfully<br>";
        } else {
            $error .= "✗ Error creating submissions table: " . $conn->error . "<br>";
        }
        
        if ($conn->query($sql3) === TRUE) {
            $success .= "✓ Added class_id column to students table<br>";
        } else {
            $error .= "✗ Error adding class_id column: " . $conn->error . "<br>";
        }
        
        if ($conn->query($sql4) === TRUE) {
            $success .= "✓ Added foreign key constraint for class_id<br>";
        } else {
            $error .= "✗ Error adding foreign key: " . $conn->error . "<br>";
        }
        
        // Add sample data
        if (empty($error)) {
            // Get some sample data
            $teachers = $conn->query("SELECT id FROM users WHERE role = 'teacher' LIMIT 2")->fetch_all(MYSQLI_ASSOC);
            $classes = $conn->query("SELECT id FROM classes LIMIT 2")->fetch_all(MYSQLI_ASSOC);
            $students = $conn->query("SELECT s.user_id FROM students s LIMIT 5")->fetch_all(MYSQLI_ASSOC);
            
            if (!empty($teachers) && !empty($classes) && !empty($students)) {
                // Insert sample assignments
                $sample_assignments = [
                    [
                        'teacher_id' => $teachers[0]['id'],
                        'title' => 'Mathematics Homework',
                        'description' => 'Complete exercises 1-10 from Chapter 5',
                        'subject' => 'Mathematics',
                        'due_date' => date('Y-m-d', strtotime('+7 days')),
                        'max_score' => 100,
                        'class_id' => $classes[0]['id']
                    ],
                    [
                        'teacher_id' => $teachers[1]['id'] ?? $teachers[0]['id'],
                        'title' => 'Science Project',
                        'description' => 'Research paper on renewable energy sources',
                        'subject' => 'Science',
                        'due_date' => date('Y-m-d', strtotime('+14 days')),
                        'max_score' => 100,
                        'class_id' => $classes[1]['id'] ?? $classes[0]['id']
                    ]
                ];
                
                foreach ($sample_assignments as $assignment) {
                    $stmt = $conn->prepare("INSERT IGNORE INTO assignments (teacher_id, title, description, subject, due_date, max_score, class_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("issssii", 
                        $assignment['teacher_id'],
                        $assignment['title'],
                        $assignment['description'],
                        $assignment['subject'],
                        $assignment['due_date'],
                        $assignment['max_score'],
                        $assignment['class_id']
                    );
                    if ($stmt->execute()) {
                        $success .= "✓ Added sample assignment: {$assignment['title']}<br>";
                    }
                    $stmt->close();
                }
            }
        }
        
    } catch (Exception $e) {
        $error = "Setup error: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setup Assignments - School Management System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="style.css">
    <style>
        .setup-container {
            max-width: 800px;
            margin: 0 auto;
        }
        
        .setup-header {
            background: linear-gradient(135deg, #9b59b6 0%, #8e44ad 100%);
            color: white;
            padding: 2rem;
            border-radius: 10px;
            margin-bottom: 2rem;
            text-align: center;
        }
        
        .setup-header h1 {
            color: white;
            margin: 0 0 10px 0;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 15px;
        }
        
        .setup-card {
            background: white;
            border-radius: 10px;
            padding: 2rem;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            margin-bottom: 2rem;
        }
        
        .sql-preview {
            background: #2c3e50;
            color: #ecf0f1;
            padding: 1rem;
            border-radius: 5px;
            font-family: monospace;
            margin: 1rem 0;
            overflow-x: auto;
        }
        
        .setup-steps {
            margin: 2rem 0;
        }
        
        .step {
            display: flex;
            align-items: flex-start;
            gap: 15px;
            margin-bottom: 1.5rem;
            padding-bottom: 1.5rem;
            border-bottom: 1px solid #eee;
        }
        
        .step:last-child {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }
        
        .step-number {
            background: #3498db;
            color: white;
            width: 30px;
            height: 30px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            flex-shrink: 0;
        }
        
        .step-content h4 {
            margin: 0 0 5px 0;
            color: #2c3e50;
        }
        
        .step-content p {
            margin: 0;
            color: #666;
        }
        
        .btn-setup {
            background: linear-gradient(135deg, #2ecc71 0%, #27ae60 100%);
            color: white;
            border: none;
            padding: 15px 30px;
            border-radius: 8px;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            width: 100%;
            margin-top: 1rem;
        }
        
        .btn-setup:hover {
            background: linear-gradient(135deg, #27ae60 0%, #219653 100%);
        }
        
        .setup-result {
            margin-top: 2rem;
            padding: 1.5rem;
            border-radius: 8px;
            background: #f8f9fa;
        }
        
        .result-success {
            color: #27ae60;
            border-left: 4px solid #27ae60;
        }
        
        .result-error {
            color: #e74c3c;
            border-left: 4px solid #e74c3c;
        }
        
        .back-link {
            text-align: center;
            margin-top: 2rem;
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
                    <span><?php echo htmlspecialchars($_SESSION['full_name'] ?? 'Admin'); ?> 
                    <span class="role-badge role-admin">
                        <i class="fas fa-user-tag"></i> Admin
                    </span></span>
                </div>
                <a href="dashboard.php">
                    <i class="fas fa-home"></i> Dashboard
                </a>
                <a href="assignment.php">
                    <i class="fas fa-tasks"></i> Assignments
                </a>
                <a href="logout.php">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </nav>
        </div>
    </header>

    <main>
        <div class="container setup-container">
            <div class="setup-header">
                <h1>
                    <i class="fas fa-cogs"></i> Setup Assignments System
                </h1>
                <p>Create the necessary database tables for assignments management</p>
            </div>
            
            <div class="setup-card">
                <h3><i class="fas fa-database"></i> Database Setup</h3>
                <p>This will create the following tables in your database:</p>
                
                <div class="sql-preview">
CREATE TABLE assignments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    teacher_id INT NOT NULL,
    title VARCHAR(200) NOT NULL,
    description TEXT,
    subject VARCHAR(100) NOT NULL,
    due_date DATE NOT NULL,
    max_score INT DEFAULT 100,
    class_id INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE SET NULL
);

CREATE TABLE assignment_submissions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    assignment_id INT NOT NULL,
    student_id INT NOT NULL,
    submission_text TEXT,
    file_path VARCHAR(500),
    score INT NULL,
    feedback TEXT,
    submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    graded_at TIMESTAMP NULL,
    FOREIGN KEY (assignment_id) REFERENCES assignments(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_submission (assignment_id, student_id)
);
                </div>
                
                <div class="setup-steps">
                    <div class="step">
                        <div class="step-number">1</div>
                        <div class="step-content">
                            <h4>Create Assignments Table</h4>
                            <p>Stores information about assignments created by teachers</p>
                        </div>
                    </div>
                    
                    <div class="step">
                        <div class="step-number">2</div>
                        <div class="step-content">
                            <h4>Create Submissions Table</h4>
                            <p>Stores student submissions, grades, and feedback</p>
                        </div>
                    </div>
                    
                    <div class="step">
                        <div class="step-number">3</div>
                        <div class="step-content">
                            <h4>Update Students Table</h4>
                            <p>Add class_id column to link students with their classes</p>
                        </div>
                    </div>
                    
                    <div class="step">
                        <div class="step-number">4</div>
                        <div class="step-content">
                            <h4>Add Sample Data</h4>
                            <p>Insert sample assignments and submissions for testing</p>
                        </div>
                    </div>
                </div>
                
                <form method="POST" action="">
                    <button type="submit" name="setup_assignments" class="btn-setup">
                        <i class="fas fa-play"></i> Run Setup
                    </button>
                </form>
                
                <?php if ($success || $error): ?>
                    <div class="setup-result <?php echo $error ? 'result-error' : 'result-success'; ?>">
                        <h4><i class="fas fa-<?php echo $error ? 'times-circle' : 'check-circle'; ?>"></i> 
                            Setup <?php echo $error ? 'Failed' : 'Completed'; ?>
                        </h4>
                        <div style="margin-top: 10px;">
                            <?php echo $error ? $error : $success; ?>
                        </div>
                        
                        <?php if ($success && !$error): ?>
                            <div style="margin-top: 20px; padding-top: 20px; border-top: 1px solid #ddd;">
                                <a href="assignment.php" class="btn btn-primary">
                                    <i class="fas fa-arrow-right"></i> Go to Assignments
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
            
            <div class="back-link">
                <a href="assignment.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Back to Assignments
                </a>
            </div>
        </div>
    </main>

    <footer>
        <div class="container">
            <p>&copy; <?php echo date('Y'); ?> School Management System. All rights reserved.</p>
        </div>
    </footer>
</body>
</html>