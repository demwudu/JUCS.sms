<?php
// manage_school_entities.php - Unified Management Panel for Classes, Clubs, Subjects, and Staff Role Assignments
require_once 'config/db.php';
require_once 'includes/auth.php';

// Restrict access strictly to School Principal, Vice Principal, and Admins
authorize(['school_principal', 'vice_principal', 'admin', 'super_admin']);

$msg = '';
$error = '';

// Helper function to resolve role_id by role_name strictly
function getRoleIdByName(PDO $pdo, string $roleName): ?int {
    $stmt = $pdo->prepare("SELECT id FROM roles WHERE LOWER(role_name) = LOWER(?) LIMIT 1");
    $stmt->execute([$roleName]);
    $id = $stmt->fetchColumn();
    return $id !== false ? (int)$id : null;
}

$teacher_role_id = getRoleIdByName($pdo, 'teacher');

// Active tab determination (defaults to 'assignments')
$active_tab = $_GET['tab'] ?? 'assignments';

// ==========================================
// 1. HANDLE POST REQUESTS (CRUD FOR ENTITIES & ASSIGNMENTS)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['csrf_token']) && $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        die("CSRF token validation failed.");
    }

    $form_type = $_POST['form_type'] ?? '';

    // --- SUBJECTS CRUD ---
    if ($form_type === 'subject') {
        $active_tab = 'subjects';
        $sub_action = $_POST['sub_action'] ?? '';
        $subject_name = trim($_POST['subject_name'] ?? '');
        $subject_id = (int)($_POST['subject_id'] ?? 0);

        if ($sub_action === 'add' && !empty($subject_name)) {
            try {
                $stmt = $pdo->prepare("INSERT INTO `subject` (`subject_name`) VALUES (?)");
                $stmt->execute([$subject_name]);
                $msg = "Subject added successfully.";
            } catch (PDOException $e) {
                $error = "Failed to add subject (may already exist): " . $e->getMessage();
            }
        } elseif ($sub_action === 'edit' && $subject_id > 0 && !empty($subject_name)) {
            try {
                $stmt = $pdo->prepare("UPDATE `subject` SET `subject_name` = ? WHERE `id` = ?");
                $stmt->execute([$subject_name, $subject_id]);
                $msg = "Subject updated successfully.";
            } catch (PDOException $e) {
                $error = "Failed to update subject: " . $e->getMessage();
            }
        } elseif ($sub_action === 'delete' && $subject_id > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM `subject` WHERE `id` = ?");
                $stmt->execute([$subject_id]);
                $msg = "Subject deleted successfully.";
            } catch (PDOException $e) {
                $error = "Failed to delete subject: " . $e->getMessage();
            }
        }
    }

    // --- CLUBS CRUD (Table: culbe) ---
    if ($form_type === 'club') {
        $active_tab = 'clubs';
        $club_action = $_POST['club_action'] ?? '';
        $clube_name = trim($_POST['clube_name'] ?? '');
        $club_id = (int)($_POST['club_id'] ?? 0);

        if ($club_action === 'add' && !empty($clube_name)) {
            try {
                $stmt = $pdo->prepare("INSERT INTO `culbe` (`clube_name`) VALUES (?)");
                $stmt->execute([$clube_name]);
                $msg = "Club added successfully.";
            } catch (PDOException $e) {
                $error = "Failed to add club: " . $e->getMessage();
            }
        } elseif ($club_action === 'edit' && $club_id > 0 && !empty($clube_name)) {
            try {
                $stmt = $pdo->prepare("UPDATE `culbe` SET `clube_name` = ? WHERE `id` = ?");
                $stmt->execute([$clube_name, $club_id]);
                $msg = "Club updated successfully.";
            } catch (PDOException $e) {
                $error = "Failed to update club: " . $e->getMessage();
            }
        } elseif ($club_action === 'delete' && $club_id > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM `culbe` WHERE `id` = ?");
                $stmt->execute([$club_id]);
                $msg = "Club deleted successfully.";
            } catch (PDOException $e) {
                $error = "Failed to delete club: " . $e->getMessage();
            }
        }
    }

    // --- CLASSES CRUD (Table: classes) ---
    if ($form_type === 'class') {
        $active_tab = 'classes';
        $class_action = $_POST['class_action'] ?? '';
        $class_name = trim($_POST['class_name'] ?? '');
        $section = trim($_POST['section'] ?? '');
        $class_id = (int)($_POST['class_id'] ?? 0);

        if ($class_action === 'add' && !empty($class_name)) {
            try {
                $stmt = $pdo->prepare("INSERT INTO `classes` (`class_name`, `section`) VALUES (?, ?)");
                $stmt->execute([$class_name, $section]);
                $msg = "Class added successfully.";
            } catch (PDOException $e) {
                $error = "Failed to add class: " . $e->getMessage();
            }
        } elseif ($class_action === 'edit' && $class_id > 0 && !empty($class_name)) {
            try {
                $stmt = $pdo->prepare("UPDATE `classes` SET `class_name` = ?, `section` = ? WHERE `id` = ?");
                $stmt->execute([$class_name, $section, $class_id]);
                $msg = "Class updated successfully.";
            } catch (PDOException $e) {
                $error = "Failed to update class: " . $e->getMessage();
            }
        } elseif ($class_action === 'delete' && $class_id > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM `classes` WHERE `id` = ?");
                $stmt->execute([$class_id]);
                $msg = "Class deleted successfully.";
            } catch (PDOException $e) {
                $error = "Failed to delete class: " . $e->getMessage();
            }
        }
    }

    // --- STAFF ASSIGNMENTS ---
    if ($form_type === 'assignment') {
        $active_tab = 'assignments';
        $assignment_map = [
            'department_head'  => ['table' => 'department_heads',  'target_col' => 'department_name', 'label' => 'Department Head'],
            'homeroom_teacher' => ['table' => 'homeroom_teachers', 'target_col' => 'grade_section',   'label' => 'Homeroom Teacher'],
            'unit_leader'      => ['table' => 'unit_leaders',      'target_col' => 'unit_name',       'label' => 'Unit Leader'],
            'club_leader'      => ['table' => 'club_leaders',      'target_col' => 'club_name',       'label' => 'Club Leader'],
        ];

        $action           = $_POST['action'] ?? '';
        $assignment_type  = $_POST['assignment_type'] ?? '';

        if (isset($assignment_map[$assignment_type])) {
            $table      = $assignment_map[$assignment_type]['table'];
            $target_col = $assignment_map[$assignment_type]['target_col'];
            $label      = $assignment_map[$assignment_type]['label'];

            if ($action === 'assign_role') {
                $teacher_id   = (int)($_POST['teacher_id'] ?? 0);
                $target_value = trim($_POST['target_value'] ?? '');

                if ($teacher_id > 0 && !empty($target_value)) {
                    try {
                        $stmt = $pdo->prepare("INSERT INTO {$table} (teacher_id, {$target_col}, assigned_at) VALUES (?, ?, NOW())");
                        $stmt->execute([$teacher_id, $target_value]);
                        $msg = "{$label} assignment created successfully.";
                    } catch (PDOException $e) {
                        $error = "Failed to assign role (may already be assigned): " . $e->getMessage();
                    }
                } else {
                    $error = "Please select a teacher and proper target value.";
                }
            } elseif ($action === 'delete_role') {
                $record_id = (int)($_POST['record_id'] ?? 0);
                if ($record_id > 0) {
                    try {
                        $stmt = $pdo->prepare("DELETE FROM {$table} WHERE id = ?");
                        $stmt->execute([$record_id]);
                        $msg = "Role assignment removed successfully.";
                    } catch (Exception $e) {
                        $error = "Failed to delete assignment: " . $e->getMessage();
                    }
                }
            }
        }
    }
}

// ==========================================
// 2. FETCH DATA FOR VIEW RENDERING
// ==========================================
// Fetch Subjects
$subjects = [];
try {
    $sub_stmt = $pdo->query("SELECT id, subject_name FROM subject WHERE 1 ORDER BY subject_name ASC");
    $subjects = $sub_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Fetch Clubs (`culbe` table)
$clubs = [];
try {
    $club_stmt = $pdo->query("SELECT id, clube_name FROM culbe WHERE 1 ORDER BY clube_name ASC");
    $clubs = $club_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Fetch Classes (`classes` table)
$classes_list = [];
try {
    $class_stmt = $pdo->query("SELECT id, class_name, section FROM classes WHERE 1 ORDER BY class_name ASC");
    $classes_list = $class_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Fetch Teachers List
$teachers = [];
if ($teacher_role_id) {
    $t_stmt = $pdo->prepare("SELECT id, first_name, last_name, username FROM users WHERE role_id = ? ORDER BY first_name ASC");
    $t_stmt->execute([$teacher_role_id]);
    $teachers = $t_stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Fetch Existing Assignments across all map tables
$assignment_map = [
    'department_head'  => ['table' => 'department_heads',  'target_col' => 'department_name', 'label' => 'Department Head'],
    'homeroom_teacher' => ['table' => 'homeroom_teachers', 'target_col' => 'grade_section',   'label' => 'Homeroom Teacher'],
    'unit_leader'      => ['table' => 'unit_leaders',      'target_col' => 'unit_name',       'label' => 'Unit Leader'],
    'club_leader'      => ['table' => 'club_leaders',      'target_col' => 'club_name',       'label' => 'Club Leader'],
];

ancar:
$all_assignments = [];
foreach ($assignment_map as $type => $info) {
    try {
        $stmt = $pdo->query("
            SELECT a.id, a.{$info['target_col']} AS detail_name, a.assigned_at, u.first_name, u.last_name, u.username
            FROM {$info['table']} a
            JOIN users u ON a.teacher_id = u.id
            ORDER BY a.id DESC
        ");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $row['type_key'] = $type;
            $row['type_label'] = $info['label'];
            $all_assignments[] = $row;
        }
    } catch (PDOException $e) {}
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>School Administration - Entities & Role Assignments</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 30px; background: #f8f9fa; color: #333; }
        .card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); margin-bottom: 25px; }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; margin-top: 10px; }
        .form-group { display: flex; flex-direction: column; gap: 4px; }
        label { font-weight: 600; font-size: 0.85rem; color: #555; }
        input[type="text"], select { padding: 9px 12px; border: 1px solid #ccc; border-radius: 4px; font-size: 0.9rem; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; background: white; font-size: 0.9rem; }
        th, td { border: 1px solid #eee; padding: 10px 12px; text-align: left; }
        th { background: #f1f1f1; color: #555; font-weight: 600; }
        .btn { padding: 8px 14px; border: none; border-radius: 4px; color: white; cursor: pointer; font-weight: bold; font-size: 0.85rem; text-decoration: none; display: inline-block; }
        .btn-primary { background: #0066cc; }
        .btn-warning { background: #ff9800; color: #fff; }
        .btn-danger { background: #dc3545; }
        .btn-secondary { background: #6c757d; }
        .btn-sm { padding: 4px 8px; font-size: 0.8rem; }
        .badge { padding: 3px 8px; border-radius: 4px; font-size: 0.8rem; font-weight: bold; background: #e9ecef; }
        .alert { padding: 12px; border-radius: 4px; margin-bottom: 15px; font-weight: bold; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        
        /* Tabs navigation */
        .tabs { display: flex; gap: 10px; margin-bottom: 20px; border-bottom: 2px solid #ddd; padding-bottom: 10px; }
        .tab-btn { padding: 10px 16px; background: #e2e6ea; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; font-size: 0.9rem; text-decoration: none; color: #333; }
        .tab-btn.active { background: #0066cc; color: white; }
        .tab-content { display: none; }
        .tab-content.active { display: block; }
    </style>
</head>
<body>

    <div>
        <a href="dashboard.php" style="text-decoration: none; font-weight: bold; color: #0066cc;">&larr; Back to Dashboard</a>
        <h2 style="margin-top: 15px;">School Administration Panel</h2>
        <p style="color: #666; margin-top: -5px;">Manage Subjects, Clubs, Classes, and Staff Assignments</p>
    </div>

    <?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <!-- Navigation Tabs -->
    <div class="tabs">
        <a href="?tab=assignments" class="tab-btn <?= $active_tab === 'assignments' ? 'active' : '' ?>">Staff Role Assignments</a>
        <a href="?tab=classes" class="tab-btn <?= $active_tab === 'classes' ? 'active' : '' ?>">Manage Classes</a>
        <a href="?tab=clubs" class="tab-btn <?= $active_tab === 'clubs' ? 'active' : '' ?>">Manage Clubs (Culbe)</a>
        <a href="?tab=subjects" class="tab-btn <?= $active_tab === 'subjects' ? 'active' : '' ?>">Manage Subjects</a>
    </div>

    <!-- ================= TAB 1: STAFF ASSIGNMENTS ================= -->
    <div id="tab-assignments" class="tab-content <?= $active_tab === 'assignments' ? 'active' : '' ?>">
        <div class="card">
            <h3>Assign New Staff Leadership Role</h3>
            <form method="POST" action="?tab=assignments">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                <input type="hidden" name="form_type" value="assignment">
                <input type="hidden" name="action" value="assign_role">

                <div class="form-grid">
                    <div class="form-group">
                        <label for="assignment_type">Assignment Category:</label>
                        <select name="assignment_type" id="assignment_type" required onchange="handleCategoryChange(this.value)">
                            <option value="">-- Select Category --</option>
                            <option value="department_head">Department Head</option>
                            <option value="homeroom_teacher">Homeroom Teacher</option>
                            <option value="unit_leader">Unit Leader</option>
                            <option value="club_leader">Club Leader</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="teacher_id">Select Teacher:</label>
                        <select name="teacher_id" id="teacher_id" required>
                            <option value="">-- Select Teacher --</option>
                            <?php foreach ($teachers as $teacher): ?>
                                <option value="<?= $teacher['id'] ?>">
                                    <?= htmlspecialchars($teacher['first_name'] . ' ' . $teacher['last_name'] . ' (' . $teacher['username'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group" id="target_input_container">
                        <label for="target_value" id="target_label">Target Specification:</label>
                        <input type="text" name="target_value" id="target_value_text" class="dynamic-target" placeholder="Enter target value">
                        
                        <!-- Subject Dropdown -->
                        <select name="target_value" id="target_value_subject" class="dynamic-target" style="display:none;">
                            <option value="">-- Select Subject --</option>
                            <?php foreach ($subjects as $sub): ?>
                                <option value="<?= htmlspecialchars($sub['subject_name']) ?>"><?= htmlspecialchars($sub['subject_name']) ?></option>
                            <?php endforeach; ?>
                        </select>

                        <!-- Class Dropdown -->
                        <select name="target_value" id="target_value_class" class="dynamic-target" style="display:none;">
                            <option value="">-- Select Class --</option>
                            <?php foreach ($classes_list as $cls): 
                                $c_label = trim($cls['class_name'] . (!empty($cls['section']) ? ' - ' . $cls['section'] : ''));
                            ?>
                                <option value="<?= htmlspecialchars($c_label) ?>"><?= htmlspecialchars($c_label) ?></option>
                            <?php endforeach; ?>
                        </select>

                        <!-- Club Dropdown -->
                        <select name="target_value" id="target_value_club" class="dynamic-target" style="display:none;">
                            <option value="">-- Select Club --</option>
                            <?php foreach ($clubs as $club): ?>
                                <option value="<?= htmlspecialchars($club['clube_name']) ?>"><?= htmlspecialchars($club['clube_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div style="margin-top: 15px;">
                    <button type="submit" class="btn btn-primary">Assign Role</button>
                </div>
            </form>
        </div>

        <div class="card">
            <h3>Current Staff Leadership Roles</h3>
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Category</th>
                        <th>Staff Name</th>
                        <th>Assigned Target</th>
                        <th>Date Assigned</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($all_assignments)): ?>
                        <tr><td colspan="6" style="text-align: center; color: #777;">No staff role assignments found.</td></tr>
                    <?php else: ?>
                        <?php $i=1; foreach($all_assignments as $row): ?>
                        <tr>
                            <td><?= $i++ ?></td>
                            <td><span class="badge"><?= htmlspecialchars($row['type_label']) ?></span></td>
                            <td><strong><?= htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) ?></strong></td>
                            <td><?= htmlspecialchars($row['detail_name']) ?></td>
                            <td><?= date('M d, Y', strtotime($row['assigned_at'])) ?></td>
                            <td>
                                <form method="POST" action="?tab=assignments" onsubmit="return confirm('Remove assignment?');" style="display:inline;">
                                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                    <input type="hidden" name="form_type" value="assignment">
                                    <input type="hidden" name="action" value="delete_role">
                                    <input type="hidden" name="assignment_type" value="<?= $row['type_key'] ?>">
                                    <input type="hidden" name="record_id" value="<?= $row['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ================= TAB 2: CLASSES MANAGEMENT ================= -->
    <div id="tab-classes" class="tab-content <?= $active_tab === 'classes' ? 'active' : '' ?>">
        <div class="card">
            <h3>Manage Classes</h3>
            <?php 
                $edit_class = null;
                if (isset($_GET['edit_class_id'])) {
                    $stmt_ec = $pdo->prepare("SELECT * FROM classes WHERE id = ?");
                    $stmt_ec->execute([(int)$_GET['edit_class_id']]);
                    $edit_class = $stmt_ec->fetch(PDO::FETCH_ASSOC);
                }
            ?>
            <form method="POST" action="?tab=classes">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                <input type="hidden" name="form_type" value="class">
                <input type="hidden" name="class_action" value="<?= $edit_class ? 'edit' : 'add' ?>">
                <?php if ($edit_class): ?>
                    <input type="hidden" name="class_id" value="<?= $edit_class['id'] ?>">
                <?php endif; ?>

                <div class="form-grid">
                    <div class="form-group">
                        <label>Class Name:</label>
                        <input type="text" name="class_name" value="<?= htmlspecialchars($edit_class['class_name'] ?? '') ?>" placeholder="e.g. Grade 9" required>
                    </div>
                    <div class="form-group">
                        <label>Section:</label>
                        <input type="text" name="section" value="<?= htmlspecialchars($edit_class['section'] ?? '') ?>" placeholder="e.g. A">
                    </div>
                </div>
                <div style="margin-top: 15px;">
                    <button type="submit" class="btn btn-primary"><?= $edit_class ? 'Update Class' : 'Add Class' ?></button>
                    <?php if ($edit_class): ?>
                        <a href="?tab=classes" class="btn btn-secondary">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <div class="card">
            <h3>Class List</h3>
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Class Name</th>
                        <th>Section</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($classes_list)): ?>
                        <tr><td colspan="4" style="text-align: center; color: #777;">No classes found.</td></tr>
                    <?php else: ?>
                        <?php $i=1; foreach($classes_list as $cls): ?>
                        <tr>
                            <td><?= $i++ ?></td>
                            <td><?= htmlspecialchars($cls['class_name']) ?></td>
                            <td><?= htmlspecialchars($cls['section'] ?: '-') ?></td>
                            <td>
                                <a href="?tab=classes&edit_class_id=<?= $cls['id'] ?>" class="btn btn-warning btn-sm">Edit</a>
                                <form method="POST" action="?tab=classes" onsubmit="return confirm('Delete class?');" style="display:inline;">
                                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                    <input type="hidden" name="form_type" value="class">
                                    <input type="hidden" name="class_action" value="delete">
                                    <input type="hidden" name="class_id" value="<?= $cls['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ================= TAB 3: CLUBS MANAGEMENT (Table: culbe) ================= -->
    <div id="tab-clubs" class="tab-content <?= $active_tab === 'clubs' ? 'active' : '' ?>">
        <div class="card">
            <h3>Manage Clubs</h3>
            <?php 
                $edit_club = null;
                if (isset($_GET['edit_club_id'])) {
                    $stmt_ecl = $pdo->prepare("SELECT * FROM culbe WHERE id = ?");
                    $stmt_ecl->execute([(int)$_GET['edit_club_id']]);
                    $edit_club = $stmt_ecl->fetch(PDO::FETCH_ASSOC);
                }
            ?>
            <form method="POST" action="?tab=clubs">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                <input type="hidden" name="form_type" value="club">
                <input type="hidden" name="club_action" value="<?= $edit_club ? 'edit' : 'add' ?>">
                <?php if ($edit_club): ?>
                    <input type="hidden" name="club_id" value="<?= $edit_club['id'] ?>">
                <?php endif; ?>

                <div class="form-grid">
                    <div class="form-group">
                        <label>Club Name:</label>
                        <input type="text" name="clube_name" value="<?= htmlspecialchars($edit_club['clube_name'] ?? '') ?>" placeholder="e.g. Science Club" required>
                    </div>
                </div>
                <div style="margin-top: 15px;">
                    <button type="submit" class="btn btn-primary"><?= $edit_club ? 'Update Club' : 'Add Club' ?></button>
                    <?php if ($edit_club): ?>
                        <a href="?tab=clubs" class="btn btn-secondary">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <div class="card">
            <h3>Club List</h3>
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Club Name</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($clubs)): ?>
                        <tr><td colspan="3" style="text-align: center; color: #777;">No clubs found.</td></tr>
                    <?php else: ?>
                        <?php $i=1; foreach($clubs as $clb): ?>
                        <tr>
                            <td><?= $i++ ?></td>
                            <td><?= htmlspecialchars($clb['clube_name']) ?></td>
                            <td>
                                <a href="?tab=clubs&edit_club_id=<?= $clb['id'] ?>" class="btn btn-warning btn-sm">Edit</a>
                                <form method="POST" action="?tab=clubs" onsubmit="return confirm('Delete club?');" style="display:inline;">
                                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                    <input type="hidden" name="form_type" value="club">
                                    <input type="hidden" name="club_action" value="delete">
                                    <input type="hidden" name="club_id" value="<?= $clb['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ================= TAB 4: SUBJECTS MANAGEMENT ================= -->
    <div id="tab-subjects" class="tab-content <?= $active_tab === 'subjects' ? 'active' : '' ?>">
        <div class="card">
            <h3>Manage Subjects</h3>
            <?php 
                $edit_sub = null;
                if (isset($_GET['edit_subject_id'])) {
                    $stmt_es = $pdo->prepare("SELECT * FROM subject WHERE id = ?");
                    $stmt_es->execute([(int)$_GET['edit_subject_id']]);
                    $edit_sub = $stmt_es->fetch(PDO::FETCH_ASSOC);
                }
            ?>
            <form method="POST" action="?tab=subjects">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                <input type="hidden" name="form_type" value="subject">
                <input type="hidden" name="sub_action" value="<?= $edit_sub ? 'edit' : 'add' ?>">
                <?php if ($edit_sub): ?>
                    <input type="hidden" name="subject_id" value="<?= $edit_sub['id'] ?>">
                <?php endif; ?>

                <div class="form-grid">
                    <div class="form-group">
                        <label>Subject Name:</label>
                        <input type="text" name="subject_name" value="<?= htmlspecialchars($edit_sub['subject_name'] ?? '') ?>" placeholder="e.g. Mathematics" required>
                    </div>
                </div>
                <div style="margin-top: 15px;">
                    <button type="submit" class="btn btn-primary"><?= $edit_sub ? 'Update Subject' : 'Add Subject' ?></button>
                    <?php if ($edit_sub): ?>
                        <a href="?tab=subjects" class="btn btn-secondary">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <div class="card">
            <h3>Subject List</h3>
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Subject Name</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($subjects)): ?>
                        <tr><td colspan="3" style="text-align: center; color: #777;">No subjects found.</td></tr>
                    <?php else: ?>
                        <?php $i=1; foreach($subjects as $sb): ?>
                        <tr>
                            <td><?= $i++ ?></td>
                            <td><?= htmlspecialchars($sb['subject_name']) ?></td>
                            <td>
                                <a href="?tab=subjects&edit_subject_id=<?= $sb['id'] ?>" class="btn btn-warning btn-sm">Edit</a>
                                <form method="POST" action="?tab=subjects" onsubmit="return confirm('Delete subject?');" style="display:inline;">
                                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                    <input type="hidden" name="form_type" value="subject">
                                    <input type="hidden" name="sub_action" value="delete">
                                    <input type="hidden" name="subject_id" value="<?= $sb['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script>
        function handleCategoryChange(val) {
            const textInput = document.getElementById('target_value_text');
            const subInput = document.getElementById('target_value_subject');
            const classInput = document.getElementById('target_value_class');
            const clubInput = document.getElementById('target_value_club');
            const targetLabel = document.getElementById('target_label');

            // Hide and clear names
            [textInput, subInput, classInput, clubInput].forEach(el => {
                el.style.display = 'none';
                el.removeAttribute('name');
            });

            if (val === 'department_head') {
                targetLabel.innerText = "Select Department (Subject):";
                subInput.style.display = 'block';
                subInput.setAttribute('name', 'target_value');
            } else if (val === 'homeroom_teacher') {
                targetLabel.innerText = "Select Class:";
                classInput.style.display = 'block';
                classInput.setAttribute('name', 'target_value');
            } else if (val === 'club_leader') {
                targetLabel.innerText = "Select Club:";
                clubInput.style.display = 'block';
                clubInput.setAttribute('name', 'target_value');
            } else {
                targetLabel.innerText = "Target Specification:";
                textInput.style.display = 'block';
                textInput.setAttribute('name', 'target_value');
            }
        }
    </script>
</body>
</html>