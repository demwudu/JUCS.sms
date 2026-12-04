<?php
// department_head_dashboard.php - Department Head Management Portal
require_once 'config/db.php';
require_once 'includes/auth.php';

$current_user_id = $_SESSION['user']['id'] ?? ($_SESSION['user_id'] ?? 0);

/**
 * Helper function to resolve role_id strictly by 'role_name' column
 */
if (!function_exists('getRoleIdByName')) {
    function getRoleIdByName(PDO $pdo, string$roleName): ?int {
        $stmt =$pdo->prepare("SELECT id FROM roles WHERE LOWER(role_name) = LOWER(?) LIMIT 1");
        $stmt->execute([$roleName]);
        $id =$stmt->fetchColumn();
        return $id !== false ? (int)$id : null;
    }
}

/**
 * Checks whether the current user holds BOTH the 'teacher' AND 'department_head' roles,
 * or possesses higher administrative rights (Principal/Admin).
 */
function checkDualRoleAccess(PDO $pdo, int$userId): bool {
    if ($userId <= 0) {
        return false;
    }

    // Check if user is an Administrator, Principal, or Vice Principal (Bypass)
    $stmt_admin =$pdo->prepare("
        SELECT r.role_name 
        FROM users u 
        JOIN roles r ON u.role_id = r.id 
        WHERE u.id = ? AND LOWER(r.role_name) IN ('admin', 'super_admin', 'principal', 'vice_principal')
    ");
    $stmt_admin->execute([$userId]);
    if ($stmt_admin->fetch()) {
        return true;
    }

    // Check if user has an active department head record in 'department_heads' table using teacher_id / user_id
    $stmt_dept =$pdo->prepare("SELECT id FROM department_heads WHERE teacher_id = ? LIMIT 1");
    $stmt_dept->execute([$userId]);
    $is_dept_head = (bool)$stmt_dept->fetchColumn();

    // Check if user has primary or secondary 'teacher' role designation
    $stmt_teacher =$pdo->prepare("
        SELECT r.role_name 
        FROM users u 
        JOIN roles r ON u.role_id = r.id 
        WHERE u.id = ? AND LOWER(r.role_name) = 'teacher'
    ");
    $stmt_teacher->execute([$userId]);
    $is_teacher = (bool)$stmt_teacher->fetchColumn();

    // Must satisfy BOTH conditions
    return $is_dept_head &&$is_teacher;
}

// Strictly enforce dual-role access check
if (!checkDualRoleAccess($pdo,$current_user_id)) {
    http_response_code(403);
    die('
        <div style="font-family: Arial, sans-serif; margin: 50px auto; max-width: 600px; padding: 20px; border: 1px solid #f5c6cb; background: #f8d7da; color: #721c24; border-radius: 6px;">
            <h2>Access Denied</h2>
            <p>You must be assigned as both a <strong>Teacher</strong> and a <strong>Department Head</strong> to access this workspace.</p>
            <a href="dashboard.php" style="color: #721c24; font-weight: bold;">&larr; Return to Dashboard</a>
        </div>
    ');
}

$msg = '';
$error = '';$edit_subject = null;
$edit_assignment = null;

$teacher_role_id = getRoleIdByName($pdo, 'teacher');

// Fetch the Department assigned to the current user using teacher_id
$stmt_dept =$pdo->prepare("SELECT department_name FROM department_heads WHERE teacher_id = ? LIMIT 1");
$stmt_dept->execute([$current_user_id]);
$my_department =$stmt_dept->fetchColumn() ?: 'Physics';

// 1. Handle GET Requests (Edit Subject or Edit Assignment)
if (isset($_GET['action']) && $_GET['action'] === 'edit_subject' && !empty($_GET['id'])) {
    $subject_id = (int)$_GET['id'];
    $stmt =$pdo->prepare("SELECT * FROM subjects WHERE id = ?");
    $stmt->execute([$subject_id]);
    $edit_subject =$stmt->fetch();
}

if (isset($_GET['action']) && $_GET['action'] === 'edit_assignment' && !empty($_GET['id'])) {
    $assignment_id = (int)$_GET['id'];
    $stmt =$pdo->prepare("SELECT * FROM teacher_subjects WHERE id = ?");
    $stmt->execute([$assignment_id]);
    $edit_assignment =$stmt->fetch();
}

// 2. Handle POST Submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['csrf_token']) && $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        die("CSRF token validation failed.");
    }

    $action =$_POST['action'] ?? '';

    // ACTION: Add Subject
    if ($action === 'add_subject') {
        $subject_name = trim($_POST['subject_name'] ?? '');
        $subject_code = strtoupper(trim($_POST['subject_code'] ?? ''));

        if (!empty($subject_name) && !empty($subject_code)) {
            try {
                $stmt =$pdo->prepare("INSERT INTO subjects (subject_name, subject_code, department_name) VALUES (?, ?, ?)");
                $stmt->execute([$subject_name,$subject_code, $my_department]);$msg = "Subject '{$subject_name}' added to {$my_department} Department.";
            } catch (PDOException $e) {$error = "Failed to add subject (Code may already exist): " . $e->getMessage();
            }
        } else {
            $error = "Subject name and code are required.";
        }
    }

    // ACTION: Update Subject
    if ($action === 'update_subject') {
        $subject_id   = (int)($_POST['subject_id'] ?? 0);
        $subject_name = trim($_POST['subject_name'] ?? '');
        $subject_code = strtoupper(trim($_POST['subject_code'] ?? ''));

        if ($subject_id > 0 && !empty($subject_name) && !empty($subject_code)) {
            try {
                $stmt =$pdo->prepare("UPDATE subjects SET subject_name = ?, subject_code = ?, department_name = ? WHERE id = ?");
                $stmt->execute([$subject_name, $subject_code,$my_department, $subject_id]);$msg = "Subject updated successfully.";
                $edit_subject = null;
            } catch (Exception $e) {$error = "Failed to update subject: " . $e->getMessage();
            }
        }
    }

    // ACTION: Assign Teacher to Subject
    if ($action === 'assign_teacher') {
        $teacher_id  = (int)($_POST['teacher_id'] ?? 0);
        $subject_id  = (int)($_POST['subject_id'] ?? 0);
        $grade_level = trim($_POST['grade_level'] ?? '');

        if ($teacher_id > 0 && $subject_id > 0 && !empty($grade_level)) {
            try {
                // Fetch subject_name and subject_code from subjects table to satisfy schema
                $stmt_sub_info =$pdo->prepare("SELECT subject_name, subject_code FROM subjects WHERE id = ?");
                $stmt_sub_info->execute([$subject_id]);
                $sub_info =$stmt_sub_info->fetch();

                if ($sub_info) {
                    $stmt =$pdo->prepare("
                        INSERT INTO teacher_subjects (teacher_id, subject_id, subject_name, subject_code, grade_level)
                        VALUES (?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE grade_level = VALUES(grade_level)
                    ");
                    $stmt->execute([$teacher_id,$subject_id, $sub_info['subject_name'],$sub_info['subject_code'], $grade_level]);$msg = "Teacher successfully assigned to subject.";
                } else {
                    $error = "Selected subject does not exist.";
                }
            } catch (Exception $e) {$error = "Failed to assign teacher: " . $e->getMessage();
            }
        } else {
            $error = "Please fill in all assignment fields.";
        }
    }

    // ACTION: Update Teacher Assignment
    if ($action === 'update_assignment') {
        $assignment_id = (int)($_POST['assignment_id'] ?? 0);
        $teacher_id    = (int)($_POST['teacher_id'] ?? 0);
        $subject_id    = (int)($_POST['subject_id'] ?? 0);
        $grade_level   = trim($_POST['grade_level'] ?? '');

        if ($assignment_id > 0 &&$teacher_id > 0 && $subject_id > 0 && !empty($grade_level)) {
            try {
                // Fetch subject_name and subject_code from subjects table
                $stmt_sub_info =$pdo->prepare("SELECT subject_name, subject_code FROM subjects WHERE id = ?");
                $stmt_sub_info->execute([$subject_id]);
                $sub_info =$stmt_sub_info->fetch();

                if ($sub_info) {
                    $stmt =$pdo->prepare("
                        UPDATE teacher_subjects 
                        SET teacher_id = ?, subject_id = ?, subject_name = ?, subject_code = ?, grade_level = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$teacher_id, $subject_id,$sub_info['subject_name'], $sub_info['subject_code'],$grade_level, $assignment_id]);$msg = "Assignment updated successfully.";
                    $edit_assignment = null;
                } else {
                    $error = "Selected subject does not exist.";
                }
            } catch (Exception $e) {$error = "Failed to update assignment: " . $e->getMessage();
            }
        }
    }

    // ACTION: Remove Teacher Assignment
    if ($action === 'remove_assignment') {
        $assignment_id = (int)($_POST['assignment_id'] ?? 0);
        if ($assignment_id > 0) {
            try {
                $stmt =$pdo->prepare("DELETE FROM teacher_subjects WHERE id = ?");
                $stmt->execute([$assignment_id]);$msg = "Teacher assignment removed.";
            } catch (Exception $e) {$error = "Failed to remove assignment: " . $e->getMessage();
            }
        }
    }
}

// 3. Fetch Master Subject List from `subjects` table for dropdown selection
$stmt_master_sub =$pdo->query("SELECT id, subject_name FROM subjects ORDER BY subject_name ASC");
$master_subjects =$stmt_master_sub->fetchAll();

// 4. Fetch Classes List from `classes` table
$stmt_classes =$pdo->query("SELECT id, class_name, section FROM classes ORDER BY class_name ASC, section ASC");
$classes_list =$stmt_classes->fetchAll();

// 5. Fetch Department Subjects
$stmt_sub =$pdo->prepare("SELECT * FROM subjects WHERE department_name = ? ORDER BY subject_name ASC");
$stmt_sub->execute([$my_department]);
$department_subjects =$stmt_sub->fetchAll();

// 6. Fetch All Teachers based on users schema matching role_id
$teachers = [];
if ($teacher_role_id) {
    $stmt_t =$pdo->prepare("SELECT id, first_name, last_name, username FROM users WHERE role_id = ? ORDER BY first_name ASC");
    $stmt_t->execute([$teacher_role_id]);
    $teachers =$stmt_t->fetchAll();
}

// 7. Fetch Active Subject Teacher Assignments referencing users.id as teacher_id
$stmt_assign =$pdo->prepare("
    SELECT ts.id AS assignment_id, ts.grade_level, ts.assigned_at, ts.teacher_id, ts.subject_id,
           s.subject_name, s.subject_code,
           u.id AS user_id, u.first_name, u.last_name, u.username
    FROM teacher_subjects ts
    JOIN subjects s ON ts.subject_id = s.id
    JOIN users u ON ts.teacher_id = u.id
    WHERE s.department_name = ?
    ORDER BY s.subject_name ASC, ts.grade_level ASC
");
$stmt_assign->execute([$my_department]);
$assignments =$stmt_assign->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Department Head Panel - <?= htmlspecialchars($my_department) ?></title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 30px; background: #f8f9fa; color: #333; }
        .card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); margin-bottom: 25px; }
        .grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 20px; }
        .form-group { display: flex; flex-direction: column; gap: 4px; margin-bottom: 12px; }
        label { font-weight: 600; font-size: 0.85rem; color: #555; }
        input[type="text"], select { padding: 9px 12px; border: 1px solid #ccc; border-radius: 4px; font-size: 0.9rem; width: 100%; box-sizing: border-box; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; background: white; font-size: 0.9rem; }
        th, td { border: 1px solid #eee; padding: 10px 12px; text-align: left; }
        th { background: #f1f1f1; color: #555; font-weight: 600; }
        .btn { padding: 8px 14px; border: none; border-radius: 4px; color: white; cursor: pointer; font-weight: bold; font-size: 0.85rem; text-decoration: none; display: inline-block; }
        .btn-primary { background: #0066cc; }
        .btn-warning { background: #ff9800; }
        .btn-danger { background: #dc3545; }
        .btn-sm { padding: 4px 8px; font-size: 0.8rem; }
        .badge { padding: 3px 8px; border-radius: 4px; font-size: 0.8rem; font-weight: bold; background: #e9ecef; }
        .alert { padding: 12px; border-radius: 4px; margin-bottom: 15px; font-weight: bold; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
    </style>
</head>
<body>

    <div>
        <a href="dashboard.php" style="text-decoration: none; font-weight: bold; color: #0066cc;">&larr; Back to Dashboard</a>
        <h2 style="margin-top: 15px;"><?= htmlspecialchars($my_department) ?> Department Management</h2>
        <p style="color: #666; margin-top: -5px;">Department Head Workspace</p>
    </div>

    <?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <div class="grid-2">
        <!-- Manage Department Subjects Form -->
        <div class="card">
            <h3 style="margin-top: 0; color: #0066cc;">
                <?= $edit_subject ? 'Edit Department Subject' : 'Add Subject to ' . htmlspecialchars($my_department) ?>
            </h3>
            <form method="POST" action="department_head_dashboard.php">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                <input type="hidden" name="action" value="<?= $edit_subject ? 'update_subject' : 'add_subject' ?>">
                
                <?php if ($edit_subject): ?>
                    <input type="hidden" name="subject_id" value="<?= $edit_subject['id'] ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="subject_name">Select Subject Name *</label>
                    <select name="subject_name" id="subject_name" required>
                        <option value="">-- Choose Subject from Table --</option>
                        <?php foreach ($master_subjects as$ms): ?>
                            <option value="<?= htmlspecialchars($ms['subject_name']) ?>" 
                                <?= (isset($edit_subject['subject_name']) && $edit_subject['subject_name'] ===$ms['subject_name']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($ms['subject_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="subject_code">Subject Code *</label>
                    <input type="text" name="subject_code" id="subject_code" placeholder="e.g., PHYS-12" value="<?= htmlspecialchars($edit_subject['subject_code'] ?? '') ?>" required>
                </div>

                <div style="margin-top: 15px; display: flex; gap: 10px; justify-content: flex-end;">
                    <?php if ($edit_subject): ?>
                        <a href="department_head_dashboard.php" class="btn btn-warning">Cancel</a>
                        <button type="submit" class="btn btn-primary">Update Subject</button>
                    <?php else: ?>
                        <button type="submit" class="btn btn-primary">Add Subject</button>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Assign / Edit Teacher to Subject Form -->
        <div class="card">
            <h3 style="margin-top: 0; color: #0066cc;">
                <?= $edit_assignment ? 'Edit Teacher Assignment' : 'Assign Teacher to Subject' ?>
            </h3>
            <form method="POST" action="department_head_dashboard.php">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                <input type="hidden" name="action" value="<?= $edit_assignment ? 'update_assignment' : 'assign_teacher' ?>">

                <?php if ($edit_assignment): ?>
                    <input type="hidden" name="assignment_id" value="<?= $edit_assignment['id'] ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="teacher_id">Select Teacher *</label>
                    <select name="teacher_id" id="teacher_id" required>
                        <option value="">-- Choose Teacher --</option>
                        <?php foreach ($teachers as$t): ?>
                            <option value="<?= $t['id'] ?>" <?= ($edit_assignment && $edit_assignment['teacher_id'] ==$t['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($t['first_name'] . ' ' . $t['last_name']) ?> (<?= htmlspecialchars($t['username']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="subject_id">Select Department Subject *</label>
                    <select name="subject_id" id="subject_id" required>
                        <option value="">-- Choose Subject --</option>
                        <?php foreach ($department_subjects as$sub): ?>
                            <option value="<?= $sub['id'] ?>" <?= ($edit_assignment && $edit_assignment['subject_id'] ==$sub['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($sub['subject_name']) ?> (<?= htmlspecialchars($sub['subject_code']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="grade_level">Grade Level / Target Section *</label>
                    <select name="grade_level" id="grade_level" required>
                        <option value="">-- Choose Class & Section --</option>
                        <?php foreach ($classes_list as$cls): ?>
                            <?php $class_section_val = trim($cls['class_name'] . ' ' .$cls['section']); ?>
                            <option value="<?= htmlspecialchars($class_section_val) ?>" <?= ($edit_assignment && $edit_assignment['grade_level'] ===$class_section_val) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($cls['class_name'] . ' - ' .$cls['section']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div style="margin-top: 15px; display: flex; gap: 10px; justify-content: flex-end;">
                    <?php if ($edit_assignment): ?>
                        <a href="department_head_dashboard.php" class="btn btn-warning">Cancel</a>
                        <button type="submit" class="btn btn-primary">Update Assignment</button>
                    <?php else: ?>
                        <button type="submit" class="btn btn-primary">Assign Teacher</button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <!-- Active Department Subjects -->
    <div class="card">
        <h3>Department Curriculum & Subjects</h3>
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Subject Name</th>
                    <th>Subject Code</th>
                    <th>Department</th>
                    <th>Created Date</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($department_subjects)): ?>
                    <tr><td colspan="6" style="text-align: center; color: #777;">No subjects added to this department yet.</td></tr>
                <?php else: ?>
                    <?php $count = 1; foreach ($department_subjects as$sub): ?>
                    <tr>
                        <td><?= $count++ ?></td>
                        <td><strong><?= htmlspecialchars($sub['subject_name']) ?></strong></td>
                        <td><code><?= htmlspecialchars($sub['subject_code']) ?></code></td>
                        <td><span class="badge"><?= htmlspecialchars($sub['department_name']) ?></span></td>
                        <td><?= htmlspecialchars(date('M d, Y', strtotime($sub['created_at']))) ?></td>
                        <td>
                            <a href="department_head_dashboard.php?action=edit_subject&id=<?= $sub['id'] ?>" class="btn btn-warning btn-sm">Edit</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Active Teacher Subject Assignments -->
    <div class="card">
        <h3>Assigned Subject Teachers</h3>
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Teacher Name</th>
                    <th>Subject Name</th>
                    <th>Subject Code</th>
                    <th>Grade / Section</th>
                    <th>Assigned Date</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($assignments)): ?>
                    <tr><td colspan="7" style="text-align: center; color: #777;">No teacher assignments recorded yet.</td></tr>
                <?php else: ?>
                    <?php $count = 1; foreach ($assignments as$a): ?>
                    <tr>
                        <td><?= $count++ ?></td>
                        <td><strong><?= htmlspecialchars($a['first_name'] . ' ' . $a['last_name']) ?></strong> (<code><?= htmlspecialchars($a['username']) ?></code>)</td>
                        <td><?= htmlspecialchars($a['subject_name']) ?></td>
                        <td><code><?= htmlspecialchars($a['subject_code']) ?></code></td>
                        <td><span class="badge"><?= htmlspecialchars($a['grade_level']) ?></span></td>
                        <td><?= htmlspecialchars(date('M d, Y', strtotime($a['assigned_at']))) ?></td>
                        <td>
                            <a href="department_head_dashboard.php?action=edit_assignment&id=<?= $a['assignment_id'] ?>" class="btn btn-warning btn-sm">Edit</a>
                            <form method="POST" action="department_head_dashboard.php" style="display: inline;" onsubmit="return confirm('Are you sure you want to remove this assignment?');">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                <input type="hidden" name="action" value="remove_assignment">
                                <input type="hidden" name="assignment_id" value="<?= $a['assignment_id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm">Remove</button>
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