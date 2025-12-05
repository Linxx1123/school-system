<?php
// edit_assignment.php
require_once 'db.php';

// Check if user is logged in
if (!is_logged_in()) {
    header("Location: login.php");
    exit();
}

// Only teachers and admins can edit assignments
$allowed_roles = ['admin', 'teacher'];
if (!in_array($_SESSION['role'], $allowed_roles)) {
    header("Location: dashboard.php");
    exit();
}

$message = '';
$error = '';
$assignment = null;
$classes = [];

// Check if assignment ID is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: assignments.php");
    exit();
}

$assignment_id = (int)$_GET['id'];

// Get assignment details
$assignment_query = "
    SELECT a.*, 
           u.full_name as teacher_name,
           c.class_name
    FROM assignments a
    JOIN users u ON a.teacher_id = u.id
    JOIN classes c ON a.class_id = c.id
    WHERE a.id = ?
";
$stmt = $conn->prepare($assignment_query);
$stmt->bind_param("i", $assignment_id);
$stmt->execute();
$assignment_result = $stmt->get_result();

if ($assignment_result->num_rows === 0) {
    $error = "Assignment not found!";
} else {
    $assignment = $assignment_result->fetch_assoc();
}
$stmt->close();

// Check if current user is the teacher who created the assignment or an admin
if ($assignment) {
    $current_user_id = $_SESSION['user_id'];
    if ($_SESSION['role'] !== 'admin' && $assignment['teacher_id'] != $current_user_id) {
        $error = "You don't have permission to edit this assignment!";
        $assignment = null;
    }
}

// Get classes for dropdown
if ($_SESSION['role'] === 'admin') {
    // Admin can see all classes
    $classes_query = "SELECT id, class_name FROM classes ORDER BY class_name";
    $stmt = $conn->prepare($classes_query);
} else {
    // Teacher can only see their own classes
    $teacher_id = get_teacher_info($_SESSION['user_id'], $conn)['id'] ?? 0;
    $classes_query = "SELECT id, class_name FROM classes WHERE teacher_id = ? ORDER BY class_name";
    $stmt = $conn->prepare($classes_query);
    $stmt->bind_param("i", $teacher_id);
}

$stmt->execute();
$classes_result = $stmt->get_result();
while ($row = $classes_result->fetch_assoc()) {
    $classes[] = $row;
}
$stmt->close();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update') {
    if (!$assignment) {
        $error = "Assignment not found!";
    } else {
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $subject = trim($_POST['subject'] ?? '');
        $due_date = $_POST['due_date'] ?? '';
        $max_score = (int)($_POST['max_score'] ?? 100);
        $class_id = (int)($_POST['class_id'] ?? $assignment['class_id']);
        
        // Validation
        if (empty($title)) {
            $error = "Assignment title is required!";
        } elseif (empty($due_date)) {
            $error = "Due date is required!";
        } elseif (strtotime($due_date) < strtotime('today')) {
            $error = "Due date cannot be in the past!";
        } elseif ($max_score < 1 || $max_score > 1000) {
            $error = "Maximum score must be between 1 and 1000!";
        } else {
            // Update assignment
            $update_query = "
                UPDATE assignments 
                SET title = ?, 
                    description = ?, 
                    subject = ?, 
                    due_date = ?, 
                    max_score = ?,
                    class_id = ?,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = ?
            ";
            
            $update_stmt = $conn->prepare($update_query);
            $update_stmt->bind_param("ssssiii", $title, $description, $subject, $due_date, $max_score, $class_id, $assignment_id);
            
            if ($update_stmt->execute()) {
                $message = "Assignment updated successfully!";
                
                // Refresh assignment data
                $refresh_stmt = $conn->prepare($assignment_query);
                $refresh_stmt->bind_param("i", $assignment_id);
                $refresh_stmt->execute();
                $assignment_result = $refresh_stmt->get_result();
                $assignment = $assignment_result->fetch_assoc();
                $refresh_stmt->close();
            } else {
                $error = "Error updating assignment: " . $conn->error;
            }
            $update_stmt->close();
        }
    }
}

// Handle assignment deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    if (!$assignment) {
        $error = "Assignment not found!";
    } else {
        // Check if there are any submissions
        $check_stmt = $conn->prepare("SELECT COUNT(*) as submission_count FROM assignment_submissions WHERE assignment_id = ?");
        $check_stmt->bind_param("i", $assignment_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        $submission_count = $check_result->fetch_assoc()['submission_count'];
        $check_stmt->close();
        
        if ($submission_count > 0) {
            $error = "Cannot delete assignment that has submissions!";
        } else {
            $delete_stmt = $conn->prepare("DELETE FROM assignments WHERE id = ?");
            $delete_stmt->bind_param("i", $assignment_id);
            
            if ($delete_stmt->execute()) {
                $delete_stmt->close();
                header("Location: assignments.php?message=Assignment deleted successfully!");
                exit();
            } else {
                $error = "Error deleting assignment: " . $conn->error;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Assignment - School Management System</title>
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

        /* Main Content Grid */
        .content-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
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

        /* Form Styles */
        .form-group {
            margin-bottom: 1.5rem;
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

        textarea.form-control {
            min-height: 150px;
            resize: vertical;
        }

        /* Assignment Info */
        .assignment-info {
            background: #f8f9fa;
            padding: 1.5rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
        }

        .info-row {
            display: flex;
            margin-bottom: 0.75rem;
            padding-bottom: 0.75rem;
            border-bottom: 1px solid #e2e8f0;
        }

        .info-row:last-child {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }

        .info-label {
            width: 150px;
            font-weight: 600;
            color: #4a5568;
        }

        .info-value {
            flex: 1;
            color: #333;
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

        .btn-group {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            margin-top: 2rem;
        }

        /* Submissions Table */
        .table-responsive {
            overflow-x: auto;
            margin-top: 1rem;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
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

            .card {
                padding: 1rem;
            }

            .content-grid {
                gap: 1rem;
            }

            .info-row {
                flex-direction: column;
            }

            .info-label {
                width: 100%;
                margin-bottom: 0.25rem;
            }

            .btn-group {
                flex-direction: column;
            }

            .btn {
                width: 100%;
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

            .form-control {
                padding: 0.5rem;
            }

            .btn {
                padding: 0.5rem 1rem;
            }
        }

        /* Confirmation Modal */
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }

        .modal {
            background: white;
            padding: 2rem;
            border-radius: 10px;
            max-width: 500px;
            width: 90%;
            animation: slideIn 0.3s ease-out;
        }

        .modal h3 {
            margin-bottom: 1rem;
            color: #dc3545;
        }

        .modal-buttons {
            display: flex;
            gap: 1rem;
            margin-top: 2rem;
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
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <h1>📝 Edit Assignment</h1>
            <div class="nav-links">
                <a href="dashboard.php">Dashboard</a>
                <a href="assignments.php">All Assignments</a>
                <a href="class_details.php?id=<?php echo $assignment['class_id'] ?? ''; ?>">Back to Class</a>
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

        <?php if (!$assignment): ?>
            <div class="card">
                <div class="empty-state">
                    <div>❌</div>
                    <h3>Assignment Not Found</h3>
                    <p>The assignment you're trying to edit doesn't exist or you don't have permission to access it.</p>
                    <a href="assignments.php" class="btn btn-primary">Back to Assignments</a>
                </div>
            </div>
        <?php else: ?>
            <div class="content-grid">
                <!-- Assignment Information -->
                <div>
                    <div class="card">
                        <h2>📋 Assignment Information</h2>
                        <div class="assignment-info">
                            <div class="info-row">
                                <div class="info-label">Assignment ID:</div>
                                <div class="info-value">#<?php echo $assignment['id']; ?></div>
                            </div>
                            <div class="info-row">
                                <div class="info-label">Created By:</div>
                                <div class="info-value"><?php echo htmlspecialchars($assignment['teacher_name']); ?></div>
                            </div>
                            <div class="info-row">
                                <div class="info-label">Class:</div>
                                <div class="info-value"><?php echo htmlspecialchars($assignment['class_name']); ?></div>
                            </div>
                            <div class="info-row">
                                <div class="info-label">Created Date:</div>
                                <div class="info-value"><?php echo date('M d, Y, h:i A', strtotime($assignment['created_at'])); ?></div>
                            </div>
                            <div class="info-row">
                                <div class="info-label">Last Updated:</div>
                                <div class="info-value">
                                    <?php echo $assignment['updated_at'] ? date('M d, Y, h:i A', strtotime($assignment['updated_at'])) : 'Never'; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Submissions -->
                    <div class="card">
                        <h2>📤 Submissions</h2>
                        <?php
                        // Get submissions for this assignment
                        $submissions_query = "
                            SELECT s.*, u.full_name as student_name
                            FROM assignment_submissions s
                            JOIN users u ON s.student_id = u.id
                            WHERE s.assignment_id = ?
                            ORDER BY s.submitted_at DESC
                        ";
                        $stmt = $conn->prepare($submissions_query);
                        $stmt->bind_param("i", $assignment_id);
                        $stmt->execute();
                        $submissions_result = $stmt->get_result();
                        $submissions = [];
                        while ($row = $submissions_result->fetch_assoc()) {
                            $submissions[] = $row;
                        }
                        $stmt->close();
                        ?>
                        
                        <?php if (!empty($submissions)): ?>
                            <div class="table-responsive">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>Student</th>
                                            <th>Submitted</th>
                                            <th>Score</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($submissions as $submission): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($submission['student_name']); ?></td>
                                                <td><?php echo date('M d, Y', strtotime($submission['submitted_at'])); ?></td>
                                                <td>
                                                    <?php if ($submission['score'] !== null): ?>
                                                        <span class="badge badge-success"><?php echo $submission['score']; ?>/100</span>
                                                    <?php else: ?>
                                                        <span class="badge badge-warning">Not Graded</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($submission['graded_at']): ?>
                                                        <span class="badge badge-success">Graded</span>
                                                    <?php else: ?>
                                                        <span class="badge badge-warning">Pending</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <div style="text-align: center; margin-top: 1rem;">
                                <a href="grade_submissions.php?assignment_id=<?php echo $assignment_id; ?>" class="btn btn-primary">
                                    Grade Submissions (<?php echo count($submissions); ?>)
                                </a>
                            </div>
                        <?php else: ?>
                            <div class="empty-state">
                                <div>📭</div>
                                <p>No submissions yet</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Edit Form -->
                <div>
                    <div class="card">
                        <h2>✏️ Edit Assignment</h2>
                        <form method="POST" action="">
                            <input type="hidden" name="action" value="update">
                            
                            <div class="form-group">
                                <label for="title">Assignment Title *</label>
                                <input type="text" 
                                       id="title" 
                                       name="title" 
                                       class="form-control" 
                                       value="<?php echo htmlspecialchars($assignment['title']); ?>" 
                                       required 
                                       placeholder="Enter assignment title">
                            </div>
                            
                            <div class="form-group">
                                <label for="description">Description</label>
                                <textarea id="description" 
                                          name="description" 
                                          class="form-control" 
                                          placeholder="Enter assignment description"><?php echo htmlspecialchars($assignment['description']); ?></textarea>
                            </div>
                            
                            <div class="form-group">
                                <label for="subject">Subject *</label>
                                <input type="text" 
                                       id="subject" 
                                       name="subject" 
                                       class="form-control" 
                                       value="<?php echo htmlspecialchars($assignment['subject']); ?>" 
                                       required 
                                       placeholder="Enter subject">
                            </div>
                            
                            <?php if ($_SESSION['role'] === 'admin'): ?>
                                <div class="form-group">
                                    <label for="class_id">Class *</label>
                                    <select id="class_id" name="class_id" class="form-control" required>
                                        <option value="">-- Select Class --</option>
                                        <?php foreach ($classes as $class_item): ?>
                                            <option value="<?php echo $class_item['id']; ?>"
                                                <?php echo $assignment['class_id'] == $class_item['id'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($class_item['class_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            <?php else: ?>
                                <input type="hidden" name="class_id" value="<?php echo $assignment['class_id']; ?>">
                            <?php endif; ?>
                            
                            <div class="form-group">
                                <label for="due_date">Due Date *</label>
                                <input type="date" 
                                       id="due_date" 
                                       name="due_date" 
                                       class="form-control" 
                                       value="<?php echo date('Y-m-d', strtotime($assignment['due_date'])); ?>" 
                                       required 
                                       min="<?php echo date('Y-m-d'); ?>">
                            </div>
                            
                            <div class="form-group">
                                <label for="max_score">Maximum Score (1-1000)</label>
                                <input type="number" 
                                       id="max_score" 
                                       name="max_score" 
                                       class="form-control" 
                                       value="<?php echo $assignment['max_score']; ?>" 
                                       min="1" 
                                       max="1000" 
                                       step="1">
                            </div>
                            
                            <div class="btn-group">
                                <button type="submit" class="btn btn-primary">Update Assignment</button>
                                <a href="assignments.php" class="btn btn-secondary">Cancel</a>
                            </div>
                        </form>
                        
                        <!-- Delete Button -->
                        <div style="margin-top: 2rem; padding-top: 1.5rem; border-top: 1px solid #e2e8f0;">
                            <h3 style="color: #dc3545; margin-bottom: 1rem;">Danger Zone</h3>
                            <p style="color: #6c757d; margin-bottom: 1rem;">Once you delete an assignment, there is no going back. Please be certain.</p>
                            <form method="POST" action="" id="deleteForm">
                                <input type="hidden" name="action" value="delete">
                                <button type="button" onclick="confirmDelete()" class="btn btn-danger">Delete Assignment</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Confirmation Modal -->
    <div id="deleteModal" class="modal-overlay">
        <div class="modal">
            <h3>⚠️ Delete Assignment</h3>
            <p>Are you sure you want to delete this assignment?</p>
            <p><strong>This action cannot be undone.</strong></p>
            
            <div class="modal-buttons">
                <button type="button" onclick="submitDelete()" class="btn btn-danger">Yes, Delete It</button>
                <button type="button" onclick="closeModal()" class="btn btn-secondary">Cancel</button>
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

        // Delete confirmation
        function confirmDelete() {
            document.getElementById('deleteModal').style.display = 'flex';
        }

        function closeModal() {
            document.getElementById('deleteModal').style.display = 'none';
        }

        function submitDelete() {
            document.getElementById('deleteForm').submit();
        }

        // Close modal when clicking outside
        document.getElementById('deleteModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });

        // Form validation
        document.addEventListener('DOMContentLoaded', function() {
            var form = document.querySelector('form');
            if (form) {
                form.addEventListener('submit', function(e) {
                    var title = document.getElementById('title').value.trim();
                    var dueDate = document.getElementById('due_date').value;
                    var maxScore = document.getElementById('max_score').value;
                    
                    if (!title) {
                        e.preventDefault();
                        alert('Assignment title is required!');
                        return false;
                    }
                    
                    if (!dueDate) {
                        e.preventDefault();
                        alert('Due date is required!');
                        return false;
                    }
                    
                    if (new Date(dueDate) < new Date()) {
                        e.preventDefault();
                        alert('Due date cannot be in the past!');
                        return false;
                    }
                    
                    if (maxScore && (maxScore < 1 || maxScore > 1000)) {
                        e.preventDefault();
                        alert('Maximum score must be between 1 and 1000!');
                        return false;
                    }
                });
            }
        });

        // Due date minimum
        document.getElementById('due_date').min = new Date().toISOString().split('T')[0];
    </script>
</body>
</html>
<?php $conn->close(); ?>