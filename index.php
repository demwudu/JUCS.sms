<?php
// index.php - Main Landing Page & Portal Gateway
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirect logged-in users directly to their dashboard
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>School Management System | Portal Gateway</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f4f7f6; color: #333; line-height: 1.6; }
        
        /* Navigation Bar */
        .navbar { background: #003366; color: white; padding: 15px 40px; display: flex; justify-content: space-between; align-items: center; }
        .navbar .logo { font-size: 1.4rem; font-weight: bold; tracking: 0.5px; }
        .navbar a { color: white; text-decoration: none; padding: 8px 16px; border-radius: 4px; font-weight: 600; font-size: 0.95rem; }
        .navbar a.btn-login { background: #0066cc; transition: background 0.2s; }
        .navbar a.btn-login:hover { background: #0052a3; }

        /* Hero Banner */
        .hero { background: linear-gradient(135deg, #003366 0%, #0066cc 100%); color: white; padding: 80px 20px; text-align: center; }
        .hero h1 { font-size: 2.8rem; margin-bottom: 15px; }
        .hero p { font-size: 1.2rem; max-width: 700px; margin: 0 auto 30px; opacity: 0.9; }
        .hero .cta-btn { background: #28a745; color: white; padding: 12px 30px; font-size: 1.1rem; border-radius: 5px; text-decoration: none; font-weight: bold; display: inline-block; }
        .hero .cta-btn:hover { background: #218838; }

        /* Main Container */
        .container { max-width: 1100px; margin: 40px auto; padding: 0 20px; }

        /* Quick Feature Grid */
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 25px; margin-top: 20px; }
        .card { background: white; border-radius: 8px; padding: 25px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); text-align: center; border-top: 4px solid #0066cc; }
        .card h3 { color: #003366; margin-bottom: 10px; font-size: 1.25rem; }
        .card p { font-size: 0.95rem; color: #666; }

        /* Role Access Highlights */
        .roles-section { background: white; padding: 30px; border-radius: 8px; margin-top: 40px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); }
        .roles-section h2 { color: #003366; margin-bottom: 15px; text-align: center; }
        .roles-list { display: flex; flex-wrap: wrap; gap: 10px; justify-content: center; margin-top: 15px; }
        .role-pill { background: #eef4fb; color: #0052a3; padding: 6px 14px; border-radius: 20px; font-size: 0.88rem; font-weight: 600; }

        /* Footer */
        footer { text-align: center; padding: 25px; background: #222; color: #aaa; font-size: 0.9rem; margin-top: 60px; }
    </style>
</head>
<body>

    <!-- Top Navigation -->
    <nav class="navbar">
        <div class="logo">Academia School System</div>
        <div>
            <a href="login.php" class="btn-login">Portal Sign In</a>
        </div>
    </nav>

    <!-- Hero Section -->
    <header class="hero">
        <h1>Unified Academic & Administrative Portal</h1>
        <p>A central management hub for tracking student rosters, academic performance, fee ledgers, transcripts, and institution records.</p>
        <a href="login.php" class="cta-btn">Access Account</a>
    </header>

    <!-- Content Area -->
    <div class="container">
        
        <!-- Platform Highlights -->
        <div class="grid">
            <div class="card">
                <h3>Academic Marks</h3>
                <p>Record, manage, and verify continuous assessment evaluations and exam grades for all classes.</p>
            </div>
            <div class="card">
                <h3>Class Rosters</h3>
                <p>Access structured class student directories, track enrollment statuses, and print roster sheets.</p>
            </div>
            <div class="card">
                <h3>Financial Ledgers</h3>
                <p>Track student tuition records, log payment receipts, and evaluate fee balances in real time.</p>
            </div>
            <div class="card">
                <h3>Official Transcripts</h3>
                <p>Generate cumulative GPA reports, academic summaries, and official transcript documentation.</p>
            </div>
        </div>

        <!-- Role Scope Overview -->
        <div class="roles-section">
            <h2>Authorized Portal Access</h2>
            <p style="text-align: center; color: #666; max-width: 650px; margin: 0 auto;">
                The platform controls system features using role-based permissions to ensure data security and integrity.
            </p>
            <div class="roles-list">
                <span class="role-pill">Super Admin</span>
                <span class="role-pill">Admin</span>
                <span class="role-pill">School Principal</span>
                <span class="role-pill">Vice Principal</span>
                <span class="role-pill">Unit Leaders</span>
                <span class="role-pill">Department Heads</span>
                <span class="role-pill">Homeroom Teachers</span>
                <span class="role-pill">Teachers</span>
                <span class="role-pill">Record Office</span>
            </div>
        </div>

    </div>

    <!-- Footer -->
    <footer>
        <p>&copy; <?= date('Y') ?> Academia Management System. All rights reserved.</p>
    </footer>

</body>
</html>