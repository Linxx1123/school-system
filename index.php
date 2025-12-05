<?php
// index.php - Home page
session_start();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>School Management System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="auth.css">
</head>
<body>
    <header>
        <div class="container header-container">
            <div class="logo">
                <i class="fas fa-graduation-cap"></i>
                <span>School Management System</span>
            </div>
            <nav class="nav-links">
                <a href="login.php">
                    <i class="fas fa-sign-in-alt"></i> Login
                </a>
                <a href="register.php">
                    <i class="fas fa-user-plus"></i> Register
                </a>
                <?php if (isset($_SESSION['user_id'])): ?>
                    <a href="login.php">
                        <i class="fas fa-home"></i> Dashboard
                    </a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <main>
        <div class="container" style="text-align: center; padding: 4rem 0;">
            <h1 style="font-size: 3rem; margin-bottom: 1rem; color: var(--dark-color);">
                <i class="fas fa-graduation-cap"></i> Welcome to Our School
            </h1>
            <p style="font-size: 1.2rem; margin-bottom: 2rem; max-width: 800px; margin-left: auto; margin-right: auto;">
                A comprehensive school management system for students, teachers, and administrators.
                Manage classes, track scores, and streamline school operations efficiently.
            </p>
            
            <div style="display: flex; justify-content: center; gap: 20px; margin-bottom: 3rem; flex-wrap: wrap;">
                <div class="card" style="width: 250px;">
                    <div class="card-icon">
                        <i class="fas fa-user-graduate"></i>
                    </div>
                    <h3>For Students</h3>
                    <p>View scores, track progress, and manage your profile</p>
                </div>
                
                <div class="card" style="width: 250px;">
                    <div class="card-icon">
                        <i class="fas fa-chalkboard-teacher"></i>
                    </div>
                    <h3>For Teachers</h3>
                    <p>Manage classes, enter scores, and track student performance</p>
                </div>
                
                <div class="card" style="width: 250px;">
                    <div class="card-icon">
                        <i class="fas fa-user-shield"></i>
                    </div>
                    <h3>For Admins</h3>
                    <p>Full system control, user management, and analytics</p>
                </div>
            </div>
            
            <div style="margin-top: 2rem;">
                <?php if (!isset($_SESSION['user_id'])): ?>
                    <a href="login.php" class="btn btn-primary" style="padding: 15px 30px; font-size: 1.1rem;">
                        <i class="fas fa-sign-in-alt"></i> Get Started - Login Now
                    </a>
                <?php else: ?>
                    <a href="login.php" class="btn btn-success" style="padding: 15px 30px; font-size: 1.1rem;">
                        <i class="fas fa-home"></i> Go to Dashboard
                    </a>
                <?php endif; ?>
                
                <div style="margin-top: 2rem;">
                    <p>Need to setup the database?</p>
                    <a href="system_under_development.php" class="btn btn-secondary">
                        <i class="fas fa-database"></i> Run Setup Script
                    </a>
                </div>
            </div>
        </div>
    </main>

    <footer>
        <div class="container">
            <p>&copy; <?php echo date('Y'); ?> School Management System. All rights reserved.</p>
            <div style="margin-top: 1rem;">
                <a href="login.php" style="color: white; margin: 0 10px;">Login</a> |
                <a href="register.php" style="color: white; margin: 0 10px;">Register</a> |
                <a href="login.php" style="color: white; margin: 0 10px;">Dashboard</a>
            </div>
        </div>
    </footer>
</body>
</html>