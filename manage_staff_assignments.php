<?php
// manage_staff_assignments.php - Role Assignment Panel for Principal and Vice Principal
require_once 'config/db.php';
require_once 'includes/auth.php';

// Restrict access strictly to School Principal, Vice Principal, and Admins
authorize(['school_principal', 'vice_principal', 'admin', 'super_admin']);

$msg = '';
$error = '';
$edit_data = null;

// Helper function to resolve role_id by role_name strictly
function getRoleIdByName(PDO $pdo, string $roleName): ?int {
    $stmt = $pdo->prepare("SELECT id FROM roles WHERE LOWER(role_name) = LOWER(?) LIMIT 1");
    $stmt->execute([$roleName]);
    $id = $stmt->fetchColumn();
    return $id !== false ? (int)$id : null;
}

$teacher_role_id = getRoleIdByName($pdo, 'teacher');

// Maps dynamic assignment types to database tables & columns
$assignment_map = [
    'department_head'  => ['table' => 'department_heads',  'target_col' => 'department_name', 'label' => 'Department Head'],
    'homeroom_teacher' => ['table' => 'homeroom_teachers', 'target_col' => 'grade_section',   'label' => 'Homeroom Teacher'],
    'unit_leader'      => ['table' => 'unit_leaders',      'target_col' => 'unit_name',       'label' => 'Unit Leader'],
    'club_leader'      => ['table' => 'club_leaders',      'target_col' => 'club_name',       'label' => 'Club Leader'],
];

// Fetch subjects list for Department selection
$subjects = [];
try {
    $sub_stmt = $pdo->query("SELECT id, subject_name FROM subject WHERE 1");
    $subjects = $sub_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Handle error if subject table doesn't exist yet
}

// Fetch clubs list for Club Leader selection
$clubs = [];
try {
    $club_stmt = $pdo->query("SELECT id, clube_name FROM culbe WHERE 1");
    $clubs = $club_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Handle error if culbe table doesn't exist yet
}

// Fetch classes list for Homeroom Teacher selection
$classes_list = [];
try {
    $class_stmt = $pdo->query("SELECT `id`, `class_name`, `section` FROM `classes` WHERE 1");
    $classes_list = $class_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Handle error if classes table doesn't exist yet
}

// 1. Handle GET request for Editing an existing record
if (isset($_GET['action']) && $_GET['action'] === 'edit' && !empty($_GET['type']) && !empty($_GET['id'])) {
    $type = $_GET['type'];
    $edit_id = (int)$_GET['id'];

    if (isset($assignment_map[$type])) {
        $table = $assignment_map[$type]['table'];
        $stmt = $pdo->prepare("SELECT * FROM {$table} WHERE id = ?");
        $stmt->execute([$edit_id]);
        $edit_data = $stmt->fetch();
        
        if ($edit_data) {
            $edit_data['assignment_type'] = $type;
        } else {
            $error = "Assignment record not found.";
        }
    }
}

// 2. Handle POST Submissions (Assign, Update, Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['csrf_token']) && $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        die("CSRF token validation failed.");
    }

    $action           = $_POST['action'] ?? '';
    $assignment_type = $_POST['assignment_type'] ?? '';

    if (!isset($assignment_map[$assignment_type])) {
        $error = "Invalid assignment type selected.";
    } else {
        $table      = $assignment_map[$assignment_type]['table'];
        $target_col = $assignment_map[$assignment_type]['target_col'];
        $label      = $assignment_map[$assignment_type]['label'];

        // ACTION: Add / Save New Assignment
        if ($action === 'assign_role') {
            $teacher_id   = (int)($_POST['teacher_id'] ?? 0);
            $target_value = trim($_POST['target_value'] ?? '');
            $section_val  = trim($_POST['section'] ?? ''); 

            // If department_head, resolve name from subjects list if matched
            if ($assignment_type === 'department_head') {
                foreach ($subjects as $sub) {
                    if ($sub['id'] == $target_value || $sub['subject_name'] === $target_value) {
                        $target_value = $sub['subject_name'];
                        break;
                    }
                }
            }

            // If club_leader, resolve name from clubs list if matched
            if ($assignment_type === 'club_leader') {
                foreach ($clubs as $club) {
                    if ($club['id'] == $target_value || $club['clube_name'] === $target_value) {
                        $target_value = $club['clube_name'];
                        break;
                    }
                }
            }

            // If homeroom_teacher, combine class_name and section if needed or format nicely
            if ($assignment_type === 'homeroom_teacher') {
                foreach ($classes_list as $cls) {
                    $formatted_class = trim($cls['class_name'] . (!empty($cls['section']) ? ' - ' . $cls['section'] : ''));
                    if ($cls['id'] == $target_value || $formatted_class === $target_value || $cls['class_name'] === $target_value) {
                        $target_value = $formatted_class;
                        break;
                    }
                }
            }

            if ($teacher_id > 0 && !empty($target_value)) {
                try {
                    $stmt = $pdo->prepare("INSERT INTO {$table} (teacher_id, {$target_col}, assigned_at) VALUES (?, ?, NOW())");
                    $stmt->execute([$teacher_id, $target_value]);
                    $msg = "{$label} assignment created successfully.";
                } catch (PDOException $e) {
                    if ($e->getCode() == 23000) {
                        $error = "The value '{$target_value}' is already assigned or duplicate entry.";
                    } else {
                        $error = "Failed to assign role: " . $e->getMessage();
                    }
                }
            } else {
                $error = "Please select a teacher and provide assignment details.";
            }
        }

        // ACTION: Update Assignment
        if ($action === 'update_role') {
            $record_id    = (int)($_POST['record_id'] ?? 0);
            $teacher_id   = (int)($_POST['teacher_id'] ?? 0);
            $target_value = trim($_POST['target_value'] ?? '');

            if ($assignment_type === 'department_head') {
                foreach ($subjects as $sub) {
                    if ($sub['id'] == $target_value || $sub['subject_name'] === $target_value) {
                        $target_value = $sub['subject_name'];
                        break;
                    }
                }
            }

            if ($assignment_type === 'club_leader') {
                foreach ($clubs as $club) {
                    if ($club['id'] == $target_value || $club['clube_name'] === $target_value) {
                        $target_value = $club['clube_name'];
                        break;
                    }
                }
            }

            if ($assignment_type === 'homeroom_teacher') {
                foreach ($classes_list as $cls) {
                    $formatted_class = trim($cls['class_name'] . (!empty($cls['section']) ? ' - ' . $cls['section'] : ''));
                    if ($cls['id'] == $target_value || $formatted_class === $target_value || $cls['class_name'] === $target_value) {
                        $target_value = $formatted_class;
                        break;
                    }
                }
            }

            if ($record_id > 0 && $teacher_id > 0 && !empty($target_value)) {
                try {
                    $stmt = $pdo->prepare("UPDATE {$table} SET teacher_id = ?, {$target_col} = ? WHERE id = ?");
                    $stmt->execute([$teacher_id, $target_value, $record_id]);
                    $msg = "{$label} assignment updated successfully.";
                    $edit_data = null; 
                } catch (Exception $e) {
                    $error = "Failed to update role assignment: " . $e->getMessage();
                }
            } else {
                $error = "Required details missing for updating record.";
            }
        }

        // ACTION: Delete Assignment
        if ($action === 'delete_role') {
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

// 3. Fetch Teachers List for Selection
$teachers = [];
if ($teacher_role_id) {
    $stmt = $pdo->prepare("SELECT id, first_name, last_name, username FROM users WHERE role_id = ? ORDER BY first_name ASC");
    $stmt->execute([$teacher_role_id]);
    $teachers = $stmt->fetchAll();
}

// 4. Fetch Active Assignments Across All Categories
$all_assignments = [];
foreach ($assignment_map as $type => $info) {
    $table      = $info['table'];
    $target_col = $info['target_col'];
    $label      = $info['label'];

    try {
        $stmt = $pdo->query("
            SELECT a.id, a.{$target_col} AS detail_name, a.{$target_col} AS raw_target_value, a.assigned_at, u.first_name, u.last_name, u.username
            FROM {$table} a
            JOIN users u ON a.teacher_id = u.id
            ORDER BY a.id DESC
        ");
        $rows = $stmt->fetchAll();
        foreach ($rows as $row) {
            $row['type_key']   = $type;
            $row['type_label'] = $label;
            $all_assignments[] = $row;
        }
    } catch (PDOException $e) {
        // Table might not exist yet
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Role Assignment Panel - Principal & Vice Principal</title>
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
        .btn-warning { background: #ff9800; }
        .btn-danger { background: #dc3545; }
        .btn-secondary { background: #6c757d; }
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
        <h2 style="margin-top: 15px;">Staff Leadership & Role Assignment</h2>
        <p style="color: #666; margin-top: -5px;">Managed by Principal & Vice Principal</p>
    </div>

    <?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <!-- Assignment Form Card (Supports both Add and Edit) -->
    <div class="card">
        <h3><?= $edit_data ? 'Edit Role Assignment (' . htmlspecialchars($assignment_map[$edit_data['assignment_type']]['label']) . ')' : 'Assign New Staff Leadership Role' ?></h3>
        <form method="POST" action="manage_staff_assignments.php">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
            <input type="hidden" name="action" value="<?= $edit_data ? 'update_role' : 'assign_role' ?>">
            
            <?php if ($edit_data): ?>
                <input type="hidden" name="assignment_type" value="<?= htmlspecialchars($edit_data['assignment_type']) ?>">
                <input type="hidden" name="record_id" value="<?= $edit_data['id'] ?>">
            <?php endif; ?>

            <div class="form-grid">
                <?php if (!$edit_data): ?>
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
                <?php endif; ?>

                <div class="form-group">
                    <label for="teacher_id">Select Teacher:</label>
                    <select name="teacher_id" id="teacher_id" required>
                        <option value="">-- Select Teacher --</option>
                        <?php foreach ($teachers as $teacher): ?>
                            <option value="<?= $teacher['id'] ?>" <?= (($edit_data['teacher_id'] ?? 0) == $teacher['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($teacher['first_name'] . ' ' . $teacher['last_name'] . ' (' . $teacher['username'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Dynamic Target Input Field Container -->
                <div class="form-group" id="target_input_container">
                    <label for="target_value" id="target_label">Target Name / Department / Class:</label>
                    
                    <!-- Text Input (Default for Unit) -->
                    <input type="text" name="target_value" id="target_value_text" class="dynamic-target-field" value="<?= htmlspecialchars($edit_data['unit_name'] ?? '') ?>" placeholder="e.g. Unit 1">
                    
                    <!-- Dropdown Select (For Department Head / Subjects) -->
                    <select name="target_value" id="target_value_select" class="dynamic-target-field" style="display:none;">
                        <option value="">-- Select Subject/Department --</option>
                        <?php 
                        $current_val = $edit_data['department_name'] ?? '';
                        foreach ($subjects as $sub): 
                        ?>
                            <option value="<?= htmlspecialchars($sub['subject_name']) ?>" <?= ($current_val === $sub['subject_name']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($sub['subject_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <!-- Dropdown Select (For Homeroom Teacher / Classes) -->
                    <select name="target_value" id="target_value_class_select" class="dynamic-target-field" style="display:none;">
                        <option value="">-- Select Class & Section --</option>
                        <?php 
                        $current_class_val = $edit_data['grade_section'] ?? '';
                        foreach ($classes_list as $cls): 
                            $class_label = trim($cls['class_name'] . (!empty($cls['section']) ? ' - ' . $cls['section'] : ''));
                        ?>
                            <option value="<?= htmlspecialchars($class_label) ?>" <?= ($current_class_val === $class_label) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($class_label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <!-- Dropdown Select (For Club Leader / Clubs) -->
                    <select name="target_value" id="target_value_club_select" class="dynamic-target-field" style="display:none;">
                        <option value="">-- Select Club --</option>
                        <?php 
                        $current_club_val = $edit_data['club_name'] ?? '';
                        foreach ($clubs as $club): 
                        ?>
                            <option value="<?= htmlspecialchars($club['clube_name']) ?>" <?= ($current_club_val === $club['clube_name']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($club['clube_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div style="margin-top: 15px;">
                <button type="submit" class="btn btn-primary"><?= $edit_data ? 'Update Assignment' : 'Assign Role' ?></button>
                <?php if ($edit_data): ?>
                    <a href="manage_staff_assignments.php" class="btn btn-secondary">Cancel Edit</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Assignments List Table -->
    <div class="card">
        <h3>Current Staff Leadership Roles</h3>
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Category</th>
                    <th>Assigned Staff</th>
                    <th>Target Entity / Department / Section</th>
                    <th>Date Assigned</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($all_assignments)): ?>
                    <tr>
                        <td colspan="6" style="text-align: center; color: #777;">No staff role assignments found.</td>
                    </tr>
                <?php else: ?>
                    <?php $count = 1; foreach ($all_assignments as $row): ?>
                    <tr>
                        <td><?= $count++ ?></td>
                        <td><span class="badge"><?= htmlspecialchars($row['type_label']) ?></span></td>
                        <td><strong><?= htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) ?></strong> (<code><?= htmlspecialchars($row['username']) ?></code>)</td>
                        <td><strong><?= htmlspecialchars($row['detail_name']) ?></strong></td>
                        <td><?= !empty($row['assigned_at']) ? htmlspecialchars(date('M d, Y', strtotime($row['assigned_at']))) : 'N/A' ?></td>
                        <td style="white-space: nowrap;">
                            <a href="manage_staff_assignments.php?action=edit&type=<?= $row['type_key'] ?>&id=<?= $row['id'] ?>" class="btn btn-warning btn-sm">Edit</a>

                            <form method="POST" action="manage_staff_assignments.php" style="display: inline;" onsubmit="return confirm('Are you sure you want to remove this assignment?');">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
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

    <script>
        function handleCategoryChange(val) {
            const textInput = document.getElementById('target_value_text');
            const selectInput = document.getElementById('target_value_select');
            const classSelectInput = document.getElementById('target_value_class_select');
            const clubSelectInput = document.getElementById('target_value_club_select');
            const targetLabel = document.getElementById('target_label');

            // Reset inputs display states and names
            textInput.style.display = 'none';
            textInput.removeAttribute('name');
            selectInput.style.display = 'none';
            selectInput.removeAttribute('name');
            classSelectInput.style.display = 'none';
            classSelectInput.removeAttribute('name');
            clubSelectInput.style.display = 'none';
            clubSelectInput.removeAttribute('name');

            // Handle Field based on Category selection
            if (val === 'department_head') {
                targetLabel.innerText = "Select Department (Subject):";
                selectInput.style.display = 'block';
                selectInput.setAttribute('name', 'target_value');
            } else if (val === 'homeroom_teacher') {
                targetLabel.innerText = "Select Class / Section:";
                classSelectInput.style.display = 'block';
                classSelectInput.setAttribute('name', 'target_value');
            } else if (val === 'club_leader') {
                targetLabel.innerText = "Select Club:";
                clubSelectInput.style.display = 'block';
                clubSelectInput.setAttribute('name', 'target_value');
            } else {
                targetLabel.innerText = "Target Name (Class / Unit / Club):";
                textInput.style.display = 'block';
                textInput.setAttribute('name', 'target_value');
            }
        }

        // Trigger on load if editing an existing record
        window.addEventListener('DOMContentLoaded', () => {
            const editTypeSelect = document.getElementById('assignment_type');
            if (editTypeSelect && editTypeSelect.value) {
                handleCategoryChange(editTypeSelect.value);
            } else {
                <?php if ($edit_data): ?>
                handleCategoryHeaderState("<?= $edit_data['assignment_type'] ?>");
                <?php endif; ?>
            }
        });

        function handleCategoryHeaderState(val) {
            const textInput = document.getElementById('target_value_text');
            const selectInput = document.getElementById('target_value_select');
            const classSelectInput = document.getElementById('target_value_class_select');
            const clubSelectInput = document.getElementById('target_value_club_select');
            const targetLabel = document.getElementById('target_label');
            
            textInput.style.display = 'none';
            textInput.removeAttribute('name');
            selectInput.style.display = 'none';
            selectInput.removeAttribute('name');
            classSelectInput.style.display = 'none';
            classSelectInput.removeAttribute('name');
            clubSelectInput.style.display = 'none';
            clubSelectInput.removeAttribute('name');

            if (val === 'department_head') {
                targetLabel.innerText = "Select Department (Subject):";
                selectInput.style.display = 'block';
                selectInput.setAttribute('name', 'target_value');
            } else if (val === 'homeroom_teacher') {
                targetLabel.innerText = "Select Class / Section:";
                classSelectInput.style.display = 'block';
                classSelectInput.setAttribute('name', 'target_value');
            } else if (val === 'club_leader') {
                targetLabel.innerText = "Select Club:";
                clubSelectInput.style.display = 'block';
                clubSelectInput.setAttribute('name', 'target_value');
            } else {
                targetLabel.innerText = "Target Name (Class / Unit / Club):";
                textInput.style.display = 'block';
                textInput.setAttribute('name', 'target_value');
            }
        }
    </script>
</body>
</html>