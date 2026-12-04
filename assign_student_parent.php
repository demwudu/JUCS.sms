<?php
// assign_student_parent.php - Assign and Integrate Students with Parents
require_once 'config/db.php';
require_once 'includes/auth.php';

// Allow access to Home Room Teachers, Vice Principals, Admins, and Super Admins
authorize(['homeroom_teacher', 'home_room_teacher', 'teacher', 'vice_principal', 'admin', 'super_admin']);

$msg = '';
$error = '';

// Ensure student_parent table exists
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `student_parent` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `student_id` INT UNSIGNED NOT NULL,
            `parent_id` INT UNSIGNED NOT NULL,
            `relationship` VARCHAR(50) NOT NULL DEFAULT 'Parent',
            `assigned_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_student_parent` (`student_id`, `parent_id`),
            KEY `idx_sp_student` (`student_id`),
            KEY `idx_sp_parent` (`parent_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
} catch (PDOException $e) {
    $error = "Database table check failed: " . $e->getMessage();
}

// Helper function to fetch role_id by role_name dynamically
function getRoleIdByName(PDO $pdo, string $roleName): ?int {
    $stmt = $pdo->prepare("SELECT id FROM roles WHERE LOWER(role_name) = LOWER(?) LIMIT 1");
    $stmt->execute([$roleName]);
    $id = $stmt->fetchColumn();
    return $id !== false ? (int)$id : null;
}

$student_role_id = getRoleIdByName($pdo, 'student');
$parent_role_id  = getRoleIdByName($pdo, 'parent');

// 1. Handle POST Actions (Assign Link / Remove Link)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['csrf_token']) && $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        die("CSRF token validation failed.");
    }

    $action = $_POST['action'] ?? '';

    // ACTION: Assign / Link Student to Parent
    if ($action === 'assign_link') {
        $student_id   = (int)($_POST['student_id'] ?? 0);
        $parent_id    = (int)($_POST['parent_id'] ?? 0);
        $relationship = trim($_POST['relationship'] ?? 'Parent');

        if ($student_id > 0 && $parent_id > 0) {
            try {
                $stmt_link = $pdo->prepare("
                    INSERT INTO student_parent (student_id, parent_id, relationship)
                    VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE relationship = VALUES(relationship)
                ");
                $stmt_link->execute([$student_id, $parent_id, $relationship]);

                $msg = "Successfully linked student to the selected parent account.";
            } catch (Exception $e) {
                $error = "Failed to create association: " . $e->getMessage();
            }
        } else {
            $error = "Please select both a valid student and parent.";
        }
    }

    // ACTION: Unlink / Delete Relationship
    if ($action === 'remove_link') {
        $link_id = (int)($_POST['link_id'] ?? 0);

        if ($link_id > 0) {
            try {
                $stmt_del = $pdo->prepare("DELETE FROM student_parent WHERE id = ?");
                $stmt_del->execute([$link_id]);
                $msg = "Parent-student link successfully removed.";
            } catch (Exception $e) {
                $error = "Failed to remove link: " . $e->getMessage();
            }
        }
    }
}

// 2. Fetch Students and Parents for Selection Dropdowns
$students_list = [];
if ($student_role_id) {
    $students_query = $pdo->prepare("
        SELECT u.id, u.first_name, u.last_name, u.username, u.email 
        FROM users u
        WHERE u.role_id = ?
        ORDER BY u.first_name ASC
    ");
    $students_query->execute([$student_role_id]);
    $students_list = $students_query->fetchAll();
}

$parents_list = [];
if ($parent_role_id) {
    $parents_query = $pdo->prepare("
        SELECT u.id, u.first_name, u.last_name, u.username, u.email 
        FROM users u
        WHERE u.role_id = ?
        ORDER BY u.first_name ASC
    ");
    $parents_query->execute([$parent_role_id]);
    $parents_list = $parents_query->fetchAll();
}

// 3. Fetch Existing Student-Parent Associations Table
$assignments = [];
try {
    $assignments = $pdo->query("
        SELECT 
            sp.id AS link_id,
            sp.relationship,
            sp.assigned_at,
            st.first_name AS student_fname,
            st.last_name AS student_lname,
            st.username AS student_username,
            pr.first_name AS parent_fname,
            pr.last_name AS parent_lname,
            pr.username AS parent_username,
            pr.email AS parent_email
        FROM student_parent sp
        JOIN users st ON sp.student_id = st.id
        JOIN users pr ON sp.parent_id = pr.id
        ORDER BY sp.id DESC
    ")->fetchAll();
} catch (PDOException $e) {
    $error = "Failed to load student-parent links: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assign Student to Parent - Home Room Teacher & Vice Principal</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 30px; background: #f8f9fa; color: #333; }
        .card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); margin-bottom: 25px; }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 15px; margin-top: 10px; }
        .form-group { display: flex; flex-direction: column; gap: 4px; }
        label { font-weight: 600; font-size: 0.85rem; color: #555; }
        select, input[type="text"] { padding: 9px 12px; border: 1px solid #ccc; border-radius: 4px; font-size: 0.9rem; width: 100%; box-sizing: border-box; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; background: white; font-size: 0.9rem; }
        th, td { border: 1px solid #eee; padding: 10px 12px; text-align: left; }
        th { background: #f1f1f1; color: #555; font-weight: 600; }
        .btn { padding: 9px 16px; border: none; border-radius: 4px; color: white; cursor: pointer; font-weight: bold; font-size: 0.85rem; text-decoration: none; display: inline-block; }
        .btn-primary { background: #0066cc; }
        .btn-danger { background: #dc3545; }
        .btn-sm { padding: 4px 8px; font-size: 0.8rem; }
        .alert { padding: 12px; border-radius: 4px; margin-bottom: 15px; font-weight: bold; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
    </style>
</head>
<body>

    <div>
        <a href="dashboard.php" style="text-decoration: none; font-weight: bold; color: #0066cc;">&larr; Back to Dashboard</a>
        <h2 style="margin-top: 15px;">Student-Parent Association Panel</h2>
        <p style="color: #666; margin-top: -5px;">Managed by Vice Principals & Home Room Teachers</p>
    </div>

    <?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <!-- Assignment Form -->
    <div class="card">
        <h3 style="margin-top: 0; color: #0066cc;">Link Student to Parent Account</h3>
        <form method="POST" action="assign_student_parent.php">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
            <input type="hidden" name="action" value="assign_link">

            <div class="form-grid">
                <div class="form-group">
                    <label for="student_id">Select Student *</label>
                    <select name="student_id" id="student_id" required>
                        <option value="">-- Choose Student --</option>
                        <?php foreach ($students_list as $st): ?>
                            <option value="<?= $st['id'] ?>">
                                <?= htmlspecialchars($st['first_name'] . ' ' . $st['last_name']) ?> (<?= htmlspecialchars($st['username']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="parent_id">Select Parent / Guardian *</label>
                    <select name="parent_id" id="parent_id" required>
                        <option value="">-- Choose Parent --</option>
                        <?php foreach ($parents_list as $pr): ?>
                            <option value="<?= $pr['id'] ?>">
                                <?= htmlspecialchars($pr['first_name'] . ' ' . $pr['last_name']) ?> (<?= htmlspecialchars($pr['username']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="relationship">Relationship Role</label>
                    <select name="relationship" id="relationship">
                        <option value="Father">Father</option>
                        <option value="Mother">Mother</option>
                        <option value="Guardian">Guardian</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
            </div>

            <div style="margin-top: 15px; text-align: right;">
                <button type="submit" class="btn btn-primary">Assign Parent to Student</button>
            </div>
        </form>
    </div>

    <!-- Integrated Records Table -->
    <div class="card">
        <h3>Current Student-Parent Links</h3>
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Student Name</th>
                    <th>Student Username</th>
                    <th>Relationship</th>
                    <th>Parent / Guardian Name</th>
                    <th>Parent Email</th>
                    <th>Date Linked</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($assignments)): ?>
                    <tr>
                        <td colspan="8" style="text-align: center; color: #777;">No student-parent associations found.</td>
                    </tr>
                <?php else: ?>
                    <?php $count = 1; foreach ($assignments as $row): ?>
                    <tr>
                        <td><?= $count++ ?></td>
                        <td><strong><?= htmlspecialchars($row['student_fname'] . ' ' . $row['student_lname']) ?></strong></td>
                        <td><code><?= htmlspecialchars($row['student_username']) ?></code></td>
                        <td><span style="background: #e9ecef; padding: 2px 8px; border-radius: 4px; font-weight: 600;"><?= htmlspecialchars($row['relationship']) ?></span></td>
                        <td><strong><?= htmlspecialchars($row['parent_fname'] . ' ' . $row['parent_lname']) ?></strong></td>
                        <td><?= htmlspecialchars($row['parent_email'] ?? '-') ?></td>
                        <td><?= htmlspecialchars(date('M d, Y', strtotime($row['assigned_at']))) ?></td>
                        <td>
                            <form method="POST" action="assign_student_parent.php" style="display: inline;" onsubmit="return confirm('Are you sure you want to unlink this student and parent?');">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                <input type="hidden" name="action" value="remove_link">
                                <input type="hidden" name="link_id" value="<?= $row['link_id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm">Remove Link</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

</body>
</html>