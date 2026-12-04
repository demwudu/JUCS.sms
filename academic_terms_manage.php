<?php
// academic_terms_manage.php - Management module for Academic Years and Semesters (School Principal / Admin)
session_start();
require_once 'config/db.php';
require_once 'includes/auth.php';

// 1. Role Authorization Check: Restrict strictly to school_principal, admin, and super_admin
$allowed_roles = ['school_principal', 'admin', 'super_admin'];
$user_role = $_SESSION['user']['role'] ?? ($_SESSION['user_role'] ?? $_SESSION['role'] ?? '');

$is_authorized = false;
if (function_exists('has_role')) {
    $is_authorized = has_role($allowed_roles);
} 
if (!$is_authorized && !empty($user_role)) {
    $is_authorized = in_array(strtolower($user_role), $allowed_roles, true);
}

if (!$is_authorized) {
    die("
        <div style='font-family: Arial, sans-serif; margin: 50px auto; max-width: 600px; padding: 20px; border: 1px solid #f5c6cb; background: #f8d7da; color: #721c24; border-radius: 6px;'>
            <h2>Access Denied</h2>
            <p>Access restricted: Only School Principals and Administrators can manage academic terms.</p>
            <p><small>Logged in role: <strong>" . htmlspecialchars($user_role ?: 'None') . "</strong></small></p>
            <a href='dashboard.php' style='color: #721c24; font-weight: bold;'>&larr; Return to Dashboard</a>
        </div>
    ");
}

$msg = '';
$error = '';

// 2. CRUD Action Handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['csrf_token']) && $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        die("CSRF validation failed.");
    }

    $action = $_POST['action'] ?? '';

    // ADD or EDIT Term
    if ($action === 'save_term') {
        $id            = (int)($_POST['term_id'] ?? 0);
        $year_code     = trim($_POST['year_code'] ?? '');
        $semester_code = trim($_POST['semester_code'] ?? '');
        $year_name     = trim($_POST['year_name'] ?? '');
        $term_name     = trim($_POST['term_name'] ?? '');
        $start_date    = $_POST['start_date'] ?? null;
        $end_date      = $_POST['end_date'] ?? null;
        $is_current    = isset($_POST['is_current']) ? 1 : 0;
        $is_active     = isset($_POST['is_active']) ? 1 : 0;

        if (empty($year_code) || empty($semester_code) || empty($year_name) || empty($term_name)) {
            $error = "All required text fields must be filled out.";
        } else {
            try {
                $pdo->beginTransaction();

                // If this term is set as current, reset other terms' is_current status
                if ($is_current === 1) {
                    $pdo->exec("UPDATE academic_terms SET is_current = 0");
                }

                if ($id > 0) {
                    // Update existing record
                    $stmt = $pdo->prepare("
                        UPDATE academic_terms 
                        SET year_code = ?, semester_code = ?, is_current = ?, year_name = ?, term_name = ?, start_date = ?, end_date = ?, is_active = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$year_code, $semester_code, $is_current, $year_name, $term_name, $start_date, $end_date, $is_active, $id]);
                    $msg = "Academic term successfully updated.";
                } else {
                    // Insert new record
                    $stmt = $pdo->prepare("
                        INSERT INTO academic_terms (year_code, semester_code, is_current, year_name, term_name, start_date, end_date, is_active, created_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $stmt->execute([$year_code, $semester_code, $is_current, $year_name, $term_name, $start_date, $end_date, $is_active]);
                    $msg = "New academic term successfully created.";
                }

                $pdo->commit();
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = "Database error: " . $e->getMessage();
            }
        }
    }

    // DELETE Term
    if ($action === 'delete_term') {
        $id = (int)($_POST['term_id'] ?? 0);
        if ($id > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM academic_terms WHERE id = ?");
                $stmt->execute([$id]);
                $msg = "Academic term successfully deleted.";
            } catch (Exception $e) {
                $error = "Failed to delete term (It may be linked to active attendance or grade records): " . $e->getMessage();
            }
        }
    }
}

// 3. Fetch All Academic Terms
try {
    $terms_stmt = $pdo->query("SELECT id, year_code, semester_code, is_current, year_name, term_name, start_date, end_date, is_active, created_at FROM academic_terms ORDER BY start_date DESC, id DESC");
    $terms = $terms_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $terms = [];
    $error = "Could not retrieve academic terms: " . $e->getMessage();
}

// Generate CSRF token if not set
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Academic Years & Semesters Management</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 30px; background: #f8f9fa; color: #333; }
        .card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); margin-bottom: 25px; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; background: white; font-size: 0.9rem; }
        th, td { border: 1px solid #eee; padding: 10px 12px; text-align: left; }
        th { background: #0066cc; color: white; font-weight: 600; }
        .btn { padding: 8px 14px; border: none; border-radius: 4px; color: white; cursor: pointer; font-weight: bold; font-size: 0.85rem; text-decoration: none; display: inline-block; }
        .btn-primary { background: #0066cc; }
        .btn-success { background: #28a745; }
        .btn-warning { background: #ff9800; }
        .btn-danger { background: #dc3545; }
        .btn-sm { padding: 4px 8px; font-size: 0.8rem; }
        .alert { padding: 12px; border-radius: 4px; margin-bottom: 15px; font-weight: bold; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .badge { padding: 4px 8px; border-radius: 4px; font-size: 0.75rem; font-weight: bold; }
        .badge-current { background: #d4edda; color: #155724; }
        .badge-active { background: #cce5ff; color: #004085; }
        .badge-inactive { background: #e2e8f0; color: #475569; }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); align-items: center; justify-content: center; }
        .modal-content { background: white; padding: 25px; border-radius: 8px; width: 480px; max-width: 90%; }
        input[type="text"], input[type="date"], select { width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; margin-top: 5px; margin-bottom: 12px; }
        .form-group label { font-weight: 600; font-size: 0.85rem; }
    </style>
</head>
<body>

    <div>
        <a href="dashboard.php" style="text-decoration: none; font-weight: bold; color: #0066cc;">&larr; Return to Dashboard</a>
        <h2 style="margin-top: 15px;">Academic Years & Semesters Management</h2>
        <p style="color: #666;">Authorized Principal Portal: Configure academic calendars, terms, and active session cycles.</p>
    </div>

    <?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
            <h3 style="margin: 0;">Registered Academic Terms</h3>
            <button class="btn btn-primary" onclick="openAddModal()">+ Add New Term</button>
        </div>

        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Year Name / Code</th>
                    <th>Term Name / Code</th>
                    <th>Duration</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($terms)): ?>
                    <tr><td colspan="6" style="text-align: center;">No academic terms recorded yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($terms as $t): ?>
                    <tr>
                        <td><?= $t['id'] ?></td>
                        <td>
                            <strong><?= htmlspecialchars($t['year_name']) ?></strong><br>
                            <small style="color: #666;">Code: <?= htmlspecialchars($t['year_code']) ?></small>
                        </td>
                        <td>
                            <strong><?= htmlspecialchars($t['term_name']) ?></strong><br>
                            <small style="color: #666;">Code: <?= htmlspecialchars($t['semester_code']) ?></small>
                        </td>
                        <td>
                            <small><?= htmlspecialchars($t['start_date'] ?? 'N/A') ?> to <?= htmlspecialchars($t['end_date'] ?? 'N/A') ?></small>
                        </td>
                        <td>
                            <?php if ($t['is_current'] == 1): ?>
                                <span class="badge badge-current">Current Term</span>
                            <?php endif; ?>
                            <?php if ($t['is_active'] == 1): ?>
                                <span class="badge badge-active">Active</span>
                            <?php else: ?>
                                <span class="badge badge-inactive">Inactive</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <button class="btn btn-warning btn-sm" onclick="openEditModal(<?= htmlspecialchars(json_encode($t), ENT_QUOTES, 'UTF-8') ?>)">Edit</button>
                            <form method="POST" action="academic_terms_manage.php" style="display:inline-block;" onsubmit="return confirm('Are you sure you want to delete this term?');">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                <input type="hidden" name="action" value="delete_term">
                                <input type="hidden" name="term_id" value="<?= $t['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Add/Edit Modal -->
    <div id="termModal" class="modal">
        <div class="modal-content">
            <h3 id="modalTitle">Add Academic Term</h3>
            <form method="POST" action="academic_terms_manage.php">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="hidden" name="action" value="save_term">
                <input type="hidden" name="term_id" id="term_id" value="0">

                <div class="form-group">
                    <label>Year Code (e.g., 2026):</label>
                    <input type="text" name="year_code" id="year_code" required placeholder="2026">
                </div>

                <div class="form-group">
                    <label>Year Name (e.g., 2026/2027 Academic Year):</label>
                    <input type="text" name="year_name" id="year_name" required placeholder="2026/2027 Academic Year">
                </div>

                <div class="form-group">
                    <label>Semester Code (e.g., SEM1, SEM2):</label>
                    <input type="text" name="semester_code" id="semester_code" required placeholder="SEM1">
                </div>

                <div class="form-group">
                    <label>Term Name (e.g., First Semester):</label>
                    <input type="text" name="term_name" id="term_name" required placeholder="First Semester">
                </div>

                <div class="form-group" style="display: flex; gap: 10px;">
                    <div style="flex: 1;">
                        <label>Start Date:</label>
                        <input type="date" name="start_date" id="start_date">
                    </div>
                    <div style="flex: 1;">
                        <label>End Date:</label>
                        <input type="date" name="end_date" id="end_date">
                    </div>
                </div>

                <div class="form-group" style="margin-top: 10px;">
                    <label><input type="checkbox" name="is_current" id="is_current" value="1"> Set as Current System Term</label>
                </div>

                <div class="form-group" style="margin-top: 5px;">
                    <label><input type="checkbox" name="is_active" id="is_active" value="1" checked> Active Status</label>
                </div>

                <div style="text-align: right; display: flex; gap: 10px; justify-content: flex-end; margin-top: 20px;">
                    <button type="button" class="btn btn-warning" onclick="closeModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Term</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openAddModal() {
            document.getElementById('modalTitle').innerText = "Add Academic Term";
            document.getElementById('term_id').value = "0";
            document.getElementById('year_code').value = "";
            document.getElementById('year_name').value = "";
            document.getElementById('semester_code').value = "";
            document.getElementById('term_name').value = "";
            document.getElementById('start_date').value = "";
            document.getElementById('end_date').value = "";
            document.getElementById('is_current').checked = false;
            document.getElementById('is_active').checked = true;
            document.getElementById('termModal').style.display = 'flex';
        }

        function openEditModal(term) {
            document.getElementById('modalTitle').innerText = "Edit Academic Term";
            document.getElementById('term_id').value = term.id;
            document.getElementById('year_code').value = term.year_code;
            document.getElementById('year_name').value = term.year_name;
            document.getElementById('semester_code').value = term.semester_code;
            document.getElementById('term_name').value = term.term_name;
            document.getElementById('start_date').value = term.start_date || '';
            document.getElementById('end_date').value = term.end_date || '';
            document.getElementById('is_current').checked = (term.is_current == 1);
            document.getElementById('is_active').checked = (term.is_active == 1);
            document.getElementById('termModal').style.display = 'flex';
        }

        function closeModal() {
            document.getElementById('termModal').style.display = 'none';
        }
    </script>
</body>
</html>