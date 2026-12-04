<?php
// academic_terms.php - Academic Years & Terms Management
require_once 'config/db.php';
require_once 'includes/auth.php';

// Authorize academic administration and record management roles
authorize([
    'super_admin', 'admin', 'school_principal', 'vice_principal', 
    'unit_leader', 'record_office'
]);

$user_id   = $_SESSION['user_id'];
$user_role = $_SESSION['role'];
$msg       = '';
$error     = '';

// Handle Actions (Create Term / Set Active Term)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        die("CSRF verification failed.");
    }

    $action = $_POST['action'] ?? '';

    // Create New Academic Term
    if ($action === 'create_term') {
        $year_name  = trim($_POST['year_name'] ?? '');
        $term_name  = trim($_POST['term_name'] ?? '');
        $start_date = trim($_POST['start_date'] ?? '');
        $end_date   = trim($_POST['end_date'] ?? '');
        $is_active  = isset($_POST['is_active']) ? 1 : 0;

        if (!empty($year_name) && !empty($term_name) && !empty($start_date) && !empty($end_date)) {
            try {
                $pdo->beginTransaction();

                // If set as active, deactivate all other terms first
                if ($is_active === 1) {
                    $pdo->query("UPDATE academic_terms SET is_active = 0");
                }

                $stmt = $pdo->prepare("
                    INSERT INTO academic_terms (year_name, term_name, start_date, end_date, is_active)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->execute([$year_name, $term_name, $start_date, $end_date, $is_active]);

                $pdo->commit();
                $msg = "Academic term '{$term_name} ({$year_name})' created successfully.";
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = "Failed to create academic term: " . $e->getMessage();
            }
        } else {
            $error = "Please fill in all required term fields.";
        }
    }

    // Set Term as Active
    if ($action === 'set_active') {
        $term_id = (int)($_POST['term_id'] ?? 0);
        if ($term_id > 0) {
            try {
                $pdo->beginTransaction();
                $pdo->query("UPDATE academic_terms SET is_active = 0");
                
                $stmt = $pdo->prepare("UPDATE academic_terms SET is_active = 1 WHERE id = ?");
                $stmt->execute([$term_id]);

                $pdo->commit();
                $msg = "Active academic term updated successfully.";
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = "Failed to update active term: " . $e->getMessage();
            }
        }
    }
}

// Fetch all academic terms
$terms_stmt = $pdo->query("SELECT * FROM academic_terms ORDER BY start_date DESC");
$terms = $terms_stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Academic Terms Management</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 30px; background: #f8f9fa; color: #333; }
        .card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); margin-bottom: 25px; }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin-top: 15px; }
        .form-group { display: flex; flex-direction: column; gap: 5px; }
        label { font-weight: 600; font-size: 0.9rem; color: #555; }
        input[type="text"], input[type="date"], select { padding: 9px 12px; border: 1px solid #ccc; border-radius: 4px; font-size: 0.95rem; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; background: white; }
        th, td { border: 1px solid #eee; padding: 12px; text-align: left; }
        th { background: #f1f1f1; color: #555; font-weight: 600; }
        .btn { padding: 9px 16px; border: none; border-radius: 4px; color: white; cursor: pointer; font-weight: bold; font-size: 0.9rem; text-decoration: none; display: inline-block; }
        .btn-primary { background: #0066cc; }
        .btn-success { background: #28a745; }
        .btn-sm { padding: 5px 10px; font-size: 0.8rem; }
        .badge { padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; text-transform: uppercase; font-weight: bold; }
        .badge-active { background: #e8f5e9; color: #2e7d32; }
        .badge-inactive { background: #f5f5f5; color: #777; }
        .alert { padding: 12px; border-radius: 4px; margin-bottom: 15px; font-weight: bold; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
    </style>
</head>
<body>

    <div>
        <a href="dashboard.php" style="text-decoration: none; font-weight: bold; color: #0066cc;">&larr; Back to Dashboard</a>
        <h2 style="margin-top: 15px;">Academic Years & Terms Directory</h2>
    </div>

    <?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <!-- Add Academic Term Form -->
    <div class="card">
        <h3>Add New Academic Term</h3>
        <form method="POST" action="academic_terms.php">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <input type="hidden" name="action" value="create_term">

            <div class="form-grid">
                <div class="form-group">
                    <label for="year_name">Academic Year Name:</label>
                    <input type="text" name="year_name" id="year_name" placeholder="e.g., 2025/2026 or 2018 E.C." required>
                </div>

                <div class="form-group">
                    <label for="term_name">Term / Semester Name:</label>
                    <input type="text" name="term_name" id="term_name" placeholder="e.g., Semester 1, Quarter 2" required>
                </div>

                <div class="form-group">
                    <label for="start_date">Start Date:</label>
                    <input type="date" name="start_date" id="start_date" required>
                </div>

                <div class="form-group">
                    <label for="end_date">End Date:</label>
                    <input type="date" name="end_date" id="end_date" required>
                </div>
            </div>

            <div style="margin-top: 15px; display: flex; align-items: center; gap: 15px;">
                <label style="font-weight: normal; cursor: pointer; display: flex; align-items: center; gap: 6px;">
                    <input type="checkbox" name="is_active" value="1"> Set as current active term
                </label>
                <button type="submit" class="btn btn-primary" style="margin-left: auto;">Save Academic Term</button>
            </div>
        </form>
    </div>

    <!-- Academic Terms List Table -->
    <div class="card">
        <h3>Existing Academic Terms</h3>
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Academic Year</th>
                    <th>Term / Semester</th>
                    <th>Start Date</th>
                    <th>End Date</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($terms)): ?>
                    <tr>
                        <td colspan="7" style="text-align: center; color: #777;">No academic terms created yet.</td>
                    </tr>
                <?php else: ?>
                    <?php $count = 1; foreach ($terms as $term): ?>
                    <tr>
                        <td><?= $count++ ?></td>
                        <td><strong><?= htmlspecialchars($term['year_name']) ?></strong></td>
                        <td><?= htmlspecialchars($term['term_name']) ?></td>
                        <td><?= htmlspecialchars($term['start_date']) ?></td>
                        <td><?= htmlspecialchars($term['end_date']) ?></td>
                        <td>
                            <?php if ($term['is_active']): ?>
                                <span class="badge badge-active">Current Active</span>
                            <?php else: ?>
                                <span class="badge badge-inactive">Inactive</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!$term['is_active']): ?>
                                <form method="POST" action="academic_terms.php" style="display: inline;">
                                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                    <input type="hidden" name="action" value="set_active">
                                    <input type="hidden" name="term_id" value="<?= $term['id'] ?>">
                                    <button type="submit" class="btn btn-success btn-sm">Set Active</button>
                                </form>
                            <?php else: ?>
                                <span style="color: #2e7d32; font-weight: bold; font-size: 0.85rem;">Active</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

</body>
</html>