<?php
// roster.php - Class Roster & Student Directory Manager
require_once 'config/db.php';
require_once 'includes/auth.php';

// Authorize academic administrative and teaching roles
authorize([
    'super_admin', 'admin', 'school_principal', 'vice_principal', 
    'unit_leader', 'department_head', 'homeroom_teacher', 'teacher', 'record_office'
]);

$user_id   = $_SESSION['user_id'];
$user_role = $_SESSION['role'];
$msg       = '';
$error     = '';

// Handle Student Assignment to Class / Section (Admin & Record Office)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        die("CSRF verification failed.");
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'assign_student' && in_array($user_role, ['super_admin', 'admin', 'record_office'], true)) {
        $student_id = (int)($_POST['student_id'] ?? 0);
        $class_id   = (int)($_POST['class_id'] ?? 0);

        if ($student_id > 0 && $class_id > 0) {
            $stmt = $pdo->prepare("UPDATE students SET class_id = ? WHERE id = ?");
            $stmt->execute([$class_id, $student_id]);
            $msg = "Student successfully reassigned to selected class roster.";
        } else {
            $error = "Please select a valid student and target class.";
        }
    }
}

// Fetch all available classes for filtering
$classes_stmt = $pdo->query("SELECT * FROM classes ORDER BY class_name ASC, section ASC");
$classes = $classes_stmt->fetchAll();

// Determine default selected class
$selected_class_id = $_GET['class_id'] ?? ($classes[0]['id'] ?? 0);

// Fetch students belonging to the selected class
$roster_query = "
    SELECT 
        s.id AS student_id,
        s.student_code,
        u.first_name,
        u.last_name,
        u.email,
        u.status,
        c.class_name,
        c.section,
        pu.first_name AS parent_first,
        pu.last_name AS parent_last
    FROM students s
    JOIN users u ON s.user_id = u.id
    JOIN classes c ON s.class_id = c.id
    LEFT JOIN users pu ON s.parent_user_id = pu.id
    WHERE s.class_id = ?
    ORDER BY u.last_name ASC, u.first_name ASC
";
$roster_stmt = $pdo->prepare($roster_query);
$roster_stmt->execute([$selected_class_id]);
$students_roster = $roster_stmt->fetchAll();

// Fetch unassigned students for assignment dropdown (Admin view)
$unassigned_students = [];
if (in_array($user_role, ['super_admin', 'admin', 'record_office'], true)) {
    $unassigned_stmt = $pdo->query("
        SELECT s.id, s.student_code, u.first_name, u.last_name 
        FROM students s 
        JOIN users u ON s.user_id = u.id 
        ORDER BY u.first_name ASC
    ");
    $unassigned_students = $unassigned_stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Class Roster Management</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 30px; background: #f8f9fa; color: #333; }
        .card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); margin-bottom: 25px; }
        .header-actions { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; background: white; }
        th, td { border: 1px solid #eee; padding: 12px; text-align: left; }
        th { background: #f1f1f1; color: #555; font-weight: 600; }
        select, input { padding: 9px 12px; border: 1px solid #ccc; border-radius: 4px; font-size: 0.95rem; }
        .btn { padding: 9px 16px; border: none; border-radius: 4px; color: white; cursor: pointer; font-weight: bold; font-size: 0.9rem; text-decoration: none; display: inline-block; }
        .btn-primary { background: #0066cc; }
        .btn-success { background: #28a745; }
        .badge { padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; text-transform: uppercase; font-weight: bold; }
        .badge-active { background: #e8f5e9; color: #2e7d32; }
        .badge-inactive { background: #ffebee; color: #c62828; }
        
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
        <h2 style="margin-top: 15px;">Class Roster Directory</h2>
    </div>

    <?php if ($msg): ?><p style="color: green; font-weight: bold;" class="no-print"><?= htmlspecialchars($msg) ?></p><?php endif; ?>
    <?php if ($error): ?><p style="color: red; font-weight: bold;" class="no-print"><?= htmlspecialchars($error) ?></p><?php endif; ?>

    <!-- Roster Selection Bar -->
    <div class="card no-print">
        <div class="header-actions">
            <form method="GET" action="roster.php" style="display: flex; align-items: center; gap: 10px;">
                <label><strong>Select Class & Section:</strong></label>
                <select name="class_id" onchange="this.form.submit()">
                    <?php foreach ($classes as $c): ?>
                        <option value="<?= $c['id'] ?>" <?= $c['id'] == $selected_class_id ? 'selected' : '' ?>>
                            <?= htmlspecialchars($c['class_name']) ?> - Section <?= htmlspecialchars($c['section']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>

            <button onclick="window.print()" class="btn btn-success">Print / Export Roster</button>
        </div>
    </div>

    <?php if (in_array($user_role, ['super_admin', 'admin', 'record_office'], true)): ?>
    <!-- Assign Student Form (Administrative Roles Only) -->
    <div class="card no-print">
        <h3>Reassign Student to Roster</h3>
        <form method="POST" action="roster.php" style="display: flex; gap: 10px; flex-wrap: wrap; margin-top: 10px; align-items: center;">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <input type="hidden" name="action" value="assign_student">
            
            <select name="student_id" required>
                <option value="">Select Student...</option>
                <?php foreach ($unassigned_students as $st): ?>
                    <option value="<?= $st['id'] ?>">
                        <?= htmlspecialchars($st['student_code']) ?> - <?= htmlspecialchars($st['first_name'] . ' ' . $st['last_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="class_id" required>
                <option value="">Target Class...</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?= $c['id'] ?>">
                        <?= htmlspecialchars($c['class_name']) ?> (<?= htmlspecialchars($c['section']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit" class="btn btn-primary">Move Student</button>
        </form>
    </div>
    <?php endif; ?>

    <!-- Printable Class Roster Table -->
    <div class="card">
        <div style="margin-bottom: 15px;">
            <h3 style="margin: 0;">Official Class Roll</h3>
            <p style="color: #666; margin-top: 5px; font-size: 0.95rem;">
                Total Enrolled: <strong><?= count($students_roster) ?> Students</strong>
            </p>
        </div>

        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Student ID Code</th>
                    <th>Full Name</th>
                    <th>Email Address</th>
                    <th>Parent / Guardian</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($students_roster)): ?>
                    <tr>
                        <td colspan="6" style="text-align: center; color: #777;">No students currently assigned to this class section.</td>
                    </tr>
                <?php else: ?>
                    <?php $count = 1; foreach ($students_roster as $student): ?>
                    <tr>
                        <td><?= $count++ ?></td>
                        <td><strong><?= htmlspecialchars($student['student_code']) ?></strong></td>
                        <td><?= htmlspecialchars($student['last_name'] . ', ' . $student['first_name']) ?></td>
                        <td><?= htmlspecialchars($student['email']) ?></td>
                        <td>
                            <?= $student['parent_first'] ? htmlspecialchars($student['parent_first'] . ' ' . $student['parent_last']) : '<em>Not Linked</em>' ?>
                        </td>
                        <td>
                            <span class="badge badge-<?= htmlspecialchars($student['status']) ?>">
                                <?= htmlspecialchars($student['status']) ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

</body>
</html>