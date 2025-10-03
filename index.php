<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include configuration and functions
require_once 'config/db.php';
require_once 'includes/functions.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TaskMaster - Collaborative Task Management</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        :root {
            --primary-color: #5f6368;
            --secondary-color: #4285f4;
            --accent-color: #34a853;
            --light-gray: #f5f5f5;
            --dark-gray: #3c4043;
            --white: #ffffff;
            --shadow: 0 1px 2px 0 rgba(60, 64, 67, 0.3), 0 2px 6px 2px rgba(60, 64, 67, 0.15);
        }
        
        body {
            font-family: 'Roboto', sans-serif;
            color: var(--dark-gray);
            background-color: var(--white);
            line-height: 1.6;
        }
        
        .navbar {
            background-color: var(--white);
            box-shadow: var(--shadow);
            padding: 10px 0;
        }
        
        .navbar-brand {
            color: var(--secondary-color);
            font-weight: 500;
            font-size: 1.5rem;
        }
        
        .navbar-brand i {
            margin-right: 10px;
        }
        
        .hero-section {
            background: linear-gradient(135deg, #f5f7fa 0%, #e4e8eb 100%);
            padding: 80px 0;
            margin-bottom: 40px;
        }
        
        .hero-title {
            font-size: 2.8rem;
            font-weight: 300;
            color: var(--dark-gray);
            margin-bottom: 20px;
        }
        
        .hero-subtitle {
            font-size: 1.2rem;
            color: var(--primary-color);
            margin-bottom: 30px;
            max-width: 700px;
        }
        
        .btn-primary {
            background-color: var(--secondary-color);
            border-color: var(--secondary-color);
            padding: 10px 25px;
            border-radius: 4px;
            font-weight: 500;
        }
        
        .btn-primary:hover {
            background-color: #3367d6;
            border-color: #3367d6;
        }
        
        .feature-card {
            border: none;
            border-radius: 8px;
            box-shadow: var(--shadow);
            transition: transform 0.3s ease;
            height: 100%;
            padding: 25px;
        }
        
        .feature-card:hover {
            transform: translateY(-5px);
        }
        
        .feature-icon {
            font-size: 2.5rem;
            color: var(--secondary-color);
            margin-bottom: 20px;
        }
        
        .feature-title {
            font-size: 1.3rem;
            font-weight: 500;
            margin-bottom: 15px;
        }
        
        .feature-text {
            color: var(--primary-color);
        }
        
        .section-title {
            font-size: 2rem;
            font-weight: 300;
            color: var(--dark-gray);
            margin-bottom: 40px;
            text-align: center;
        }
        
        .screenshot {
            border-radius: 8px;
            box-shadow: var(--shadow);
            max-width: 100%;
            height: auto;
        }
        
        footer {
            background-color: var(--dark-gray);
            color: var(--white);
            padding: 40px 0;
            margin-top: 60px;
        }
        
        .footer-links a {
            color: var(--white);
            text-decoration: none;
            margin-right: 15px;
        }
        
        .footer-links a:hover {
            text-decoration: underline;
        }
        
        .social-icons a {
            color: var(--white);
            font-size: 1.5rem;
            margin-right: 15px;
        }
        
        .cta-section {
            background-color: var(--secondary-color);
            color: var(--white);
            padding: 60px 0;
            text-align: center;
        }
        
        .cta-title {
            font-size: 2rem;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-light sticky-top">
        <div class="container">
            <a class="navbar-brand" href="#">
                <i class="fas fa-tasks"></i>TaskMaster
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="#features">Features</a>
                    </li>
                   
                    <li class="nav-item">
                        <a class="nav-link" href="#about">About</a>
                    </li>
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <li class="nav-item">
                            <a class="nav-link" href="/task-manager/modules/dashboard/">Dashboard</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="/task-manager/modules/auth/logout.php">Logout</a>
                        </li>
                    <?php else: ?>
                        <li class="nav-item">
                            <a class="nav-link" href="/task-manager/modules/auth/login.php">Login</a>
                        </li>
                        <li class="nav-item">
                            <a class="btn btn-primary ms-2" href="/task-manager/modules/auth/register.php">Get Started</a>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <section class="hero-section">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-lg-6">
                    <h1 class="hero-title">Streamline Your Team's Productivity</h1>
                    <p class="hero-subtitle">TaskMaster is a powerful yet simple task management platform that helps teams organize, track, and complete their work efficiently.</p>
                    <a href="/task-manager/modules/auth/register.php" class="btn btn-primary">Get Started - It's Free</a>
                </div>
                
            </div>
        </div>
    </section>

    <!-- Features Section -->
    <section id="features" class="py-5">
        <div class="container">
            <h2 class="section-title">Powerful Features for Your Team</h2>
            <div class="row g-4">
                <div class="col-md-4">
                    <div class="feature-card">
                        <div class="feature-icon">
                            <i class="fas fa-users"></i>
                        </div>
                        <h3 class="feature-title">Team Collaboration</h3>
                        <p class="feature-text">Create teams, assign tasks, and collaborate seamlessly with your colleagues in real-time.</p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="feature-card">
                        <div class="feature-icon">
                            <i class="fas fa-tasks"></i>
                        </div>
                        <h3 class="feature-title">Task Management</h3>
                        <p class="feature-text">Create, assign, and track tasks with deadlines, priorities, and status updates.</p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="feature-card">
                        <div class="feature-icon">
                            <i class="fas fa-chart-line"></i>
                        </div>
                        <h3 class="feature-title">Performance Tracking</h3>
                        <p class="feature-text">Monitor team performance with our Task Performance Score (TPS) system.</p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="feature-card">
                        <div class="feature-icon">
                            <i class="fas fa-calendar-alt"></i>
                        </div>
                        <h3 class="feature-title">Project Planning</h3>
                        <p class="feature-text">Organize tasks into projects with timelines and password protection.</p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="feature-card">
                        <div class="feature-icon">
                            <i class="fas fa-bell"></i>
                        </div>
                        <h3 class="feature-title">Smart Notifications</h3>
                        <p class="feature-text">Get notified about task assignments, deadlines, and updates.</p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="feature-card">
                        <div class="feature-icon">
                            <i class="fas fa-chart-pie"></i>
                        </div>
                        <h3 class="feature-title">Detailed Reports</h3>
                        <p class="feature-text">Generate visual reports to analyze team productivity and task completion.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    

    <!-- About Section -->
    <section id="about" class="py-5">
        <div class="container">
            <h2 class="section-title">About TaskMaster</h2>
            <div class="row">
                <div class="col-lg-8 mx-auto text-center">
                    <p>TaskMaster is a comprehensive web-based Task Manager application designed to enhance collaboration, productivity, and task visibility within teams. The system facilitates seamless project management by allowing team managers to assign, schedule, and monitor tasks across various projects.</p>
                    
                </div>
            </div>
        </div>
    </section>

    <!-- CTA Section -->
    <section class="cta-section">
        <div class="container">
            <h2 class="cta-title">Ready to Boost Your Team's Productivity?</h2>
            <a href="/task-manager/modules/auth/register.php" class="btn btn-light btn-lg">Sign Up Now</a>
        </div>
    </section>

    <!-- Footer -->
    <footer>
        <div class="container">
            <div class="row">
                <div class="col-md-6">
                    <h5><i class="fas fa-tasks"></i> TaskMaster</h5>
                    <p>A robust web-based platform designed to simplify task organization, collaboration, and tracking for teams of any size.</p>
                    <div class="social-icons">
                        <a href="#"><i class="fab fa-facebook"></i></a>
                        <a href="#"><i class="fab fa-twitter"></i></a>
                    </div>
                </div>
                <div class="col-md-3">
                    <h5>Quick Links</h5>
                    <div class="footer-links">
                        <a href="#features">Features</a><br>
                        <a href="#about">About</a><br>
                        <a href="/task-manager/modules/auth/login.php">Login</a>
                    </div>
                </div>
                <div class="col-md-3">
                    <h5>Team</h5>
                    <p>Devdath S Nair<br>
                    John Sijo Karakunnel<br>
                    Allan Sherin<br>
                    Sanrose Thomas</p>
                </div>
            </div>
            <hr>
            <div class="text-center">
                <p>&copy; <?php echo date('Y'); ?> TaskMaster. All rights reserved.</p>
            </div>
        </div>
    </footer>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Custom JS -->
    <script src="assets/js/main.js"></script>
</body>
</html>