<?php
// under_development.php
session_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Under Development - School Management System</title>
    <style>
        /* Base Styles */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            line-height: 1.6;
            color: #333;
            background: linear-gradient(135deg, #3027b0ff 0%, #3c3ab7ff 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .container {
            max-width: 1200px;
            width: 100%;
            margin: 0 auto;
        }

        /* Main Card */
        .main-card {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            padding: 3rem;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            text-align: center;
            backdrop-filter: blur(10px);
            animation: fadeIn 1s ease-out;
            position: relative;
            overflow: hidden;
        }

        /* Header */
        .header {
            margin-bottom: 3rem;
        }

        .logo {
            font-size: 3.5rem;
            color: #667eea;
            margin-bottom: 1rem;
            animation: bounce 2s infinite;
        }

        .title {
            font-size: 2.5rem;
            color: #333;
            margin-bottom: 0.5rem;
            background: linear-gradient(135deg, #506decff, #33349eff);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .subtitle {
            font-size: 1.2rem;
            color: #666;
            max-width: 600px;
            margin: 0 auto;
            line-height: 1.8;
        }

        /* Progress Container */
        .progress-container {
            margin: 3rem 0;
            text-align: left;
        }

        .progress-label {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.5rem;
            color: #555;
            font-weight: 500;
        }

        .progress-bar {
            height: 12px;
            background: #e0e0e0;
            border-radius: 10px;
            overflow: hidden;
            position: relative;
        }

        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #667eea, #764ba2);
            border-radius: 10px;
            width: 75%;
            animation: progressAnimation 2s ease-in-out;
            position: relative;
        }

        .progress-fill::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(90deg, 
                transparent, 
                rgba(255, 255, 255, 0.4), 
                transparent);
            animation: shimmer 2s infinite;
        }

        /* Features Grid */
        .features-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 2rem;
            margin: 3rem 0;
        }

        .feature-card {
            background: white;
            padding: 2rem;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .feature-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15);
        }

        .feature-icon {
            font-size: 2.5rem;
            color: #667eea;
            margin-bottom: 1rem;
            display: inline-block;
            animation: float 3s ease-in-out infinite;
        }

        .feature-title {
            font-size: 1.3rem;
            color: #333;
            margin-bottom: 1rem;
            font-weight: 600;
        }

        .feature-description {
            color: #666;
            font-size: 0.95rem;
            line-height: 1.6;
        }

        /* Coming Soon Badge */
        .coming-soon {
            position: absolute;
            top: 15px;
            right: -30px;
            background: linear-gradient(135deg, #ff416c, #ff4b2b);
            color: white;
            padding: 5px 40px;
            transform: rotate(45deg);
            font-size: 0.8rem;
            font-weight: 600;
            animation: badgePulse 2s infinite;
        }

        /* Animation Container */
        .animation-container {
            margin: 3rem 0;
            position: relative;
            height: 200px;
            overflow: hidden;
        }

        .developer {
            position: absolute;
            bottom: 0;
            left: 50%;
            transform: translateX(-50%);
            width: 120px;
            height: 120px;
            animation: developerWork 4s infinite;
        }

        .computer {
            position: absolute;
            bottom: 40px;
            left: 50%;
            transform: translateX(-50%);
            width: 160px;
            height: 90px;
            background: #333;
            border-radius: 10px;
            animation: screenGlow 2s infinite alternate;
        }

        .screen {
            position: absolute;
            top: 5px;
            left: 5px;
            right: 5px;
            bottom: 5px;
            background: #222;
            border-radius: 5px;
            overflow: hidden;
        }

        .code-line {
            position: absolute;
            left: 10px;
            right: 10px;
            height: 3px;
            background: #00ff88;
            border-radius: 2px;
            animation: codeFlow 3s infinite;
        }

        .code-line:nth-child(1) { top: 15px; animation-delay: 0s; }
        .code-line:nth-child(2) { top: 25px; animation-delay: 0.3s; }
        .code-line:nth-child(3) { top: 35px; animation-delay: 0.6s; }
        .code-line:nth-child(4) { top: 45px; animation-delay: 0.9s; }
        .code-line:nth-child(5) { top: 55px; animation-delay: 1.2s; }

        /* Countdown Timer */
        .countdown-container {
            background: linear-gradient(135deg, #667eea, #764ba2);
            padding: 2rem;
            border-radius: 15px;
            margin: 3rem 0;
            color: white;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
        }

        .countdown-title {
            font-size: 1.5rem;
            margin-bottom: 1.5rem;
        }

        .countdown {
            display: flex;
            justify-content: center;
            gap: 1rem;
        }

        .countdown-item {
            text-align: center;
            min-width: 80px;
        }

        .countdown-number {
            font-size: 2.5rem;
            font-weight: bold;
            background: rgba(255, 255, 255, 0.1);
            padding: 1rem;
            border-radius: 10px;
            margin-bottom: 0.5rem;
            display: block;
            animation: countdownPulse 1s infinite;
        }

        .countdown-label {
            font-size: 0.9rem;
            opacity: 0.9;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 1rem;
            justify-content: center;
            margin: 3rem 0;
            flex-wrap: wrap;
        }

        .btn {
            padding: 1rem 2rem;
            border: none;
            border-radius: 50px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            min-width: 200px;
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }

        .btn-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 30px rgba(102, 126, 234, 0.4);
        }

        .btn-secondary {
            background: white;
            color: #667eea;
            border: 2px solid #667eea;
        }

        .btn-secondary:hover {
            background: #f8f9fa;
            transform: translateY(-3px);
        }

        /* Contact Info */
        .contact-info {
            margin-top: 3rem;
            padding-top: 2rem;
            border-top: 1px solid #e0e0e0;
            color: #666;
        }

        .contact-title {
            font-size: 1.2rem;
            margin-bottom: 1rem;
            color: #333;
        }

        .contact-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-top: 1.5rem;
        }

        .contact-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1rem;
            background: #f8f9fa;
            border-radius: 10px;
            transition: transform 0.3s ease;
        }

        .contact-item:hover {
            transform: translateX(5px);
            background: #f0f2ff;
        }

        .contact-icon {
            font-size: 1.5rem;
            color: #667eea;
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: white;
            border-radius: 50%;
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.1);
        }

        /* Footer */
        .footer {
            margin-top: 3rem;
            padding-top: 2rem;
            border-top: 1px solid #e0e0e0;
            color: #999;
            font-size: 0.9rem;
        }

        /* Animations */
        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes bounce {
            0%, 100% {
                transform: translateY(0);
            }
            50% {
                transform: translateY(-20px);
            }
        }

        @keyframes progressAnimation {
            0% {
                width: 0;
            }
            100% {
                width: 75%;
            }
        }

        @keyframes shimmer {
            0% {
                transform: translateX(-100%);
            }
            100% {
                transform: translateX(100%);
            }
        }

        @keyframes float {
            0%, 100% {
                transform: translateY(0);
            }
            50% {
                transform: translateY(-10px);
            }
        }

        @keyframes badgePulse {
            0%, 100% {
                opacity: 1;
            }
            50% {
                opacity: 0.7;
            }
        }

        @keyframes developerWork {
            0%, 100% {
                transform: translateX(-50%) scale(1);
            }
            50% {
                transform: translateX(-50%) scale(1.05);
            }
        }

        @keyframes screenGlow {
            0% {
                box-shadow: 0 0 20px rgba(102, 126, 234, 0.5);
            }
            100% {
                box-shadow: 0 0 40px rgba(102, 126, 234, 0.8);
            }
        }

        @keyframes codeFlow {
            0% {
                transform: translateX(-100%);
                opacity: 0;
            }
            10%, 90% {
                opacity: 1;
            }
            100% {
                transform: translateX(100%);
                opacity: 0;
            }
        }

        @keyframes countdownPulse {
            0%, 100% {
                transform: scale(1);
            }
            50% {
                transform: scale(1.05);
            }
        }

        @keyframes pulse {
            0%, 100% {
                opacity: 1;
            }
            50% {
                opacity: 0.7;
            }
        }

        /* Responsive Design */
        @media (max-width: 1024px) {
            .main-card {
                padding: 2rem;
            }
            
            .title {
                font-size: 2rem;
            }
            
            .features-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .countdown {
                flex-wrap: wrap;
            }
        }

        @media (max-width: 768px) {
            body {
                padding: 10px;
            }
            
            .main-card {
                padding: 1.5rem;
                border-radius: 15px;
            }
            
            .logo {
                font-size: 2.5rem;
            }
            
            .title {
                font-size: 1.8rem;
            }
            
            .subtitle {
                font-size: 1rem;
            }
            
            .features-grid {
                grid-template-columns: 1fr;
                gap: 1rem;
            }
            
            .feature-card {
                padding: 1.5rem;
            }
            
            .action-buttons {
                flex-direction: column;
                align-items: center;
            }
            
            .btn {
                width: 100%;
                max-width: 300px;
            }
            
            .countdown {
                gap: 0.5rem;
            }
            
            .countdown-item {
                min-width: 60px;
            }
            
            .countdown-number {
                font-size: 2rem;
                padding: 0.75rem;
            }
            
            .animation-container {
                height: 150px;
            }
            
            .developer {
                width: 100px;
                height: 100px;
            }
            
            .computer {
                width: 120px;
                height: 70px;
            }
        }

        @media (max-width: 480px) {
            .main-card {
                padding: 1rem;
            }
            
            .logo {
                font-size: 2rem;
            }
            
            .title {
                font-size: 1.5rem;
            }
            
            .subtitle {
                font-size: 0.9rem;
                padding: 0 1rem;
            }
            
            .feature-card {
                padding: 1rem;
            }
            
            .feature-title {
                font-size: 1.1rem;
            }
            
            .feature-description {
                font-size: 0.85rem;
            }
            
            .countdown-number {
                font-size: 1.5rem;
                padding: 0.5rem;
            }
            
            .countdown-label {
                font-size: 0.75rem;
            }
            
            .contact-grid {
                grid-template-columns: 1fr;
            }
            
            .btn {
                padding: 0.75rem 1.5rem;
                font-size: 0.9rem;
            }
        }

        /* Dark Mode Support */
        @media (prefers-color-scheme: dark) {
            .main-card {
                background: rgba(30, 30, 40, 0.95);
                color: #e0e0e0;
            }
            
            .title {
                color: #e0e0e0;
            }
            
            .subtitle {
                color: #b0b0b0;
            }
            
            .feature-card {
                background: #2a2a3a;
                color: #e0e0e0;
            }
            
            .feature-title {
                color: #e0e0e0;
            }
            
            .feature-description {
                color: #b0b0b0;
            }
            
            .btn-secondary {
                background: #2a2a3a;
                color: #667eea;
                border-color: #667eea;
            }
            
            .contact-item {
                background: #2a2a3a;
                color: #e0e0e0;
            }
            
            .contact-item:hover {
                background: #333344;
            }
            
            .contact-icon {
                background: #2a2a3a;
            }
            
            .footer {
                color: #888;
                border-color: #444;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="main-card">
            <!-- Header -->
            <div class="header">
                <div class="logo">🚀</div>
                <h1 class="title">Under Development</h1>
                <p class="subtitle">
                    We're working hard to bring you an amazing experience. This feature is currently 
                    in development and will be available soon. Thank you for your patience!
                </p>
            </div>

            <!-- Progress -->
            <div class="progress-container">
                <div class="progress-label">
                    <span>Development Progress</span>
                    <span>75%</span>
                </div>
                <div class="progress-bar">
                    <div class="progress-fill"></div>
                </div>
            </div>

            <!-- Animation -->
            <!-- <div class="animation-container">
                <div class="computer">
                    <div class="screen">
                        <div class="code-line"></div>
                        <div class="code-line"></div>
                        <div class="code-line"></div>
                        <div class="code-line"></div>
                        <div class="code-line"></div>
                    </div>
                </div>
                <div class="developer">👨‍💻</div>
            </div> -->

            <!-- Features Grid -->
            <!-- <div class="features-grid">
                <div class="feature-card">
                    <div class="coming-soon">COMING SOON</div>
                    <div class="feature-icon">📊</div>
                    <h3 class="feature-title">Advanced Analytics</h3>
                    <p class="feature-description">
                        Detailed performance reports, trend analysis, and predictive insights 
                        for better academic planning.
                    </p>
                </div> -->

                <!-- <div class="feature-card">
                    <div class="coming-soon">COMING SOON</div>
                    <div class="feature-icon">🤖</div>
                    <h3 class="feature-title">AI Assistance</h3>
                    <p class="feature-description">
                        Intelligent tutoring system, automated grading, and personalized 
                        learning recommendations.
                    </p>
                </div>

                <div class="feature-card">
                    <div class="coming-soon">COMING SOON</div>
                    <div class="feature-icon">📱</div>
                    <h3 class="feature-title">Mobile App</h3>
                    <p class="feature-description">
                        Full-featured mobile application with push notifications, 
                        offline access, and seamless sync.
                    </p>
                </div>
            </div> -->

            <!-- Countdown Timer -->
            <div class="countdown-container">
                <h2 class="countdown-title">Estimated Launch Date</h2>
                <div class="countdown">
                    <div class="countdown-item">
                        <span class="countdown-number" id="days">30</span>
                        <span class="countdown-label">Days</span>
                    </div>
                    <div class="countdown-item">
                        <span class="countdown-number" id="hours">12</span>
                        <span class="countdown-label">Hours</span>
                    </div>
                    <div class="countdown-item">
                        <span class="countdown-number" id="minutes">45</span>
                        <span class="countdown-label">Minutes</span>
                    </div>
                    <div class="countdown-item">
                        <span class="countdown-number" id="seconds">30</span>
                        <span class="countdown-label">Seconds</span>
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="action-buttons">
                <a href="login.php" class="btn btn-primary">
                    <span>🏠</span> Back to login
                </a>
                <a href="javascript:void(0)" onclick="showSubscribe()" class="btn btn-secondary">
                    <span>🔔</span> Notify Me
                </a>
            </div>

            <!-- Contact Information -->
            <div class="contact-info">
                <h3 class="contact-title">Need Help?</h3>
                <div class="contact-grid">
                    <div class="contact-item">
                        <div class="contact-icon">📧</div>
                        <div>
                            <strong>Email</strong>
                            <div>support@schoolsystem.com</div>
                        </div>
                    </div>
                    <div class="contact-item">
                        <div class="contact-icon">📞</div>
                        <div>
                            <strong>Phone</strong>
                            <div>+233 (555) 123-4567</div>
                        </div>
                    </div>
                    <!-- <div class="contact-item">
                        <div class="contact-icon">💬</div>
                        <div>
                            <strong>Live Chat</strong>
                            <div>Available 9 AM - 6 PM</div>
                        </div>
                    </div> -->
                </div>
            </div>

            <!-- Footer -->
            <div class="footer">
                <p>&copy; <?php echo date('Y'); ?> School Management System. All rights reserved.</p>
                <p>This page is under active development. Features and timelines are subject to change.</p>
            </div>
        </div>
    </div>

    <script>
        // Countdown Timer
        function updateCountdown() {
            // Set launch date (30 days from now)
            const launchDate = new Date();
            launchDate.setDate(launchDate.getDate() + 30);
            launchDate.setHours(12, 0, 0, 0);
            
            const now = new Date();
            const diff = launchDate - now;
            
            if (diff > 0) {
                const days = Math.floor(diff / (1000 * 60 * 60 * 24));
                const hours = Math.floor((diff % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
                const minutes = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60));
                const seconds = Math.floor((diff % (1000 * 60)) / 1000);
                
                document.getElementById('days').textContent = days.toString().padStart(2, '0');
                document.getElementById('hours').textContent = hours.toString().padStart(2, '0');
                document.getElementById('minutes').textContent = minutes.toString().padStart(2, '0');
                document.getElementById('seconds').textContent = seconds.toString().padStart(2, '0');
            } else {
                // Launch time reached
                document.querySelector('.countdown').innerHTML = 
                    '<div style="font-size: 1.5rem; font-weight: bold; color: #00ff88;">🎉 LAUNCHED! 🎉</div>';
            }
        }
        
        // Update countdown every second
        setInterval(updateCountdown, 1000);
        updateCountdown(); // Initial call
        
        // Subscribe notification
        function showSubscribe() {
            const email = prompt("Enter your email to get notified when this feature launches:");
            if (email && email.includes('@')) {
                alert(`Thank you! We'll notify you at ${email} when this feature is ready.`);
                
                // Add animation to button
                const btn = document.querySelector('.btn-secondary');
                btn.innerHTML = '<span>✅</span> Subscribed!';
                btn.style.background = 'linear-gradient(135deg, #00b09b, #96c93d)';
                btn.style.border = 'none';
                btn.style.color = 'white';
                btn.disabled = true;
                
                setTimeout(() => {
                    btn.innerHTML = '<span>🔔</span> Notify Me';
                    btn.style.background = '';
                    btn.style.border = '';
                    btn.style.color = '';
                    btn.disabled = false;
                }, 3000);
            } else if (email !== null) {
                alert('Please enter a valid email address.');
            }
        }
        
        // Progress bar animation on scroll
        let progressAnimated = false;
        
        function animateOnScroll() {
            const progressBar = document.querySelector('.progress-fill');
            const rect = progressBar.getBoundingClientRect();
            
            if (!progressAnimated && rect.top < window.innerHeight * 0.8) {
                progressBar.style.animation = 'progressAnimation 2s ease-in-out';
                progressAnimated = true;
            }
        }
        
        window.addEventListener('scroll', animateOnScroll);
        animateOnScroll(); // Check on load
        
        // Feature cards hover effects enhancement
        document.querySelectorAll('.feature-card').forEach(card => {
            card.addEventListener('mouseenter', function() {
                this.style.transform = 'translateY(-10px) scale(1.02)';
            });
            
            card.addEventListener('mouseleave', function() {
                this.style.transform = 'translateY(0) scale(1)';
            });
        });
        
        // Developer animation enhancement
        const developer = document.querySelector('.developer');
        setInterval(() => {
            developer.style.animation = 'developerWork 0.5s ease-in-out';
            setTimeout(() => {
                developer.style.animation = 'developerWork 4s infinite';
            }, 500);
        }, 8000);
        
        // Page load animation
        document.addEventListener('DOMContentLoaded', function() {
            document.body.style.opacity = '0';
            document.body.style.transition = 'opacity 1s ease-in';
            
            setTimeout(() => {
                document.body.style.opacity = '1';
            }, 100);
            
            // Add typing effect to title
            const title = document.querySelector('.title');
            const originalText = title.textContent;
            title.textContent = '';
            
            let i = 0;
            function typeWriter() {
                if (i < originalText.length) {
                    title.textContent += originalText.charAt(i);
                    i++;
                    setTimeout(typeWriter, 50);
                }
            }
            
            setTimeout(typeWriter, 500);
        });
    </script>
</body>
</html>