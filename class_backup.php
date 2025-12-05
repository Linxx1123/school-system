<?php
// classes.php
require_once 'db.php';

// Check if user is logged in
if (!is_logged_in()) {
    header("Location: login.php");
    exit();
}

// Only admin and teachers can access this page
$allowed_roles = ['admin', 'teacher'];
if (!in_array($_SESSION['role'], $allowed_roles)) {
    header("Location: dashboard.php");
    exit();
}

$message = '';
$error = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Handle Add/Edit Class
    if (isset($_POST['action'])) {
        $action = $_POST['action'];
        $class_name = trim($_POST['class_name'] ?? '');
        $teacher_id = !empty($_POST['teacher_id']) ? (int)$_POST['teacher_id'] : NULL;
        
        if ($action === 'add') {
            // Add new class
            if (empty($class_name)) {
                $error = "Class name is required!";
            } else {
                // Check if teacher exists (if teacher_id provided)
                if ($teacher_id) {
                    $check_stmt = $conn->prepare("SELECT id FROM teachers WHERE id = ?");
                    $check_stmt->bind_param("i", $teacher_id);
                    $check_stmt->execute();
                    $check_result = $check_stmt->get_result();
                    if ($check_result->num_rows === 0) {
                        $error = "Selected teacher does not exist!";
                        $check_stmt->close();
                    } else {
                        $check_stmt->close();
                    }
                }
                
                if (!$error) {
                    $stmt = $conn->prepare("INSERT INTO classes (class_name, teacher_id) VALUES (?, ?)");
                    $stmt->bind_param("si", $class_name, $teacher_id);
                    
                    if ($stmt->execute()) {
                        $message = "Class added successfully!";
                    } else {
                        $error = "Error adding class: " . $conn->error;
                    }
                    $stmt->close();
                }
            }
        } elseif ($action === 'edit' && isset($_POST['class_id'])) {
            // Edit existing class
            $class_id = (int)$_POST['class_id'];
            
            if (empty($class_name)) {
                $error = "Class name is required!";
            } else {
                // Check if teacher exists (if teacher_id provided)
                if ($teacher_id) {
                    $check_stmt = $conn->prepare("SELECT id FROM teachers WHERE id = ?");
                    $check_stmt->bind_param("i", $teacher_id);
                    $check_stmt->execute();
                    $check_result = $check_stmt->get_result();
                    if ($check_result->num_rows === 0) {
                        $error = "Selected teacher does not exist!";
                        $check_stmt->close();
                    } else {
                        $check_stmt->close();
                    }
                }
                
                if (!$error) {
                    $stmt = $conn->prepare("UPDATE classes SET class_name = ?, teacher_id = ? WHERE id = ?");
                    $stmt->bind_param("sii", $class_name, $teacher_id, $class_id);
                    
                    if ($stmt->execute()) {
                        $message = "Class updated successfully!";
                    } else {
                        $error = "Error updating class: " . $conn->error;
                    }
                    $stmt->close();
                }
            }
        } elseif ($action === 'delete' && isset($_POST['class_id'])) {
            // Delete class
            $class_id = (int)$_POST['class_id'];
            
            // First check if class has students or subjects
            $check_stmt = $conn->prepare("
                SELECT COUNT(*) as student_count FROM students WHERE class_id = ?
                UNION ALL
                SELECT COUNT(*) as subject_count FROM subjects WHERE class_id = ?
            ");
            $check_stmt->bind_param("ii", $class_id, $class_id);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            
            $student_count = 0;
            $subject_count = 0;
            if ($row = $check_result->fetch_assoc()) {
                $student_count = $row['student_count'];
            }
            if ($check_result->next_result()) {
                $check_result2 = $check_stmt->get_result();
                if ($row = $check_result2->fetch_assoc()) {
                    $subject_count = $row['subject_count'];
                }
            }
            $check_stmt->close();
            
            if ($student_count > 0) {
                $error = "Cannot delete class with assigned students!";
            } elseif ($subject_count > 0) {
                $error = "Cannot delete class with assigned subjects!";
            } else {
                $stmt = $conn->prepare("DELETE FROM classes WHERE id = ?");
                $stmt->bind_param("i", $class_id);
                
                if ($stmt->execute()) {
                    $message = "Class deleted successfully!";
                } else {
                    $error = "Error deleting class: " . $conn->error;
                }
                $stmt->close();
            }
        }
    }
}

// Get all classes with teacher information
$classes_query = "
    SELECT c.*, 
           u.full_name as teacher_name,
           (SELECT COUNT(*) FROM students WHERE class_id = c.id) as student_count,
           (SELECT COUNT(*) FROM subjects WHERE class_id = c.id) as subject_count
    FROM classes c
    LEFT JOIN teachers t ON c.teacher_id = t.id
    LEFT JOIN users u ON t.user_id = u.id
    ORDER BY c.class_name
";
$classes_result = $conn->query($classes_query);

// Get all teachers for dropdown
$teachers_query = "
    SELECT t.id, u.full_name 
    FROM teachers t
    JOIN users u ON t.user_id = u.id
    ORDER BY u.full_name
";
$teachers_result = $conn->query($teachers_query);

// Get edit class data if requested
$edit_class = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $edit_stmt = $conn->prepare("
        SELECT c.*, t.id as teacher_id
        FROM classes c
        LEFT JOIN teachers t ON c.teacher_id = t.id
        WHERE c.id = ?
    ");
    $edit_stmt->bind_param("i", $edit_id);
    $edit_stmt->execute();
    $edit_result = $edit_stmt->get_result();
    $edit_class = $edit_result->fetch_assoc();
    $edit_stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Classes - School Management System</title>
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
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }

        /* Header */
        .header {
            background: linear-gradient(135deg, #3027b0ff 0%, #3c3ab7ff 100%);
            color: white;
            padding: 1rem;
            border-radius: 10px;
            margin-bottom: 2rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        .header h1 {
            font-size: 1.8rem;
            margin-bottom: 0.5rem;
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

        /* Form Styles */
        .form-section {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
        }

        .form-section h2 {
            color: #236cebff;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #0b2288ff;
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
            border-color: #1c3cc7ff;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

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

        .btn-secondary {
            background: #184164ff;
            color: white;
        }

        .btn-secondary:hover {
            background: #0d74c2ff;
        }

        .btn-danger {
            background: #dc3545;
            color: white;
        }

        .btn-danger:hover {
            background: #c82333;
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

        /* Table Styles */
        .table-responsive {
            overflow-x: auto;
            margin-bottom: 2rem;
        }

        .data-table {
            width: 100%;
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            border-collapse: collapse;
        }

        .data-table th {
            background: linear-gradient(135deg, #3027b0ff 0%, #3c3ab7ff 100%);
            color: white;
            padding: 1rem;
            text-align: left;
            font-weight: 500;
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
                font-size: 0.875rem;
            }

            .data-table th,
            .data-table td {
                padding: 0.75rem 0.5rem;
            }

            .btn-group {
                flex-direction: column;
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

            .data-table {
                font-size: 0.75rem;
            }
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
            .form-section,
            .btn-group {
                display: none;
            }

            .data-table {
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
            <h1>📚 Manage Classes</h1>
            <div class="nav-links">
                <a href="dashboard.php">Dashboard</a>
                <?php if ($_SESSION['role'] === 'admin'): ?>
                    <a href="users.php">Users</a>
                    <a href="teachers.php">Teachers</a>
                <?php endif; ?>
                <a href="students.php">Students</a>
                <a href="subjects.php">Subjects</a>
                <a href="scores.php">Scores</a>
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

        <!-- Add/Edit Class Form -->
        <div class="form-section">
            <h2><?php echo $edit_class ? '✏️ Edit Class' : '➕ Add New Class'; ?></h2>
            <form method="POST" action="">
                <input type="hidden" name="action" value="<?php echo $edit_class ? 'edit' : 'add'; ?>">
                <?php if ($edit_class): ?>
                    <input type="hidden" name="class_id" value="<?php echo $edit_class['id']; ?>">
                <?php endif; ?>
                
                <div class="form-group">
                    <label for="class_name">Class Name *</label>
                    <input type="text" 
                           id="class_name" 
                           name="class_name" 
                           class="form-control" 
                           value="<?php echo $edit_class ? htmlspecialchars($edit_class['class_name']) : ''; ?>" 
                           required 
                           placeholder="Enter class name (e.g., Grade 10A)">
                </div>
                
                <div class="form-group">
                    <label for="teacher_id">Assigned Teacher (Optional)</label>
                    <select id="teacher_id" name="teacher_id" class="form-control">
                        <option value="">-- Select Teacher --</option>
                        <?php while ($teacher = $teachers_result->fetch_assoc()): ?>
                            <option value="<?php echo $teacher['id']; ?>"
                                <?php if ($edit_class && $edit_class['teacher_id'] == $teacher['id']) echo 'selected'; ?>>
                                <?php echo htmlspecialchars($teacher['full_name']); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                    <?php $teachers_result->data_seek(0); // Reset pointer for future use ?>
                </div>
                
                <div class="btn-group">
                    <button type="submit" class="btn btn-primary">
                        <?php echo $edit_class ? 'Update Class' : 'Add Class'; ?>
                    </button>
                    <?php if ($edit_class): ?>
                        <a href="classes.php" class="btn btn-secondary">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Classes List -->
        <div class="form-section">
            <h2>📋 All Classes</h2>
            <div class="table-responsive">
                <?php if ($classes_result->num_rows > 0): ?>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Class Name</th>
                                <th>Assigned Teacher</th>
                                <th>Students</th>
                                <th>Subjects</th>
                                <th>Created Date</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($class = $classes_result->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo $class['id']; ?></td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($class['class_name']); ?></strong>
                                    </td>
                                    <td>
                                        <?php if ($class['teacher_name']): ?>
                                            <?php echo htmlspecialchars($class['teacher_name']); ?>
                                        <?php else: ?>
                                            <span class="badge badge-warning">Not Assigned</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge badge-info"><?php echo $class['student_count']; ?> students</span>
                                    </td>
                                    <td>
                                        <span class="badge badge-info"><?php echo $class['subject_count']; ?> subjects</span>
                                    </td>
                                    <td><?php echo date('M d, Y', strtotime($class['created_at'])); ?></td>
                                    <td>
                                        <div class="btn-group">
                                            <a href="classes.php?edit=<?php echo $class['id']; ?>" 
                                               class="btn btn-small btn-primary">Edit</a>
                                            <form method="POST" action="" style="display: inline;">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="class_id" value="<?php echo $class['id']; ?>">
                                                <button type="submit" 
                                                        class="btn btn-small btn-danger"
                                                        onclick="return confirm('Are you sure you want to delete this class?');">
                                                    Delete
                                                </button>
                                            </form>
                                            <a href="class_details.php?id=<?php echo $class['id']; ?>" 
                                               class="btn btn-small btn-secondary">View</a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <div class="empty-state">
                        <div>📭</div>
                        <h3>No Classes Found</h3>
                        <p>Add your first class using the form above.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Stats Summary -->
        <div class="form-section">
            <h2>📊 Statistics</h2>
            <?php
            // Get statistics
            $stats_query = "
                SELECT 
                    COUNT(*) as total_classes,
                    SUM((SELECT COUNT(*) FROM students WHERE class_id = classes.id)) as total_students,
                    SUM((SELECT COUNT(*) FROM subjects WHERE class_id = classes.id)) as total_subjects,
                    COUNT(DISTINCT teacher_id) as assigned_teachers
                FROM classes
            ";
            $stats_result = $conn->query($stats_query);
            $stats = $stats_result->fetch_assoc();
            ?>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
                <div style="background: #e3f2fd; padding: 1rem; border-radius: 8px;">
                    <h3 style="color: #1976d2; margin-bottom: 0.5rem;">Total Classes</h3>
                    <p style="font-size: 2rem; font-weight: bold; color: #0d47a1;">
                        <?php echo $stats['total_classes']; ?>
                    </p>
                </div>
                <div style="background: #e8f5e9; padding: 1rem; border-radius: 8px;">
                    <h3 style="color: #388e3c; margin-bottom: 0.5rem;">Total Students</h3>
                    <p style="font-size: 2rem; font-weight: bold; color: #1b5e20;">
                        <?php echo $stats['total_students'] ?: 0; ?>
                    </p>
                </div>
                <div style="background: #fff3e0; padding: 1rem; border-radius: 8px;">
                    <h3 style="color: #f57c00; margin-bottom: 0.5rem;">Total Subjects</h3>
                    <p style="font-size: 2rem; font-weight: bold; color: #e65100;">
                        <?php echo $stats['total_subjects'] ?: 0; ?>
                    </p>
                </div>
                <div style="background: #f3e5f5; padding: 1rem; border-radius: 8px;">
                    <h3 style="color: #7b1fa2; margin-bottom: 0.5rem;">Assigned Teachers</h3>
                    <p style="font-size: 2rem; font-weight: bold; color: #4a148c;">
                        <?php echo $stats['assigned_teachers']; ?>
                    </p>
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

        // Confirm delete
        function confirmDelete(form) {
            return confirm('Are you sure you want to delete this class? This action cannot be undone.');
        }

        // Form validation
        document.addEventListener('DOMContentLoaded', function() {
            var form = document.querySelector('form');
            if (form) {
                form.addEventListener('submit', function(e) {
                    var className = document.getElementById('class_name').value.trim();
                    if (!className) {
                        e.preventDefault();
                        alert('Class name is required!');
                        return false;
                    }
                });
            }
        });

        // Responsive table highlighting
        document.addEventListener('DOMContentLoaded', function() {
            var table = document.querySelector('.data-table');
            if (table) {
                var rows = table.getElementsByTagName('tr');
                for (var i = 1; i < rows.length; i++) {
                    rows[i].addEventListener('mouseenter', function() {
                        this.style.backgroundColor = '#f0f7ff';
                    });
                    rows[i].addEventListener('mouseleave', function() {
                        this.style.backgroundColor = '';
                    });
                }
            }
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>