<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
$is_logged_in = !empty($_SESSION['user_id']) || !empty($_SESSION['user']['id']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>JUCS Management System | Home</title>
    <style>
        :root {
            --bg: #f8fafc;
            --surface: #ffffff;
            --surface-alt: #f1f5f9;
            --text: #0f172a;
            --muted: #475569;
            --border: #e2e8f0;
            --primary: #0d6efd;
            --primary-dark: #0b5ed7;
            --accent: #15803d;
            --radius: 10px;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.6;
        }

        /* Header & Navigation */
        header {
            background: var(--surface);
            border-bottom: 1px solid var(--border);
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .nav-wrap {
            max-width: 1200px;
            margin: 0 auto;
            padding: 14px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }

        .brand {
            font-size: 1.2rem;
            font-weight: 800;
            color: var(--primary);
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .nav-links {
            display: flex;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
        }

        .nav-links a {
            text-decoration: none;
            color: var(--text);
            font-weight: 600;
            font-size: 0.92rem;
        }

        .nav-links a:hover {
            color: var(--primary);
        }

        .btn {
            display: inline-block;
            padding: 10px 18px;
            border-radius: 7px;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.92rem;
            border: 1px solid transparent;
            cursor: pointer;
        }

        .btn-primary {
            background: var(--primary);
            color: #ffffff;
        }

        .btn-primary:hover {
            background: var(--primary-dark);
        }

        .btn-outline {
            background: transparent;
            color: var(--primary);
            border-color: var(--primary);
        }

        .btn-outline:hover {
            background: #eff6ff;
        }

        .btn-light {
            background: #ffffff;
            color: var(--primary);
        }

        .btn-light:hover {
            background: #f1f5f9;
        }

        .btn-hero-outline {
            background: transparent;
            color: #ffffff;
            border-color: rgba(255, 255, 255, 0.75);
        }

        .btn-hero-outline:hover {
            background: rgba(255, 255, 255, 0.12);
        }

        /* Hero Section */
        .hero {
            background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 60%, #0d6efd 100%);
            color: #ffffff;
            padding: 72px 24px;
        }

        .hero-inner {
            max-width: 1200px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 36px;
            align-items: center;
        }

        .hero h1 {
            font-size: 2.35rem;
            line-height: 1.2;
            margin-bottom: 14px;
        }

        .hero p {
            color: #e2e8f0;
            font-size: 1.05rem;
            margin-bottom: 24px;
            max-width: 560px;
        }

        .hero-actions {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }

        .quick-card {
            background: rgba(255, 255, 255, 0.98);
            color: var(--text);
            border-radius: var(--radius);
            padding: 24px;
            box-shadow: 0 12px 28px rgba(15, 23, 42, 0.25);
        }

        .quick-card h2 {
            font-size: 1.15rem;
            margin-bottom: 6px;
        }

        .quick-card p {
            color: var(--muted);
            font-size: 0.9rem;
            margin-bottom: 16px;
        }

        .quick-links {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }

        .quick-link-item {
            display: block;
            padding: 11px 12px;
            background: var(--surface-alt);
            border: 1px solid var(--border);
            border-radius: 7px;
            text-decoration: none;
            color: var(--text);
            font-weight: 600;
            font-size: 0.88rem;
        }

        .quick-link-item:hover {
            border-color: var(--primary);
            color: var(--primary);
        }

        /* Sections */
        section {
            padding: 60px 24px;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
        }

        .section-header {
            margin-bottom: 28px;
        }

        .section-header h2 {
            font-size: 1.65rem;
            margin-bottom: 6px;
        }

        .section-header p {
            color: var(--muted);
        }

        .grid-3 {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 20px;
        }

        .card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 22px;
        }

        .card h3 {
            font-size: 1.1rem;
            margin-bottom: 8px;
            color: var(--text);
        }

        .card p {
            color: var(--muted);
            font-size: 0.92rem;
            margin-bottom: 14px;
        }

        .card-link {
            color: var(--primary);
            font-weight: 600;
            font-size: 0.9rem;
            text-decoration: none;
        }

        .card-link:hover {
            text-decoration: underline;
        }

        /* Stats Strip */
        .stats-bg {
            background: var(--surface);
            border-top: 1px solid var(--border);
            border-bottom: 1px solid var(--border);
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 20px;
            text-align: center;
        }

        .stat-num {
            font-size: 1.85rem;
            font-weight: 800;
            color: var(--primary);
        }

        .stat-label {
            color: var(--muted);
            font-size: 0.9rem;
            font-weight: 600;
        }

        /* Footer */
        footer {
            background: #0f172a;
            color: #cbd5e1;
            padding: 32px 24px;
        }

        .footer-wrap {
            max-width: 1200px;
            margin: 0 auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
            font-size: 0.9rem;
        }

        @media (max-width: 640px) {
            .hero h1 {
                font-size: 1.85rem;
            }

            .quick-links {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>

<header>
    <div class="nav-wrap">
        <a href="homepage.php" class="brand">School Management System</a>
        <nav class="nav-links" aria-label="Main Navigation">
            <a href="#modules">Modules</a>
            <a href="#roles">User Portals</a>
            <a href="#announcements">Notices</a>
            <?php if ($is_logged_in): ?>
                <a href="dashboard.php" class="btn btn-primary">Go to Dashboard</a>
            <?php else: ?>
                <a href="login.php" class="btn btn-outline">Sign In</a>
                <a href="dashboard.php" class="btn btn-primary">Portal</a>
            <?php endif; ?>
        </nav>
    </div>
</header>

<section class="hero">
    <div class="hero-inner">
        <div>
            <h1>Streamlined Academic &amp; School Operations in One Place</h1>
            <p>
                Manage student records, class marklists, assessment entries, and principal or vice principal
                mark change approvals with clear role-based workflows.
            </p>
            <div class="hero-actions">
                <a href="<?= $is_logged_in ? 'dashboard.php' : 'login.php' ?>" class="btn btn-light">
                    <?= $is_logged_in ? 'Open Dashboard' : 'Sign In to System' ?>
                </a>
                <a href="marks_manager.php" class="btn btn-hero-outline">Open Marks Manager</a>
            </div>
        </div>

        <div class="quick-card">
            <h2>Quick Module Access</h2>
            <p>Jump straight into everyday academic and administrative tools.</p>
            <div class="quick-links">
                <a href="dashboard.php" class="quick-link-item">Role Dashboard</a>
                <a href="marks_manager.php" class="quick-link-item">Marks Manager</a>
                <a href="approve_mark_edit_request.php?status=pending" class="quick-link-item">Mark Approvals</a>
                <a href="marks_manager.php?tab=marklist" class="quick-link-item">Student Marklists</a>
            </div>
        </div>
    </div>
</section>

<div class="stats-bg">
    <section style="padding: 36px 24px;">
        <div class="container stats-grid">
            <div>
                <div class="stat-num">Role-Based</div>
                <div class="stat-label">Tailored Access &amp; Dashboards</div>
            </div>
            <div>
                <div class="stat-num">Bulk &amp; CSV</div>
                <div class="stat-label">Fast Score Entry &amp; Export</div>
            </div>
            <div>
                <div class="stat-num">Approval Trail</div>
                <div class="stat-label">Edit &amp; Delete Request Review</div>
            </div>
            <div>
                <div class="stat-num">Term Ready</div>
                <div class="stat-label">Session &amp; Visibility Controls</div>
            </div>
        </div>
    </section>
</div>

<section id="modules">
    <div class="container">
        <div class="section-header">
            <h2>Core System Modules</h2>
            <p>Organized tools for tracking assessments, academic sessions, and approvals.</p>
        </div>

        <div class="grid-3">
            <div class="card">
                <h3>Marks Control &amp; Entry</h3>
                <p>Enter single or bulk class scores, upload CSV mark sheets, view student totals, and export marklists.</p>
                <a href="marks_manager.php" class="card-link">Launch Marks Manager &rarr;</a>
            </div>

            <div class="card">
                <h3>Mark Edit &amp; Delete Approvals</h3>
                <p>Review teacher edit and deletion requests, verify reasons and scores, and apply approved decisions.</p>
                <a href="approve_mark_edit_request.php?status=pending" class="card-link">Open Approval Queue &rarr;</a>
            </div>

            <div class="card">
                <h3>Academic Terms &amp; Visibility</h3>
                <p>Switch active academic terms, filter by class and section, and control result publication windows.</p>
                <a href="marks_manager.php?tab=ledger" class="card-link">View Results Ledger &rarr;</a>
            </div>
        </div>
    </div>
</section>

<section id="roles" style="padding-top: 0;">
    <div class="container">
        <div class="section-header">
            <h2>Built for Every School Role</h2>
            <p>Each user sees the tools and permissions appropriate to their responsibilities.</p>
        </div>

        <div class="grid-3">
            <div class="card">
                <h3>Teachers</h3>
                <p>Record scores for assigned subjects, inspect class marklists, and submit edit or deletion requests with reasons.</p>
                <a href="marks_manager.php?tab=single" class="card-link">Enter Scores &rarr;</a>
            </div>

            <div class="card">
                <h3>Principals &amp; Vice Principals</h3>
                <p>Oversee academic progress and review pending teacher mark edit and deletion requests before changes take effect.</p>
                <a href="approve_mark_edit_request.php" class="card-link">Review Requests &rarr;</a>
            </div>

            <div class="card">
                <h3>Administrators &amp; Staff</h3>
                <p>Manage terms, classes, student records, direct mark adjustments, and result visibility schedules.</p>
                <a href="dashboard.php" class="card-link">Go to Admin View &rarr;</a>
            </div>
        </div>
    </div>
</section>

<section id="announcements" style="padding-top: 0;">
    <div class="container">
        <div class="section-header">
            <h2>Academic Notices &amp; Workflow Reminders</h2>
            <p>Key operational guidelines for the current academic session.</p>
        </div>

        <div class="grid-3">
            <div class="card">
                <h3>Score Verification</h3>
                <p>Double-check assessment max scores and student codes before saving bulk entries or importing CSV files.</p>
            </div>

            <div class="card">
                <h3>Change Request Reasons</h3>
                <p>Teachers should include a clear reason whenever requesting an edit or deletion on an already recorded mark.</p>
            </div>

            <div class="card">
                <h3>Timely Approvals</h3>
                <p>Principals and vice principals can filter Pending, Approved, or Rejected requests and add review notes.</p>
            </div>
        </div>
    </div>
</section>

<footer>
    <div class="footer-wrap">
        <div>&copy; <?= date('Y') ?> School Management System. All rights reserved.</div>
        <div style="display: flex; gap: 18px; flex-wrap: wrap;">
            <a href="dashboard.php" style="color: #cbd5e1; text-decoration: none;">Dashboard</a>
            <a href="marks_manager.php" style="color: #cbd5e1; text-decoration: none;">Marks Manager</a>
            <a href="approve_mark_edit_request.php" style="color: #cbd5e1; text-decoration: none;">Approvals</a>
        </div>
    </div>
</footer>

</body>
</html>