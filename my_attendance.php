<?php
// my_attendance.php - Student & Parent Personal Attendance Portal
require_once 'config/db.php';
require_once 'includes/auth.php';

// Authorize Student and Parent roles
authorize(['student', 'parent']);

$user_id   = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

$student_profile = null;
$linked_students = [];
$selected_student_id = 0;

if ($user_role === 'student') {
    // Fetch student profile directly linked to logged-in user
    $stmt = $pdo->prepare("
        SELECT s.id AS student_id, s.student_code, s.class_id, c.class_name, c.section, u.first_name, u.last_name, u.email
        FROM students s
        JOIN users u ON s.user_id = u.id
        JOIN classes c ON s.class_id = c.id
        WHERE s.user_id = ?
    ");
    $stmt->execute([$user_id]);
    $student_profile = $stmt->fetch();
    if ($student_profile) {
        $selected_student_id = $student_profile['student_id'];
    }
} elseif ($user_role === 'parent') {
    // Fetch all dependent students linked to parent
    $stmt = $pdo->prepare("
        SELECT s.id AS student_id, s.student_code, c.class_name, c.section, u.first_name, u.last_name
        FROM students s
        JOIN users u ON s.user_id = u.id
        JOIN classes c ON s.class_id = c.id
        WHERE s.parent_user_id = ?
        ORDER BY u.first_name ASC
    ");
    $stmt->execute([$user_id]);
    $linked_students = $stmt->fetchAll();

    // Determine target student ID for display
    if (!empty($linked_students)) {
        $requested_id = (int)($_GET['student_id'] ?? 0);
        $valid_ids = array_column($linked_students, 'student_id');
        
        if ($requested_id > 0 && in_array($requested_id, $valid_ids, true)) {
            $selected_student_id = $requested_id;
        } else {
            $selected_student_id = $linked_students[0]['student_id'];
        }

        // Load profile for selected student
        foreach ($linked_students as $st) {
            if ($st['student_id'] == $selected_student_id) {
                $student_profile = $st;
                break;
            }
        }
    }
}

// Attendance stats & records calculation
$attendance_records = [];
$total_days = 0;
$present_count = 0;
$absent_count  = 0;
$late_count    = 0;
$excused_count = 0;
$attendance_rate = 100.0;

if ($selected_student_id > 0) {
    $att_stmt = $pdo->prepare("
        SELECT a.attendance_date, a.status, u.first_name AS recorder_first, u.last_name AS recorder_last
        FROM attendance a
        LEFT JOIN users u ON a.recorded_by = u.id
        WHERE a.student_id = ?
        ORDER BY a.attendance_date DESC
    ");
    $att_stmt->execute([$selected_student_id]);
    $attendance_records = $att_stmt->fetchAll();

    $total_days = count($attendance_records);
    foreach ($attendance_records as $rec) {
        switch ($rec['status']) {
            case 'present':
                $present_count++;
                break;
            case 'absent':
                $absent_count++;
                break;
            case 'late':
                $late_count++;
                break;
            case 'excused':
                $excused_count++;
                break;
        }
    }

    if ($total_days > 0) {
        // Attendance rate formula: ((Present + Late + Excused) / Total Days) * 100
        $attendance_rate = round((($present_count + $late_count + $excused_count) / $total_days) * 100, 1);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance History & Summary</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 30px; background: #f8f9fa; color: #333; }
        .card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); margin-bottom: 25px; }
        .grid-summary { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 15px; margin-bottom: 20px; }
        .stat-card { background: #fff; border: 1px solid #e0e0e0; padding: 15px; border-radius: 6px; text-align: center; }
        .stat-card h4 { margin: 0 0 5px; color: #666; font-size: 0.82rem; text-transform: uppercase; }
        .stat-card .val { font-size: 1.5rem; font-weight: bold; }
        
        .val-rate { color: #0066cc; }
        .val-present { color: #2e7d32; }
        .val-absent { color: #c62828; }
        .val-late { color: #ef6c00; }
        .val-excused { color: #1565c0; }

        table { width: 100%; border-collapse: collapse; margin-top: 10px; background: white; }
        th, td { border: 1px solid #eee; padding: 12px; text-align: left; }
        th { background: #f1f1f1; color: #555; font-weight: 600; }
        
        select { padding: 9px 12px; border: 1px solid #ccc; border-radius: 4px; font-size: 0.95rem; }
        .btn { padding: 9px 16px; border: none; border-radius: 4px; color: white; cursor: pointer; font-weight: bold; font-size: 0.9rem; text-decoration: none; display: inline-block; }
        .btn-success { background: #28a745; }

        .badge { padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; text-transform: uppercase; font-weight: bold; }
        .badge-present { background: #e8f5e9; color: #2e7d32; }
        .badge-absent { background: #ffebee; color: #c62828; }
        .badge-late { background: #fff3e0; color: #ef6c00; }
        .badge-excused { background: #e3f2fd; color: #1565c0; }

        @media print {
            .no-print { display: none !important; }
            body { background: white; margin: 0; }
            .card { box-shadow: none; border: none; padding: 0; }
            table { border: 1px solid #000; }
            th, td { border: 1px solid #000; }
        }
    </style>
</head>
<body>

    <div class="no-print">
        <a href="dashboard.php" style="text-decoration: none; font-weight: bold; color: #0066cc;">&larr; Back to Dashboard</a>
        <h2 style="margin-top: 15px;">Student Attendance Record</h2>
    </div>

    <?php if ($user_role === 'parent' && !empty($linked_students)): ?>
    <!-- Student Switcher for Parent -->
    <div class="card no-print">
        <form method="GET" action="my_attendance.php" style="display: flex; align-items: center; gap: 10px;">
            <label for="student_id"><strong>Select Child / Student:</strong></label>
            <select name="student_id" id="student_id" onchange="this.form.submit()">
                <?php foreach ($linked_students as $st): ?>
                    <option value="<?= $st['student_id'] ?>" <?= $st['student_id'] == $selected_student_id ? 'selected' : '' ?>>
                        <?= htmlspecialchars($st['first_name'] . ' ' . $st['last_name']) ?> (<?= htmlspecialchars($st['student_code']) ?> - Class <?= htmlspecialchars($st['class_name']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
    <?php endif; ?>

    <?php if ($student_profile): ?>

    <!-- Summary Metrics Grid -->
    <div class="grid-summary">
        <div class="stat-card">
            <h4>Attendance Rate</h4>
            <div class="val val-rate"><?= $attendance_rate ?>%</div>
        </div>
        <div class="stat-card">
            <h4>Present Days</h4>
            <div class="val val-present"><?= $present_count ?></div>
        </div>
        <div class="stat-card">
            <h4>Absent Days</h4>
            <div class="val val-absent"><?= $absent_count ?></div>
        </div>
        <div class="stat-card">
            <h4>Late Arrival</h4>
            <div class="val val-late"><?= $late_count ?></div>
        </div>
        <div class="stat-card">
            <h4>Excused Absences</h4>
            <div class="val val-excused"><?= $excused_count ?></div>
        </div>
    </div>

    <!-- Attendance Details & Log Table -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; margin-bottom: 15px;">
            <div>
                <h3 style="margin: 0; color: #003366;">
                    Attendance Log for <?= htmlspecialchars($student_profile['first_name'] . ' ' . $student_profile['last_name']) ?>
                </h3>
                <p style="margin: 5px 0 0; color: #666; font-size: 0.95rem;">
                    Student Code: <strong><?= htmlspecialchars($student_profile['student_code']) ?></strong> | 
                    Class: <strong><?= htmlspecialchars($student_profile['class_name']) ?> (<?= htmlspecialchars($student_profile['section']) ?>)</strong> | 
                    Total Logged Days: <strong><?= $total_days ?></strong>
                </p>
            </div>
            <button onclick="window.print()" class="btn btn-success no-print">Print Log Sheet</button>
        </div>

        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Date</th>
                    <th>Day</th>
                    <th>Attendance Status</th>
                    <th>Recorded By</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($attendance_records)): ?>
                    <tr>
                        <td colspan="5" style="text-align: center; color: #777;">No attendance records found for this student.</td>
                    </tr>
                <?php else: ?>
                    <?php $count = 1; foreach ($attendance_records as $rec): 
                        $status = $rec['status'];
                        $day_name = date('l', strtotime($rec['attendance_date']));
                        $recorder = $rec['recorder_first'] ? htmlspecialchars($rec['recorder_first'] . ' ' . $rec['recorder_last']) : 'System';
                    ?>
                    <tr>
                        <td><?= $count++ ?></td>
                        <td><strong><?= htmlspecialchars($rec['attendance_date']) ?></strong></td>
                        <td><?= $day_name ?></td>
                        <td>
                            <span class="badge badge-<?= htmlspecialchars($status) ?>">
                                <?= htmlspecialchars($status) ?>
                            </span>
                        </td>
                        <td><?= $recorder ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php else: ?>
        <div class="card">
            <p style="color: #666; text-align: center;">No student profile record found linked to your account.</p>
        </div>
    <?php endif; ?>

</body>
</html>