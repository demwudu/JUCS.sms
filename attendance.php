<?php
// attendance.php - Class Attendance Tracker & Record Manager with Daily, Monthly, Semester/Term, and Yearly Reports
require_once 'config/db.php';
require_once 'includes/auth.php';

// Authorize academic administrative and teaching roles
authorize([
    'super_admin', 'admin', 'school_principal', 'vice_principal', 
    'unit_leader', 'department_head', 'homeroom_teacher', 'teacher'
]);

$user_id   = $_SESSION['user_id'];
$user_role = $_SESSION['role'];
$msg       = '';
$error     = '';

// Fetch current active academic term id and list of terms
$term_stmt = $pdo->query("SELECT id, term_name, year_name FROM academic_terms ORDER BY id DESC");
$all_terms = $term_stmt->fetchAll(PDO::FETCH_ASSOC);

$current_term_stmt = $pdo->query("SELECT id FROM academic_terms WHERE is_current = 1 OR is_active = 1 ORDER BY id DESC LIMIT 1");
$current_term = $current_term_stmt->fetch(PDO::FETCH_ASSOC);
$active_term_id = $current_term['id'] ?? ($all_terms[0]['id'] ?? 0);

// Handle Actions: Add/Update or Delete Attendance Records
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        die("CSRF verification failed.");
    }

    $action = $_POST['action'] ?? 'save';

    // Handle Delete Action for a specific period/date/class
    if ($action === 'delete') {
        $class_id        = (int)($_POST['class_id'] ?? 0);
        $attendance_date = trim($_POST['attendance_date'] ?? '');
        $period_type     = trim($_POST['Period_type'] ?? '');

        if ($class_id > 0 && !empty($attendance_date) && !empty($period_type)) {
            try {
                $del_stmt = $pdo->prepare("DELETE FROM attendance_subject WHERE class_id = ? AND attendance_date = ? AND Period = ? AND term_id = ?");
                $del_stmt->execute([$class_id, $attendance_date, $period_type, $active_term_id]);
                $msg = "Attendance records for " . htmlspecialchars($attendance_date) . " (Period " . htmlspecialchars($period_type) . ") have been successfully deleted.";
            } catch (Exception $e) {
                $error = "Failed to delete attendance records: " . $e->getMessage();
            }
        } else {
            $error = "Invalid parameters for deletion.";
        }
    } 
    // Handle Save / Edit (Upsert) Action
    else {
        $class_id        = (int)($_POST['class_id'] ?? 0);
        $attendance_date = trim($_POST['attendance_date'] ?? '');
        $period_type     = trim($_POST['Period_type'] ?? '1');
        $attendance_data = $_POST['attendance'] ?? []; // Array of [student_id => status]

        $record_teacher_id = $user_id;

        if ($active_term_id <= 0) {
            $error = "Failed to save attendance: No active academic term found in the system.";
        } elseif ($class_id > 0 && !empty($attendance_date) && !empty($attendance_data)) {
            try {
                $pdo->beginTransaction();

                $upsert_stmt = $pdo->prepare("
                    INSERT INTO attendance_subject (student_id, class_id, term_id, teacher_id, attendance_date, Period, status, recorded_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE status = VALUES(status), teacher_id = VALUES(teacher_id), recorded_by = VALUES(recorded_by)
                ");

                foreach ($attendance_data as $student_id => $status) {
                    if (in_array(strtolower($status), ['present', 'absent', 'late', 'excused'], true)) {
                        $upsert_stmt->execute([
                            (int)$student_id,
                            $class_id,
                            $active_term_id,
                            $record_teacher_id,
                            $attendance_date,
                            $period_type,
                            strtolower($status),
                            $user_id
                        ]);
                    }
                }

                $pdo->commit();
                $msg = "Attendance records for " . htmlspecialchars($attendance_date) . " (Period " . htmlspecialchars($period_type) . ") saved/updated successfully.";
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = "Failed to save attendance: " . $e->getMessage();
            }
        } else {
            $error = "Please fill in all required fields and ensure students are listed.";
        }
    }
}

// Fetch available classes for filtering
$classes_stmt = $pdo->query("SELECT id AS class_id, class_name, section, homeroom_teacher_id, teacher_id FROM classes ORDER BY class_name ASC, section ASC");
$classes = $classes_stmt->fetchAll();

// Get selected parameters
$report_mode       = $_GET['report_mode'] ?? 'daily'; // 'daily', 'monthly', 'term', 'yearly'
$selected_class_id = (int)($_GET['class_id'] ?? ($classes[0]['class_id'] ?? 0));
$selected_date     = $_GET['attendance_date'] ?? date('Y-m-d');
$selected_period   = $_GET['Period_type'] ?? '1';
$selected_month    = $_GET['report_month'] ?? date('Y-m');
$selected_term_id  = (int)($_GET['report_term_id'] ?? $active_term_id);
$selected_year     = $_GET['report_year'] ?? date('Y');

// Data fetching based on report mode
$report_data = [];
$total_students = 0;

if ($report_mode === 'daily') {
    // Fetch students enrolled in the selected class along with existing attendance for the selected date, period
    $students_query = "
        SELECT 
            s.id AS student_id,
            s.student_code,
            u.first_name,
            u.last_name,
            a.status AS current_status
        FROM students s
        JOIN users u ON s.user_id = u.id
        LEFT JOIN attendance_subject a ON s.id = a.student_id AND a.class_id = ? AND a.attendance_date = ? AND a.Period = ? AND a.term_id = ?
        WHERE s.class_id = ?
        ORDER BY u.last_name ASC, u.first_name ASC
    ";
    $stmt = $pdo->prepare($students_query);
    $stmt->execute([$selected_class_id, $selected_date, $selected_period, $active_term_id, $selected_class_id]);
    $report_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Calculate Summary Statistics for Daily
    $summary = ['present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0];
    $has_existing_records = false;
    foreach ($report_data as $stu) {
        if (!empty($stu['current_status'])) {
            $has_existing_records = true;
        }
        $st = strtolower($stu['current_status'] ?? 'present');
        if (isset($summary[$st])) {
            $summary[$st]++;
        } else {
            $summary['present']++;
        }
    }
    $total_students = count($report_data);

} else {
    // Aggregated reports: Monthly, Term, Yearly
    $date_condition = "";
    $params = [$selected_class_id];

    if ($report_mode === 'monthly') {
        $date_condition = "AND DATE_FORMAT(a.attendance_date, '%Y-%m') = ?";
        $params[] = $selected_month;
    } elseif ($report_mode === 'term') {
        $date_condition = "AND a.term_id = ?";
        $params[] = $selected_term_id;
    } elseif ($report_mode === 'yearly') {
        $date_condition = "AND YEAR(a.attendance_date) = ?";
        $params[] = $selected_year;
    }

    $agg_query = "
        SELECT 
            s.id AS student_id,
            s.student_code,
            u.first_name,
            u.last_name,
            SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS present_count,
            SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) AS absent_count,
            SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) AS late_count,
            SUM(CASE WHEN a.status = 'excused' THEN 1 ELSE 0 END) AS excused_count,
            COUNT(a.id) AS total_recorded
        FROM students s
        JOIN users u ON s.user_id = u.id
        LEFT JOIN attendance_subject a ON s.id = a.student_id AND a.class_id = ? $date_condition
        WHERE s.class_id = ?
        GROUP BY s.id, s.student_code, u.first_name, u.last_name
        ORDER BY u.last_name ASC, u.first_name ASC
    ";
    
    // Adjust parameters order for the query placeholders
    $agg_params = [$selected_class_id];
    if ($report_mode === 'monthly') {
        $agg_params[] = $selected_month;
    } elseif ($report_mode === 'term') {
        $agg_params[] = $selected_term_id;
    } elseif ($report_mode === 'yearly') {
        $agg_params[] = $selected_year;
    }
    $agg_params[] = $selected_class_id;

    $stmt = $pdo->prepare($agg_query);
    $stmt->execute($agg_params);
    $report_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $total_students = count($report_data);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Class Attendance Tracker & Comprehensive Reports</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 30px; background: #f8f9fa; color: #333; }
        .card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); margin-bottom: 25px; }
        .filter-bar { display: flex; gap: 15px; align-items: flex-end; flex-wrap: wrap; }
        .form-group { display: flex; flex-direction: column; gap: 5px; }
        label { font-weight: 600; font-size: 0.9rem; color: #555; }
        select, input[type="date"], input[type="month"], input[type="number"] { padding: 9px 12px; border: 1px solid #ccc; border-radius: 4px; font-size: 0.95rem; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; background: white; }
        th, td { border: 1px solid #eee; padding: 12px; text-align: left; }
        th { background: #f1f1f1; color: #555; font-weight: 600; }
        .status-options { display: flex; gap: 15px; align-items: center; }
        .status-options label { font-weight: normal; cursor: pointer; display: flex; align-items: center; gap: 4px; }
        .btn { padding: 9px 18px; border: none; border-radius: 4px; color: white; cursor: pointer; font-weight: bold; font-size: 0.95rem; text-decoration: none; display: inline-block; }
        .btn-primary { background: #0066cc; }
        .btn-success { background: #28a745; }
        .btn-danger { background: #dc3545; }
        .alert { padding: 12px; border-radius: 4px; margin-bottom: 15px; font-weight: bold; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        
        /* Report Summary Box styling */
        .report-summary { display: flex; gap: 15px; margin-bottom: 20px; flex-wrap: wrap; }
        .report-badge { flex: 1; min-width: 120px; background: #f1f3f5; padding: 12px 15px; border-radius: 6px; border-left: 4px solid #0066cc; }
        .report-badge.present { border-left-color: #2e7d32; }
        .report-badge.absent { border-left-color: #c62828; }
        .report-badge.late { border-left-color: #ef6c00; }
        .report-badge.excused { border-left-color: #1565c0; }
        .report-badge .label { font-size: 0.85rem; color: #666; font-weight: 600; text-transform: uppercase; }
        .report-badge .value { font-size: 1.4rem; font-weight: bold; color: #333; margin-top: 4px; }

        .mode-tabs { display: flex; gap: 10px; margin-bottom: 20px; border-bottom: 2px solid #dee2e6; padding-bottom: 10px; }
        .mode-tab { padding: 8px 16px; border-radius: 4px; font-weight: 600; text-decoration: none; color: #495057; background: #e9ecef; }
        .mode-tab.active { background: #0066cc; color: white; }

        @media print {
            .no-print { display: none !important; }
            body { background: white; margin: 0; }
            .card { box-shadow: none; border: none; padding: 0; margin-bottom: 15px; }
            table { border: 1px solid #000; width: 100%; page-break-inside: auto; }
            tr { page-break-inside: avoid; page-break-after: auto; }
            th, td { border: 1px solid #000; padding: 8px; color: #000; }
            .report-badge { border: 1px solid #ccc; background: #fff !important; }
        }
    </style>
</head>
<body>

    <div class="no-print">
        <a href="dashboard.php" style="text-decoration: none; font-weight: bold; color: #0066cc;">&larr; Back to Dashboard</a>
        <h2 style="margin-top: 15px;">Class Attendance Tracker & Report Manager</h2>
        
        <!-- Report Mode Selection Tabs -->
        <div class="mode-tabs">
            <a href="attendance.php?report_mode=daily&class_id=<?= $selected_class_id ?>" class="mode-tab <?= $report_mode === 'daily' ? 'active' : '' ?>">Daily Attendance & Entry</a>
            <a href="attendance.php?report_mode=monthly&class_id=<?= $selected_class_id ?>" class="mode-tab <?= $report_mode === 'monthly' ? 'active' : '' ?>">Monthly Report</a>
            <a href="attendance.php?report_mode=term&class_id=<?= $selected_class_id ?>" class="mode-tab <?= $report_mode === 'term' ? 'active' : '' ?>">Semester / Term Report</a>
            <a href="attendance.php?report_mode=yearly&class_id=<?= $selected_class_id ?>" class="mode-tab <?= $report_mode === 'yearly' ? 'active' : '' ?>">Yearly Report</a>
        </div>
    </div>

    <?php if ($msg): ?><div class="alert alert-success no-print"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error no-print"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <!-- Filter Bar -->
    <div class="card no-print">
        <form method="GET" action="attendance.php" class="filter-bar" id="filterForm">
            <input type="hidden" name="report_mode" value="<?= htmlspecialchars($report_mode) ?>">
            
            <div class="form-group">
                <label for="class_id">Select Class & Section:</label>
                <select name="class_id" id="class_id" onchange="this.form.submit()">
                    <?php foreach ($classes as $c): ?>
                        <option value="<?= $c['class_id'] ?>" <?= $c['class_id'] == $selected_class_id ? 'selected' : '' ?>>
                            <?= htmlspecialchars($c['class_name']) ?> - Section <?= htmlspecialchars($c['section']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if ($report_mode === 'daily'): ?>
                <div class="form-group">
                    <label for="Period_type">Period:</label>
                    <select name="Period_type" id="Period_type">
                        <?php for($p=1; $p<=7; $p++): ?>
                            <option value="<?= $p ?>" <?= $selected_period == $p ? 'selected' : '' ?>>Period <?= $p ?></option>
                        <?php endfor; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="attendance_date">Date:</label>
                    <input type="date" name="attendance_date" id="attendance_date" value="<?= htmlspecialchars($selected_date) ?>">
                </div>
            <?php elseif ($report_mode === 'monthly'): ?>
                <div class="form-group">
                    <label for="report_month">Select Month:</label>
                    <input type="month" name="report_month" id="report_month" value="<?= htmlspecialchars($selected_month) ?>">
                </div>
            <?php elseif ($report_mode === 'term'): ?>
                <div class="form-group">
                    <label for="report_term_id">Select Term / Semester:</label>
                    <select name="report_term_id" id="report_term_id">
                        <?php foreach ($all_terms as $t): ?>
                            <option value="<?= $t['id'] ?>" <?= $selected_term_id == $t['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($t['term_name'] . ' (' . ($t['year_name'] ?? '') . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php elseif ($report_mode === 'yearly'): ?>
                <div class="form-group">
                    <label for="report_year">Select Year:</label>
                    <input type="number" name="report_year" id="report_year" min="2020" max="2035" value="<?= htmlspecialchars($selected_year) ?>">
                </div>
            <?php endif; ?>

            <button type="submit" class="btn btn-primary">Generate Report / Load</button>
            <button type="button" onclick="window.print()" class="btn btn-success" style="margin-left: auto;">Print Report</button>
        </form>
    </div>

    <?php if ($report_mode === 'daily'): ?>
        <!-- DAILY ATTENDANCE ENTRY & REPORT VIEW -->
        <div class="card">
            <form method="POST" action="attendance.php">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="hidden" name="class_id" value="<?= $selected_class_id ?>">
                <input type="hidden" name="Period_type" value="<?= htmlspecialchars($selected_period) ?>">
                <input type="hidden" name="attendance_date" value="<?= htmlspecialchars($selected_date) ?>">
                <input type="hidden" name="action" value="save">

                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                    <div>
                        <h3 style="margin: 0 0 5px 0;">Daily Attendance Roll & Report</h3>
                        <span style="font-size: 0.95rem; color: #555;">
                            Date: <strong><?= htmlspecialchars($selected_date) ?></strong> | 
                            <span>Period: 
                                <select name="inline_period" onchange="document.getElementById('Period_type').value=this.value; document.getElementById('filterForm').submit();" style="padding: 3px 8px; font-size: 0.95rem; border-radius: 4px; border: 1px solid #ccc; font-weight: bold; background: #f8f9fa;" class="no-print" title="Select Period">
                                    <?php for($p=1; $p<=7; $p++): ?>
                                        <option value="<?= $p ?>" <?= $selected_period == $p ? 'selected' : '' ?>>Period <?= $p ?></option>
                                    <?php endfor; ?>
                                </select>
                                <strong class="print-only" style="display:none;">Period <?= htmlspecialchars($selected_period) ?></strong>
                            </span>
                        </span>
                    </div>
                    <span style="font-size: 0.9rem; color: #666;">
                        Total Enrolled: <strong><?= $total_students ?> Students</strong>
                    </span>
                </div>

                <div class="report-summary">
                    <div class="report-badge present">
                        <div class="label">Present</div>
                        <div class="value"><?= $summary['present'] ?></div>
                    </div>
                    <div class="report-badge absent">
                        <div class="label">Absent</div>
                        <div class="value"><?= $summary['absent'] ?></div>
                    </div>
                    <div class="report-badge late">
                        <div class="label">Late</div>
                        <div class="value"><?= $summary['late'] ?></div>
                    </div>
                    <div class="report-badge excused">
                        <div class="label">Excused</div>
                        <div class="value"><?= $summary['excused'] ?></div>
                    </div>
                </div>

                <table>
                    <thead>
                        <tr>
                            <th style="width: 50px;">#</th>
                            <th style="width: 150px;">Student Code</th>
                            <th>Full Name</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($report_data)): ?>
                            <tr>
                                <td colspan="4" style="text-align: center; color: #777;">No students found in the selected class.</td>
                            </tr>
                        <?php else: ?>
                            <?php $count = 1; foreach ($report_data as $student): 
                                $status = $student['current_status'] ?? 'present';
                            ?>
                            <tr>
                                <td><?= $count++ ?></td>
                                <td><strong><?= htmlspecialchars($student['student_code']) ?></strong></td>
                                <td><?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?></td>
                                <td>
                                    <div class="status-options">
                                        <label style="color: #2e7d32;">
                                            <input type="radio" name="attendance[<?= $student['student_id'] ?>]" value="present" <?= $status === 'present' ? 'checked' : '' ?>> Present
                                        </label>
                                        <label style="color: #c62828;">
                                            <input type="radio" name="attendance[<?= $student['student_id'] ?>]" value="absent" <?= $status === 'absent' ? 'checked' : '' ?>> Absent
                                        </label>
                                        <label style="color: #ef6c00;">
                                            <input type="radio" name="attendance[<?= $student['student_id'] ?>]" value="late" <?= $status === 'late' ? 'checked' : '' ?>> Late
                                        </label>
                                        <label style="color: #1565c0;">
                                            <input type="radio" name="attendance[<?= $student['student_id'] ?>]" value="excused" <?= $status === 'excused' ? 'checked' : '' ?>> Excused
                                        </label>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>

                <?php if (!empty($report_data)): ?>
                <div style="margin-top: 20px; display: flex; justify-content: space-between; align-items: center;" class="no-print">
                    <?php if ($has_existing_records): ?>
                        <button type="submit" name="action" value="delete" class="btn btn-danger" onclick="return confirm('Are you sure you want to delete all attendance records for this period, class, and date?');">Delete Period Records</button>
                    <?php else: ?>
                        <div></div>
                    <?php endif; ?>
                    <button type="submit" name="action" value="save" class="btn btn-primary"><?= $has_existing_records ? 'Update Attendance Records' : 'Save Attendance Records' ?></button>
                </div>
                <?php endif; ?>
            </form>
        </div>
    <?php else: ?>
        <!-- AGGREGATED REPORTS VIEW (Monthly, Term, Yearly) -->
        <div class="card">
            <div style="margin-bottom: 20px;">
                <h3 style="margin: 0 0 5px 0; text-transform: capitalize;"><?= htmlspecialchars($report_mode) ?> Attendance Summary Report</h3>
                <span style="font-size: 0.95rem; color: #555;">
                    <?php if ($report_mode === 'monthly'): ?>Month: <strong><?= htmlspecialchars($selected_month) ?></strong>
                    <?php elseif ($report_mode === 'term'): ?>Term ID: <strong><?= htmlspecialchars($selected_term_id) ?></strong>
                    <?php elseif ($report_mode === 'yearly'): ?>Year: <strong><?= htmlspecialchars($selected_year) ?></strong>
                    <?php endif; ?>
                </span>
            </div>

            <table>
                <thead>
                    <tr>
                        <th style="width: 50px;">#</th>
                        <th style="width: 150px;">Student Code</th>
                        <th>Full Name</th>
                        <th style="text-align: center; color: #2e7d32;">Present</th>
                        <th style="text-align: center; color: #c62828;">Absent</th>
                        <th style="text-align: center; color: #ef6c00;">Late</th>
                        <th style="text-align: center; color: #1565c0;">Excused</th>
                        <th style="text-align: center;">Total Recorded</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($report_data)): ?>
                        <tr>
                            <td colspan="8" style="text-align: center; color: #777;">No attendance records found for this period.</td>
                        </tr>
                    <?php else: ?>
                        <?php $count = 1; foreach ($report_data as $row): ?>
                        <tr>
                            <td><?= $count++ ?></td>
                            <td><strong><?= htmlspecialchars($row['student_code']) ?></strong></td>
                            <td><?= htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) ?></td>
                            <td style="text-align: center; font-weight: bold; color: #2e7d32;"><?= (int)$row['present_count'] ?></td>
                            <td style="text-align: center; font-weight: bold; color: #c62828;"><?= (int)$row['absent_count'] ?></td>
                            <td style="text-align: center; font-weight: bold; color: #ef6c00;"><?= (int)$row['late_count'] ?></td>
                            <td style="text-align: center; font-weight: bold; color: #1565c0;"><?= (int)$row['excused_count'] ?></td>
                            <td style="text-align: center; font-weight: bold;"><?= (int)$row['total_recorded'] ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

</body>
</html>