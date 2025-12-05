<?php
// view_schedule.php
require_once 'db.php';

// Check if user is logged in
if (!is_logged_in()) {
    header("Location: login.php");
    exit();
}

// Get user info
$user_id = $_SESSION['user_id'];
$username = $_SESSION['username'];
$full_name = $_SESSION['full_name'];
$role = $_SESSION['role'];

// Get current week
$current_date = date('Y-m-d');
$week_start = date('Y-m-d', strtotime('monday this week'));
$week_end = date('Y-m-d', strtotime('sunday this week'));

// Get next week
$next_week_start = date('Y-m-d', strtotime('monday next week'));
$next_week_end = date('Y-m-d', strtotime('sunday next week'));

// Get previous week
$prev_week_start = date('Y-m-d', strtotime('monday last week'));
$prev_week_end = date('Y-m-d', strtotime('sunday last week'));

// Determine which week to show
if (isset($_GET['week'])) {
    if ($_GET['week'] === 'next') {
        $week_start = $next_week_start;
        $week_end = $next_week_end;
        $week_label = 'Next Week';
    } elseif ($_GET['week'] === 'prev') {
        $week_start = $prev_week_start;
        $week_end = $prev_week_end;
        $week_label = 'Previous Week';
    } else {
        $week_label = 'This Week';
    }
} else {
    $week_label = 'This Week';
}

// Generate days of the week
$days = [];
$current_day = strtotime($week_start);
$end_day = strtotime($week_end);

while ($current_day <= $end_day) {
    $days[] = [
        'date' => date('Y-m-d', $current_day),
        'day_name' => date('l', $current_day),
        'day_short' => date('D', $current_day),
        'day_number' => date('j', $current_day),
        'month' => date('M', $current_day),
        'is_today' => date('Y-m-d', $current_day) === $current_date
    ];
    $current_day = strtotime('+1 day', $current_day);
}

// Sample schedule data (In real application, fetch from database)
$schedule_data = [];

// If user is a student, fetch their schedule
if ($role === 'student') {
    // Get student info
    $student_info = get_student_info($user_id, $conn);
    
    if (!empty($student_info)) {
        // Sample data - replace with actual database query
        $schedule_data = [
            'Monday' => [
                [
                    'time' => '08:00 AM - 09:30 AM',
                    'subject' => 'Mathematics',
                    'teacher' => 'Mr. John Smith',
                    'room' => 'Room 101',
                    'type' => 'Lecture',
                    'icon' => 'fa-calculator',
                    'color' => 'primary'
                ],
                [
                    'time' => '10:00 AM - 11:30 AM',
                    'subject' => 'Physics',
                    'teacher' => 'Dr. Sarah Johnson',
                    'room' => 'Lab 201',
                    'type' => 'Lab',
                    'icon' => 'fa-atom',
                    'color' => 'info'
                ],
                [
                    'time' => '01:00 PM - 02:30 PM',
                    'subject' => 'English Literature',
                    'teacher' => 'Ms. Emily Brown',
                    'room' => 'Room 105',
                    'type' => 'Lecture',
                    'icon' => 'fa-book',
                    'color' => 'warning'
                ]
            ],
            'Tuesday' => [
                [
                    'time' => '09:00 AM - 10:30 AM',
                    'subject' => 'Chemistry',
                    'teacher' => 'Prof. Robert Wilson',
                    'room' => 'Lab 202',
                    'type' => 'Lab',
                    'icon' => 'fa-flask',
                    'color' => 'danger'
                ],
                [
                    'time' => '11:00 AM - 12:30 PM',
                    'subject' => 'Computer Science',
                    'teacher' => 'Mr. Michael Davis',
                    'room' => 'Computer Lab',
                    'type' => 'Practical',
                    'icon' => 'fa-laptop-code',
                    'color' => 'success'
                ]
            ],
            'Wednesday' => [
                [
                    'time' => '08:30 AM - 10:00 AM',
                    'subject' => 'Biology',
                    'teacher' => 'Dr. Lisa Miller',
                    'room' => 'Lab 203',
                    'type' => 'Lab',
                    'icon' => 'fa-dna',
                    'color' => 'success'
                ],
                [
                    'time' => '10:30 AM - 12:00 PM',
                    'subject' => 'History',
                    'teacher' => 'Mrs. Patricia Wilson',
                    'room' => 'Room 102',
                    'type' => 'Lecture',
                    'icon' => 'fa-landmark',
                    'color' => 'secondary'
                ]
            ],
            'Thursday' => [
                [
                    'time' => '09:00 AM - 10:30 AM',
                    'subject' => 'Physical Education',
                    'teacher' => 'Coach James Taylor',
                    'room' => 'Gymnasium',
                    'type' => 'Practical',
                    'icon' => 'fa-running',
                    'color' => 'danger'
                ],
                [
                    'time' => '11:00 AM - 12:30 PM',
                    'subject' => 'Art & Design',
                    'teacher' => 'Ms. Jennifer Anderson',
                    'room' => 'Art Room',
                    'type' => 'Practical',
                    'icon' => 'fa-palette',
                    'color' => 'warning'
                ]
            ],
            'Friday' => [
                [
                    'time' => '08:00 AM - 09:30 AM',
                    'subject' => 'Mathematics',
                    'teacher' => 'Mr. John Smith',
                    'room' => 'Room 101',
                    'type' => 'Lecture',
                    'icon' => 'fa-calculator',
                    'color' => 'primary'
                ],
                [
                    'time' => '10:00 AM - 11:30 AM',
                    'subject' => 'Library Session',
                    'teacher' => 'Librarian',
                    'room' => 'Library',
                    'type' => 'Self-Study',
                    'icon' => 'fa-book-reader',
                    'color' => 'secondary'
                ],
                [
                    'time' => '01:00 PM - 03:00 PM',
                    'subject' => 'Club Activities',
                    'teacher' => 'Various',
                    'room' => 'Various',
                    'type' => 'Extra-curricular',
                    'icon' => 'fa-users',
                    'color' => 'info'
                ]
            ]
        ];
    }
} elseif ($role === 'teacher') {
    // If user is a teacher, fetch their teaching schedule
    $teacher_info = get_teacher_info($user_id, $conn);
    
    if (!empty($teacher_info)) {
        // Sample data for teachers
        $schedule_data = [
            'Monday' => [
                [
                    'time' => '08:00 AM - 09:30 AM',
                    'subject' => 'Mathematics - Grade 10A',
                    'class' => 'Grade 10A',
                    'room' => 'Room 101',
                    'type' => 'Teaching',
                    'icon' => 'fa-chalkboard-teacher',
                    'color' => 'primary'
                ],
                [
                    'time' => '10:00 AM - 11:30 AM',
                    'subject' => 'Mathematics - Grade 10B',
                    'class' => 'Grade 10B',
                    'room' => 'Room 102',
                    'type' => 'Teaching',
                    'icon' => 'fa-chalkboard-teacher',
                    'color' => 'primary'
                ]
            ],
            'Tuesday' => [
                [
                    'time' => '09:00 AM - 10:30 AM',
                    'subject' => 'Mathematics - Grade 11',
                    'class' => 'Grade 11',
                    'room' => 'Room 103',
                    'type' => 'Teaching',
                    'icon' => 'fa-chalkboard-teacher',
                    'color' => 'primary'
                ]
            ],
            'Wednesday' => [
                [
                    'time' => '10:00 AM - 12:00 PM',
                    'subject' => 'Department Meeting',
                    'class' => 'Staff',
                    'room' => 'Conference Room',
                    'type' => 'Meeting',
                    'icon' => 'fa-users',
                    'color' => 'info'
                ]
            ],
            'Thursday' => [
                [
                    'time' => '08:30 AM - 10:00 AM',
                    'subject' => 'Mathematics - Grade 12',
                    'class' => 'Grade 12',
                    'room' => 'Room 104',
                    'type' => 'Teaching',
                    'icon' => 'fa-chalkboard-teacher',
                    'color' => 'primary'
                ]
            ],
            'Friday' => [
                [
                    'time' => '09:00 AM - 11:00 AM',
                    'subject' => 'Exam Preparation',
                    'class' => 'Grade 10A',
                    'room' => 'Room 101',
                    'type' => 'Tutoring',
                    'icon' => 'fa-graduation-cap',
                    'color' => 'success'
                ]
            ]
        ];
    }
}

// Get upcoming events
$upcoming_events = [];
if ($role === 'student') {
    $upcoming_events = [
        [
            'title' => 'Mathematics Mid-Term Exam',
            'date' => date('Y-m-d', strtotime('+3 days')),
            'time' => '09:00 AM - 11:00 AM',
            'type' => 'exam',
            'subject' => 'Mathematics',
            'room' => 'Exam Hall A'
        ],
        [
            'title' => 'Science Project Submission',
            'date' => date('Y-m-d', strtotime('+5 days')),
            'time' => 'Before 4:00 PM',
            'type' => 'assignment',
            'subject' => 'Science',
            'room' => 'Science Lab'
        ],
        [
            'title' => 'Parent-Teacher Meeting',
            'date' => date('Y-m-d', strtotime('+7 days')),
            'time' => '02:00 PM - 04:00 PM',
            'type' => 'meeting',
            'subject' => 'General',
            'room' => 'Conference Room'
        ]
    ];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Schedule - School Management System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="style.css">
    <style>
        .schedule-header {
            background: linear-gradient(135deg, #1abc9c 0%, #16a085 100%);
            color: white;
            padding: 2rem;
            border-radius: 10px;
            margin-bottom: 2rem;
        }
        
        .schedule-header h1 {
            color: white;
            margin: 0 0 10px 0;
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .schedule-header p {
            opacity: 0.9;
            margin: 0;
        }
        
        .week-navigation {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            flex-wrap: wrap;
            gap: 15px;
        }
        
        .week-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .current-week {
            background: white;
            color: #16a085;
            padding: 8px 20px;
            border-radius: 20px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
            box-shadow: 0 3px 10px rgba(0,0,0,0.1);
        }
        
        .nav-buttons {
            display: flex;
            gap: 10px;
        }
        
        .week-btn {
            padding: 10px 20px;
            background: #f8f9fa;
            border: 2px solid #ddd;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
        }
        
        .week-btn:hover {
            background: #e9ecef;
        }
        
        .week-btn.active {
            background: #1abc9c;
            color: white;
            border-color: #1abc9c;
        }
        
        .schedule-container {
            display: grid;
            grid-template-columns: 1fr 350px;
            gap: 2rem;
        }
        
        .days-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
        }
        
        .day-card {
            background: white;
            border-radius: 10px;
            padding: 1.5rem;
            box-shadow: 0 3px 10px rgba(0,0,0,0.1);
            transition: all 0.3s;
        }
        
        .day-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.15);
        }
        
        .day-card.today {
            border: 2px solid #1abc9c;
            position: relative;
        }
        
        .day-card.today::before {
            content: 'Today';
            position: absolute;
            top: 10px;
            right: 10px;
            background: #1abc9c;
            color: white;
            padding: 3px 10px;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 600;
        }
        
        .day-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid #eee;
        }
        
        .day-title {
            font-weight: 600;
            font-size: 1.2rem;
            color: #2c3e50;
        }
        
        .date {
            color: #95a5a6;
            font-size: 0.9rem;
            background: #f8f9fa;
            padding: 3px 10px;
            border-radius: 12px;
        }
        
        .class-item {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 1rem;
            margin-bottom: 1rem;
            border-left: 4px solid #3498db;
            transition: all 0.3s;
        }
        
        .class-item:hover {
            background: #e9ecef;
        }
        
        .class-time {
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 5px;
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.9rem;
        }
        
        .class-time i {
            font-size: 0.9rem;
            color: #3498db;
        }
        
        .class-subject {
            font-size: 1.1rem;
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .class-details {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-top: 10px;
            font-size: 0.9rem;
            color: #666;
        }
        
        .class-detail {
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .class-type {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 600;
            margin-left: 10px;
            text-transform: uppercase;
        }
        
        .type-lecture { background: #e3f2fd; color: #1976d2; }
        .type-lab { background: #f3e5f5; color: #7b1fa2; }
        .type-practical { background: #e8f5e9; color: #2e7d32; }
        .type-teaching { background: #fff3e0; color: #ef6c00; }
        .type-meeting { background: #e0f2f1; color: #00695c; }
        .type-tutoring { background: #e8eaf6; color: #3949ab; }
        .type-self-study { background: #fce4ec; color: #c2185b; }
        .type-extra-curricular { background: #f3e5f5; color: #7b1fa2; }
        
        .empty-day {
            text-align: center;
            padding: 2rem;
            color: #95a5a6;
        }
        
        .empty-day i {
            font-size: 3rem;
            margin-bottom: 1rem;
            opacity: 0.3;
        }
        
        /* Sidebar Styles */
        .sidebar {
            background: white;
            border-radius: 10px;
            padding: 1.5rem;
            box-shadow: 0 3px 10px rgba(0,0,0,0.1);
            height: fit-content;
            position: sticky;
            top: 20px;
        }
        
        .sidebar-section {
            margin-bottom: 2rem;
        }
        
        .sidebar-section:last-child {
            margin-bottom: 0;
        }
        
        .sidebar-section h3 {
            color: #2c3e50;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #eee;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .event-item {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 1rem;
            margin-bottom: 1rem;
            border-left: 4px solid #e74c3c;
        }
        
        .event-item.assignment {
            border-left-color: #3498db;
        }
        
        .event-item.meeting {
            border-left-color: #2ecc71;
        }
        
        .event-title {
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 5px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .event-date {
            color: #95a5a6;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .countdown {
            font-size: 0.9rem;
            color: #666;
            display: flex;
            align-items: center;
            gap: 5px;
            margin-top: 8px;
        }
        
        .countdown.danger {
            color: #e74c3c;
            font-weight: 600;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1rem;
        }
        
        .stat-card {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 1rem;
            text-align: center;
            border-top: 4px solid #3498db;
        }
        
        .stat-value {
            font-size: 1.5rem;
            font-weight: 700;
            color: #2c3e50;
            margin: 5px 0;
        }
        
        .stat-label {
            font-size: 0.85rem;
            color: #95a5a6;
        }
        
        /* Quick Actions */
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
        }
        
        .action-btn {
            background: #3498db;
            color: white;
            border: none;
            border-radius: 8px;
            padding: 10px;
            cursor: pointer;
            font-size: 0.9rem;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 5px;
            transition: all 0.3s;
        }
        
        .action-btn:hover {
            background: #2980b9;
            transform: translateY(-2px);
        }
        
        .action-btn i {
            font-size: 1.2rem;
        }
        
        .action-btn.secondary {
            background: #95a5a6;
        }
        
        .action-btn.secondary:hover {
            background: #7f8c8d;
        }
        
        /* Print Button */
        .print-btn {
            position: fixed;
            bottom: 20px;
            right: 20px;
            width: 60px;
            height: 60px;
            background: #3498db;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            box-shadow: 0 5px 15px rgba(52, 152, 219, 0.3);
            cursor: pointer;
            transition: all 0.3s;
            z-index: 100;
        }
        
        .print-btn:hover {
            transform: scale(1.1);
            background: #2980b9;
        }
        
        /* Responsive Design */
        @media (max-width: 1024px) {
            .schedule-container {
                grid-template-columns: 1fr;
            }
            
            .days-grid {
                grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            }
        }
        
        @media (max-width: 768px) {
            .week-navigation {
                flex-direction: column;
                align-items: stretch;
            }
            
            .week-info {
                justify-content: space-between;
            }
            
            .nav-buttons {
                justify-content: center;
            }
            
            .days-grid {
                grid-template-columns: 1fr;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .quick-actions {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        
        @media (max-width: 480px) {
            .schedule-header {
                padding: 1.5rem;
            }
            
            .schedule-header h1 {
                font-size: 1.5rem;
            }
            
            .day-card {
                padding: 1rem;
            }
            
            .class-details {
                flex-direction: column;
                gap: 8px;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .quick-actions {
                grid-template-columns: 1fr;
            }
        }
        
        /* Print Styles */
        @media print {
            .nav-links,
            .week-navigation,
            .print-btn,
            .sidebar,
            footer {
                display: none !important;
            }
            
            .day-card {
                break-inside: avoid;
                box-shadow: none !important;
                border: 1px solid #ddd !important;
            }
            
            .schedule-container {
                grid-template-columns: 1fr;
            }
            
            body {
                font-size: 12px;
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
                    <span><?php echo htmlspecialchars($full_name); ?> 
                    <span class="role-badge role-<?php echo $role; ?>">
                        <i class="fas fa-user-tag"></i>
                        <?php echo ucfirst($role); ?>
                    </span></span>
                </div>
                <a href="dashboard.php">
                    <i class="fas fa-home"></i> Dashboard
                </a>
                <a href="view_notifications.php">
                    <i class="fas fa-bell"></i> Notifications
                </a>
                <a href="logout.php">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </nav>
        </div>
    </header>

    <main>
        <div class="container">
            <div class="schedule-header">
                <h1>
                    <i class="fas fa-calendar-alt"></i> My Schedule
                </h1>
                <p>
                    <?php echo $role === 'student' ? 'View your class schedule and upcoming events' : 'View your teaching schedule and timetable'; ?>
                </p>
            </div>
            
            <div class="week-navigation">
                <div class="week-info">
                    <div class="current-week">
                        <i class="far fa-calendar"></i>
                        <?php echo $week_label; ?> (<?php echo date('M j', strtotime($week_start)); ?> - <?php echo date('M j', strtotime($week_end)); ?>)
                    </div>
                </div>
                
                <div class="nav-buttons">
                    <a href="?week=prev" class="week-btn">
                        <i class="fas fa-chevron-left"></i> Previous Week
                    </a>
                    <a href="?week=current" class="week-btn <?php echo !isset($_GET['week']) || $_GET['week'] === 'current' ? 'active' : ''; ?>">
                        <i class="fas fa-calendar-week"></i> Current Week
                    </a>
                    <a href="?week=next" class="week-btn">
                        Next Week <i class="fas fa-chevron-right"></i>
                    </a>
                </div>
            </div>
            
            <div class="schedule-container">
                <div class="days-grid">
                    <?php foreach ($days as $day): 
                        $day_name = $day['day_name'];
                        $has_classes = isset($schedule_data[$day_name]) && !empty($schedule_data[$day_name]);
                    ?>
                        <div class="day-card <?php echo $day['is_today'] ? 'today' : ''; ?>">
                            <div class="day-header">
                                <div class="day-title">
                                    <i class="far fa-calendar-day"></i> <?php echo $day['day_name']; ?>
                                </div>
                                <div class="date"><?php echo $day['month'] . ' ' . $day['day_number']; ?></div>
                            </div>
                            
                            <?php if ($has_classes): ?>
                                <?php foreach ($schedule_data[$day_name] as $class): ?>
                                    <div class="class-item">
                                        <div class="class-time">
                                            <i class="far fa-clock"></i> <?php echo $class['time']; ?>
                                            <span class="class-type type-<?php echo strtolower($class['type']); ?>">
                                                <?php echo $class['type']; ?>
                                            </span>
                                        </div>
                                        <div class="class-subject">
                                            <i class="fas <?php echo $class['icon']; ?>"></i>
                                            <?php echo htmlspecialchars($class['subject']); ?>
                                        </div>
                                        <div class="class-details">
                                            <div class="class-detail">
                                                <i class="fas fa-chalkboard-teacher"></i>
                                                <?php echo htmlspecialchars($class['teacher']); ?>
                                            </div>
                                            <div class="class-detail">
                                                <i class="fas fa-door-open"></i>
                                                <?php echo htmlspecialchars($class['room']); ?>
                                            </div>
                                            <?php if (isset($class['class'])): ?>
                                                <div class="class-detail">
                                                    <i class="fas fa-users"></i>
                                                    <?php echo htmlspecialchars($class['class']); ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="empty-day">
                                    <i class="fas fa-calendar-times"></i>
                                    <h4>No Classes Scheduled</h4>
                                    <p><?php echo $role === 'student' ? 'Enjoy your day off!' : 'No teaching hours scheduled'; ?></p>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <!-- Sidebar -->
                <div class="sidebar">
                    <!-- Upcoming Events Section -->
                    <?php if (!empty($upcoming_events)): ?>
                        <div class="sidebar-section">
                            <h3><i class="fas fa-calendar-check"></i> Upcoming Events</h3>
                            <?php foreach ($upcoming_events as $event): 
                                $days_left = floor((strtotime($event['date']) - time()) / (60 * 60 * 24));
                                $event_class = '';
                                switch($event['type']) {
                                    case 'exam': $event_class = ''; break;
                                    case 'assignment': $event_class = 'assignment'; break;
                                    case 'meeting': $event_class = 'meeting'; break;
                                }
                            ?>
                                <div class="event-item <?php echo $event_class; ?>">
                                    <div class="event-title">
                                        <i class="fas fa-<?php echo $event['type'] === 'exam' ? 'file-alt' : ($event['type'] === 'assignment' ? 'tasks' : 'users'); ?>"></i>
                                        <?php echo htmlspecialchars($event['title']); ?>
                                    </div>
                                    <div class="event-date">
                                        <i class="far fa-calendar"></i>
                                        <?php echo date('M j, Y', strtotime($event['date'])); ?> • <?php echo $event['time']; ?>
                                    </div>
                                    <div class="countdown <?php echo $days_left <= 3 ? 'danger' : ''; ?>">
                                        <i class="fas fa-hourglass-half"></i>
                                        <?php 
                                        if ($days_left > 1) {
                                            echo "{$days_left} days left";
                                        } elseif ($days_left == 1) {
                                            echo "Tomorrow";
                                        } else {
                                            echo "Today";
                                        }
                                        ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Statistics Section -->
                    <div class="sidebar-section">
                        <h3><i class="fas fa-chart-bar"></i> This Week</h3>
                        <div class="stats-grid">
                            <?php
                            // Calculate statistics
                            $total_classes = 0;
                            $total_hours = 0;
                            foreach ($schedule_data as $day_classes) {
                                $total_classes += count($day_classes);
                                // Estimate hours (each class is 1.5 hours in sample data)
                                $total_hours += count($day_classes) * 1.5;
                            }
                            ?>
                            <div class="stat-card">
                                <div class="stat-value"><?php echo $total_classes; ?></div>
                                <div class="stat-label">Total Classes</div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-value"><?php echo $total_hours; ?>h</div>
                                <div class="stat-label">Total Hours</div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-value"><?php echo count($upcoming_events); ?></div>
                                <div class="stat-label">Upcoming Events</div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-value"><?php echo date('D'); ?></div>
                                <div class="stat-label">Today</div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Quick Actions Section -->
                    <div class="sidebar-section">
                        <h3><i class="fas fa-bolt"></i> Quick Actions</h3>
                        <div class="quick-actions">
                            <button class="action-btn" onclick="window.print()">
                                <i class="fas fa-print"></i>
                                <span>Print Schedule</span>
                            </button>
                            <button class="action-btn secondary" onclick="downloadSchedule()">
                                <i class="fas fa-download"></i>
                                <span>Download</span>
                            </button>
                            <button class="action-btn secondary" onclick="shareSchedule()">
                                <i class="fas fa-share-alt"></i>
                                <span>Share</span>
                            </button>
                            <a href="view_notifications.php" class="action-btn">
                                <i class="fas fa-bell"></i>
                                <span>Notifications</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Floating Print Button -->
        <div class="print-btn" onclick="window.print()" title="Print Schedule">
            <i class="fas fa-print"></i>
        </div>
    </main>

    <footer>
        <div class="container">
            <p>&copy; <?php echo date('Y'); ?> School Management System. All rights reserved.</p>
            <p style="font-size: 0.9rem; margin-top: 0.5rem; opacity: 0.8;">
                <i class="fas fa-calendar-alt"></i> Schedule • Week of <?php echo date('M j', strtotime($week_start)); ?>
            </p>
        </div>
    </footer>

    <script>
        // Week navigation
        document.querySelectorAll('.week-btn').forEach(btn => {
            btn.addEventListener('click', function(e) {
                if (this.classList.contains('active')) {
                    e.preventDefault();
                }
            });
        });

        // Highlight today's card
        document.addEventListener('DOMContentLoaded', function() {
            const todayCard = document.querySelector('.day-card.today');
            if (todayCard) {
                todayCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        });

        // Download schedule as PDF/Image
        function downloadSchedule() {
            showToast('Preparing schedule for download...', 'info');
            // In a real application, this would generate a PDF or image
            setTimeout(() => {
                showToast('Schedule downloaded successfully!', 'success');
            }, 1500);
        }

        // Share schedule
        function shareSchedule() {
            if (navigator.share) {
                navigator.share({
                    title: 'My School Schedule',
                    text: 'Check out my school schedule for this week',
                    url: window.location.href
                })
                .then(() => showToast('Schedule shared successfully!', 'success'))
                .catch(error => showToast('Error sharing schedule', 'danger'));
            } else {
                // Fallback for browsers that don't support Web Share API
                navigator.clipboard.writeText(window.location.href)
                    .then(() => showToast('Link copied to clipboard!', 'success'))
                    .catch(() => showToast('Failed to copy link', 'danger'));
            }
        }

        // Toast notification function
        function showToast(message, type) {
            // Remove existing toasts
            const existingToasts = document.querySelectorAll('.custom-toast');
            existingToasts.forEach(toast => toast.remove());

            const toast = document.createElement('div');
            toast.className = `custom-toast toast-${type}`;
            toast.innerHTML = `
                <i class="fas fa-${type === 'success' ? 'check-circle' : 'info-circle'}"></i>
                <span>${message}</span>
            `;
            
            // Add styles
            toast.style.cssText = `
                position: fixed;
                bottom: 20px;
                left: 50%;
                transform: translateX(-50%);
                background: ${type === 'success' ? '#2ecc71' : 
                            type === 'info' ? '#3498db' : 
                            type === 'warning' ? '#f39c12' : '#e74c3c'};
                color: white;
                padding: 12px 24px;
                border-radius: 8px;
                display: flex;
                align-items: center;
                gap: 10px;
                box-shadow: 0 5px 15px rgba(0,0,0,0.2);
                z-index: 1000;
                animation: slideUp 0.3s ease;
                max-width: 90%;
            `;
            
            document.body.appendChild(toast);
            
            // Remove toast after 3 seconds
            setTimeout(() => {
                toast.style.animation = 'slideDown 0.3s ease';
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        }

        // Add CSS animations for toast
        const style = document.createElement('style');
        style.textContent = `
            @keyframes slideUp {
                from { transform: translateX(-50%) translateY(100%); opacity: 0; }
                to { transform: translateX(-50%) translateY(0); opacity: 1; }
            }
            @keyframes slideDown {
                from { transform: translateX(-50%) translateY(0); opacity: 1; }
                to { transform: translateX(-50%) translateY(100%); opacity: 0; }
            }
        `;
        document.head.appendChild(style);

        // Auto-refresh every 5 minutes to check for schedule updates
        setInterval(() => {
            // In a real app, this would check for schedule updates
            console.log('Checking for schedule updates...');
        }, 300000); // 5 minutes
    </script>
</body>
</html>