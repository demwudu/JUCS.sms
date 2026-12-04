<?php
// dashboard.php - Dynamic Multi-Role Dashboard
require_once 'config/db.php';
require_once 'includes/auth.php';

// Authenticate user session
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header("Location: login.php");
    exit();
}

$user_id   = $_SESSION['user_id'];
$role      = $_SESSION['role'];
$username  = $_SESSION['username'];

// Helper to check permissions within the layout
function has_role(array $allowed_roles) {
    global $role;
    return in_array($role, $allowed_roles, true);
}

// Fetch active term info
$term_stmt = $pdo->query("SELECT * FROM academic_terms WHERE is_current = 1 LIMIT 1");
$active_term = $term_stmt->fetch() ?: ['year_code' => 'N/A', 'semester_code' => 'N/A'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>School Management System - Dashboard</title>
    <style>
        :root {
            --primary: #2c3e50;
            --secondary: #3498db;
            --accent: #1abc9c;
            --danger: #e74c3c;
            --warning: #f39c12;
            --light: #ecf0f1;
            --dark: #2c3e50;
            --sidebar-width: 250px;
        }

        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { display: flex; background: #f8f9fa; min-height: 100vh; }

        /* Sidebar Navigation */
        .sidebar { width: var(--sidebar-width); background: var(--primary); color: white; padding: 20px 0; flex-shrink: 0; }
        .sidebar-brand { padding: 0 20px 20px; font-size: 1.2rem; font-weight: bold; border-bottom: 1px solid rgba(255,255,255,0.1); }
        .sidebar-menu { list-style: none; margin-top: 20px; }
        .sidebar-menu li a { display: block; padding: 12px 20px; color: #bdc3c7; text-decoration: none; transition: 0.2s; }
        .sidebar-menu li a:hover, .sidebar-menu li a.active { background: rgba(255,255,255,0.1); color: white; border-left: 4px solid var(--secondary); }

        /* Main Content Container */
        .main-content { flex-grow: 1; padding: 30px; overflow-y: auto; }

        /* Header Bar */
        .top-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; background: white; padding: 15px 25px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); }
        .user-badge { display: inline-block; padding: 4px 12px; background: var(--secondary); color: white; border-radius: 20px; font-size: 0.85rem; font-weight: 600; text-transform: uppercase; }

        /* Grid & Cards System */
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px; margin-bottom: 30px; }
        .stat-card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); border-top: 4px solid var(--secondary); }
        .stat-card.warning { border-top-color: var(--warning); }
        .stat-card.accent { border-top-color: var(--accent); }
        .stat-card.danger { border-top-color: var(--danger); }
        .stat-card h4 { color: #7f8c8d; font-size: 0.9rem; text-transform: uppercase; margin-bottom: 10px; }
        .stat-card .value { font-size: 1.8rem; font-weight: bold; color: var(--dark); }

        .dashboard-section { background: white; border-radius: 8px; padding: 20px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); margin-bottom: 25px; }
        .dashboard-section h3 { margin-bottom: 15px; color: var(--dark); font-size: 1.1rem; border-bottom: 2px solid #f1f1f1; padding-bottom: 10px; }

        /* Action Buttons */
        .btn-group { display: flex; gap: 10px; flex-wrap: wrap; }
        .btn { padding: 10px 18px; border-radius: 5px; text-decoration: none; color: white; font-weight: 600; font-size: 0.9rem; border: none; cursor: pointer; display: inline-block; }
        .btn-primary { background: var(--secondary); }
        .btn-success { background: var(--accent); }
        .btn-warning { background: var(--warning); }
        .btn-danger { background: var(--danger); }
        .btn:hover { opacity: 0.9; }

        /* General Tables */
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #eee; }
        th { background-color: #f8f9fa; color: #555; }
    </style>
</head>
<body>

    <!-- Sidebar Navigation Menu -->
    <aside class="sidebar">
        <div class="sidebar-brand">SMS Portal</div>
        <ul class="sidebar-menu">
            <li><a href="dashboard.php" class="active">Dashboard</a></li>

            <?php if (has_role(['super_admin', 'admin'])): ?>
                <li><a href="users_manager.php">User Management</a></li>
                <li><a href="academic_terms.php">Academic Terms</a></li>
            <?php endif; ?>

            <?php if (has_role(['super_admin', 'admin', 'teacher', 'homeroom_teacher', 'unit_leader', 'department_head'])): ?>
                <li><a href="marks_manager.php">Marks Entry & Control</a></li>
                <li><a href="attendance.php">Attendance Ledger</a></li>
            <?php endif; ?>

            <?php if (has_role(['super_admin', 'admin', 'finance'])): ?>
                <li><a href="fees.php">Fee Management</a></li>
            <?php endif; ?>
            <?php if (has_role(['admin'])): ?>
                <li><a href="admin_manage_staff.php">Add Users</a></li>
            <?php endif; ?>
            <?php if (has_role(['super_admin'])): ?>
                <li><a href="super_admin_manage_staff.php">Add Users</a></li>
            <?php endif; ?>
            <?php if (has_role(['super_admin', 'admin', 'school_principal', 'vice_principal', 'record_office', 'student', 'parent'])): ?>
                <li><a href="transcript.php">Academic Transcripts</a></li>
            <?php endif; ?>
            <?php if (has_role(['school_principal', 'vice_principal', 'record_office'])): ?>
                <li><a href="record_office_students.php">Add new Students</a></li>
            <?php endif; ?>
            <?php if (has_role(['school_principal'])): ?>
                <li><a href=" principal_teachers.php">Add Teacher</a></li>
            <?php endif; ?>
            <?php if (has_role(['school_principal', 'vice_principal'])): ?>
                <li><a href="classes_manager.php">Add classes</a></li>
            <?php endif; ?>
            <?php if (has_role(['school_principal', 'vice_principal'])): ?>
                <li><a href="manage_staff_assignments.php">Assign Management Staff</a></li>
            <?php endif; ?>

             <?php if (has_role(['school_principal', 'vice_principal'])): ?>
                <li><a href="manage_school_entities.php">Add Subjet, Clube</a></li>
            <?php endif; ?>



                <?php if (has_role(['school_principal', ])): ?>
                <li><a href="academic_terms_manage.php">Add Acadamic Year</a></li>
            <?php endif; ?>


            <?php if (has_role(['record_office'])): ?>
                <li><a href="record_office_manage_parents.php">Add Parents</a></li>
            <?php endif; ?>
             <?php if (has_role(['homeroom_teach', 'vice_principal'])): ?>
                <li><a href="assign_student_parent.php">Assign Sudent with Parents</a></li>
            <?php endif; ?>
        
        <?php if (has_role(['department_head', 'teacher'], true)): ?>
            <li><a href="department_head_dashboard.php">Department Head</a></li>
        <?php endif; ?>
        <?php if (has_role(['homeroom_teacher', 'teacher'], true)): ?>
            <li><a href="homeroom_dashboard.php">Home Rome Teacher</a></li>
        <?php endif; ?>
        <?php if (has_role(['school_principal', 'vice_principal', 'teacher', 'student', 'club_leader'], true)): ?>
            <li><a href="manage_club.php">Manage Clube</a></li>
        <?php endif; ?>
        <?php if (has_role(['school_principal', 'vice_principal', 'department_head', 'admin', 'super_admin'], true)): ?>
            <li><a href="approve_mark_edit_request.php">Approve Mark Edit Request</a></li>
        <?php endif; ?>

            <li><a href="logout.php" style="color: #e74c3c;">Logout</a></li>
        </ul>
    </aside>
    

    <!-- Main Workspace Content -->
    <main class="main-content">
        
        <!-- Top Navigation Header Bar -->
        <div class="top-header">
            <div>
                <h2>Welcome, <?= htmlspecialchars($username) ?></h2>
                <small style="color: #7f8c8d;">Active Term: <strong><?= htmlspecialchars($active_term['year_code']) ?> (<?= htmlspecialchars($active_term['semester_code']) ?>)</strong></small>
            </div>
            <div>
                <span class="user-badge"><?= str_replace('_', ' ', htmlspecialchars($role)) ?></span>
            </div>
        </div>

        <!-- Dynamic Role Specific View Modules -->

        <?php if (has_role(['super_admin', 'admin'])): ?>
            <!-- SUPER ADMIN & ADMIN DASHBOARD -->
            <div class="stats-grid">
                <div class="stat-card"><div class="value">Active</div><h4>System Health</h4></div>
                <div class="stat-card accent"><div class="value">12</div><h4>Configured Roles</h4></div>
                <div class="stat-card warning"><div class="value">100%</div><h4>Database Status</h4></div>
            </div>
            
            <div class="dashboard-section">
                <h3>Administrative Controls</h3>
                <div class="btn-group">
                    <a href="users_manager.php" class="btn btn-primary">Manage System Users</a>
                    <a href="academic_terms.php" class="btn btn-success">Configure Semesters & Years</a>
                    <a href="system_logs.php" class="btn btn-warning">View System Audit Logs</a>
                </div>
            </div>
        <?php endif; ?>

        <?php if (has_role(['school_principal', 'vice_principal', 'unit_leader', 'department_head'])): ?>
            <!-- ACADEMIC LEADERSHIP DASHBOARD -->
            <div class="stats-grid">
                <div class="stat-card"><div class="value">1,240</div><h4>Total Enrolled Students</h4></div>
                <div class="stat-card accent"><div class="value">94.2%</div><h4>Overall Attendance Rate</h4></div>
                <div class="stat-card warning"><div class="value">88.5%</div><h4>Academic Pass Rate</h4></div>
            </div>

            <div class="dashboard-section">
                <h3>Academic Leadership Quick Actions</h3>
                <div class="btn-group">
                    <a href="marks_manager.php" class="btn btn-primary">Review Student Mark Entries</a>
                    <a href="transcript.php" class="btn btn-success">Generate Student Transcripts</a>
                    <a href="roster.php" class="btn btn-warning">View Master Class Rosters</a>
                </div>
            </div>
        <?php endif; ?>

        <?php if (has_role(['teacher', 'homeroom_teacher'])): ?>
            <!-- TEACHERS & HOMEROOM TEACHERS DASHBOARD -->
            <div class="stats-grid">
                <div class="stat-card"><div class="value">5</div><h4>Assigned Classes</h4></div>
                <div class="stat-card accent"><div class="value">180</div><h4>Active Students</h4></div>
                <div class="stat-card warning"><div class="value">Pending</div><h4>Semester Assessment Upload</h4></div>
            </div>

            <div class="dashboard-section">
                <h3>Teaching Workflows</h3>
                <div class="btn-group">
                    <a href="marks_manager.php" class="btn btn-primary">Enter / Edit Marks</a>
                    <a href="attendance.php" class="btn btn-success">Record Today's Attendance</a>
                    <?php if (has_role(['homeroom_teacher'])): ?>
                        <a href="roster.php" class="btn btn-warning">Homeroom Class Roster</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if (has_role(['record_office'])): ?>
            <!-- RECORD OFFICE DASHBOARD -->
            <div class="stats-grid">
                <div class="stat-card"><div class="value">Ready</div><h4>Transcript Engine</h4></div>
                <div class="stat-card accent"><div class="value">Locked</div><h4>Past Session Records</h4></div>
            </div>

            <div class="dashboard-section">
                <h3>Record Office Operations</h3>
                <div class="btn-group">
                    <a href="transcript.php" class="btn btn-primary">Search & Print Transcripts</a>
                    <a href="roster.php" class="btn btn-success">Export Grade Rosters</a>
                </div>
            </div>
        <?php endif; ?>

        <?php if (has_role(['finance'])): ?>
            <!-- FINANCE DASHBOARD -->
            <div class="stats-grid">
                <div class="stat-card"><div class="value">$124,500</div><h4>Total Fees Collected</h4></div>
                <div class="stat-card danger"><div class="value">$12,300</div><h4>Pending Arrears</h4></div>
            </div>

            <div class="dashboard-section">
                <h3>Financial Operations</h3>
                <div class="btn-group">
                    <a href="fees.php" class="btn btn-primary">Record Student Fee Payments</a>
                    <a href="fee_reports.php" class="btn btn-success">Generate Payment Reports</a>
                </div>
            </div>
        <?php endif; ?>

        <?php if (has_role(['student', 'parent'])): ?>
            <!-- STUDENT & PARENT PORTAL DASHBOARD -->
            <div class="stats-grid">
                <div class="stat-card"><div class="value">3.85</div><h4>Cumulative GPA</h4></div>
                <div class="stat-card accent"><div class="value">98%</div><h4>Term Attendance</h4></div>
                <div class="stat-card warning"><div class="value">Paid</div><h4>Fee Ledger Status</h4></div>
            </div>

            <div class="dashboard-section">
                <h3>Academic & Financial Portal</h3>
                <div class="btn-group">
                    <a href="transcript.php" class="btn btn-primary">View Full Academic Transcript</a>
                    <a href="my_attendance.php" class="btn btn-success">View Attendance Details</a>
                    <a href="my_fees.php" class="btn btn-warning">View Fee Statements</a>
                </div>
            </div>
        <?php endif; ?>

        <!-- Shared System Announcements Panel -->
        <div class="dashboard-section">
            <h3>Recent System Notifications</h3>
            <table>
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Subject</th>
                        <th>Target Audience</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><?= date('Y-m-d') ?></td>
                        <td>Semester Mark Submission Deadline Approaching</td>
                        <td>All Teaching Staff & Dept Heads</td>
                    </tr>
                    <tr>
                        <td><?= date('Y-m-d', strtotime('-2 days')) ?></td>
                        <td>Fee Payment Verification Updated</td>
                        <td>Finance & Parents</td>
                    </tr>
                </tbody>
            </table>
        </div>

    </main>

</body>
</html>