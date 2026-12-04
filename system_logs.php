<?php
// system_logs.php - Audit & Security Event Logging Interface
require_once 'config/db.php';
require_once 'includes/auth.php';

// Authorize system administrators
authorize(['super_admin', 'admin']);

$user_id   = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

// Filter inputs
$action_filter = trim($_GET['action_type'] ?? '');
$user_filter   = trim($_GET['user_search'] ?? '');
$date_from     = trim($_GET['date_from'] ?? '');
$date_to       = trim($_GET['date_to'] ?? '');

// Pagination settings
$page  = max(1, (int)($_GET['page'] ?? 1));
$limit = 25;
$offset = ($page - 1) * $limit;

// Query conditions
$where = ["1=1"];
$params = [];

if (!empty($action_filter)) {
    $where[] = "l.action = ?";
    $params[] = $action_filter;
}

if (!empty($user_filter)) {
    $where[] = "(u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR u.username LIKE ?)";
    $term = "%$user_filter%";
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
}

if (!empty($date_from)) {
    $where[] = "DATE(l.created_at) >= ?";
    $params[] = $date_from;
}

if (!empty($date_to)) {
    $where[] = "DATE(l.created_at) <= ?";
    $params[] = $date_to;
}

$where_clause = implode(" AND ", $where);

// Fetch Total Count for Pagination
$count_stmt = $pdo->prepare("
    SELECT COUNT(*) 
    FROM audit_logs l
    LEFT JOIN users u ON l.user_id = u.id
    WHERE {$where_clause}
");
$count_stmt->execute($params);
$total_rows = $count_stmt->fetchColumn();
$total_pages = ceil($total_rows / $limit);

// Fetch Log Entries
$sql = "
    SELECT l.*, u.username, u.first_name, u.last_name, u.role
    FROM audit_logs l
    LEFT JOIN users u ON l.user_id = u.id
    WHERE {$where_clause}
    ORDER BY l.created_at DESC
    LIMIT {$limit} OFFSET {$offset}
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

// Fetch distinct actions for filter dropdown
$distinct_actions = $pdo->query("SELECT DISTINCT action FROM audit_logs ORDER BY action ASC")->fetchAll(PDO::FETCH_COLUMN);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System & Security Audit Logs</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 30px; background: #f8f9fa; color: #333; }
        .card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); margin-bottom: 25px; }
        .filter-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 15px; margin-top: 15px; }
        .form-group { display: flex; flex-direction: column; gap: 5px; }
        label { font-weight: 600; font-size: 0.85rem; color: #555; }
        input[type="text"], input[type="date"], select { padding: 8px 12px; border: 1px solid #ccc; border-radius: 4px; font-size: 0.9rem; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; background: white; font-size: 0.9rem; }
        th, td { border: 1px solid #eee; padding: 10px 12px; text-align: left; }
        th { background: #f1f1f1; color: #555; font-weight: 600; }
        .btn { padding: 8px 16px; border: none; border-radius: 4px; color: white; cursor: pointer; font-weight: bold; font-size: 0.85rem; text-decoration: none; display: inline-block; }
        .btn-primary { background: #0066cc; }
        .btn-secondary { background: #6c757d; }
        .badge { padding: 3px 7px; border-radius: 4px; font-size: 0.75rem; text-transform: uppercase; font-weight: bold; }
        .badge-role { background: #e3f2fd; color: #0d47a1; }
        .pagination { display: flex; gap: 5px; margin-top: 15px; align-items: center; justify-content: space-between; }
        .page-link { padding: 6px 12px; border: 1px solid #ccc; border-radius: 4px; text-decoration: none; color: #333; font-size: 0.85rem; }
        .page-link.active { background: #0066cc; color: white; border-color: #0066cc; }
    </style>
</head>
<body>

    <div>
        <a href="dashboard.php" style="text-decoration: none; font-weight: bold; color: #0066cc;">&larr; Back to Dashboard</a>
        <h2 style="margin-top: 15px;">System & Security Audit Logs</h2>
    </div>

    <!-- Filters & Search Form -->
    <div class="card">
        <h3>Filter Log Entries</h3>
        <form method="GET" action="system_logs.php">
            <div class="filter-grid">
                <div class="form-group">
                    <label for="action_type">Action Category:</label>
                    <select name="action_type" id="action_type">
                        <option value="">-- All Actions --</option>
                        <?php foreach ($distinct_actions as $act): ?>
                            <option value="<?= htmlspecialchars($act) ?>" <?= $act === $action_filter ? 'selected' : '' ?>>
                                <?= htmlspecialchars(ucwords(str_replace('_', ' ', $act))) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="user_search">User Search:</label>
                    <input type="text" name="user_search" id="user_search" placeholder="Name, email, username..." value="<?= htmlspecialchars($user_filter) ?>">
                </div>

                <div class="form-group">
                    <label for="date_from">From Date:</label>
                    <input type="date" name="date_from" id="date_from" value="<?= htmlspecialchars($date_from) ?>">
                </div>

                <div class="form-group">
                    <label for="date_to">To Date:</label>
                    <input type="date" name="date_to" id="date_to" value="<?= htmlspecialchars($date_to) ?>">
                </div>
            </div>

            <div style="margin-top: 15px; display: flex; gap: 10px;">
                <button type="submit" class="btn btn-primary">Apply Filters</button>
                <a href="system_logs.php" class="btn btn-secondary">Reset Filters</a>
            </div>
        </form>
    </div>

    <!-- Audit Log Records Table -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
            <h3 style="margin: 0;">Log Records</h3>
            <span style="color: #666; font-size: 0.85rem;">Showing <?= min($total_rows, $offset + 1) ?> - <?= min($total_rows, $offset + $limit) ?> of <?= $total_rows ?> events</span>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Timestamp</th>
                    <th>User</th>
                    <th>Role</th>
                    <th>Action</th>
                    <th>IP Address</th>
                    <th>Details</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr>
                        <td colspan="6" style="text-align: center; color: #777;">No audit events matching criteria.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): 
                        $actor = $log['username'] ? htmlspecialchars($log['first_name'] . ' ' . $log['last_name']) . " (" . htmlspecialchars($log['username']) . ")" : 'System / Guest';
                    ?>
                    <tr>
                        <td style="white-space: nowrap;"><strong><?= htmlspecialchars($log['created_at']) ?></strong></td>
                        <td><?= $actor ?></td>
                        <td>
                            <?php if ($log['role']): ?>
                                <span class="badge badge-role"><?= htmlspecialchars(str_replace('_', ' ', $log['role'])) ?></span>
                            <?php else: ?>
                                <span style="color: #888;">N/A</span>
                            <?php endif; ?>
                        </td>
                        <td><code><?= htmlspecialchars($log['action']) ?></code></td>
                        <td style="font-family: monospace;"><?= htmlspecialchars($log['ip_address'] ?? '0.0.0.0') ?></td>
                        <td><?= htmlspecialchars($log['details'] ?? '-') ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Pagination Controls -->
        <?php if ($total_pages > 1): ?>
        <div class="pagination">
            <div>
                <?php if ($page > 1): ?>
                    <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>" class="page-link">&laquo; Previous</a>
                <?php endif; ?>
            </div>
            <div>
                <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                    <a href="?<?= http_build_query(array_merge($_GET, ['page' => $p])) ?>" class="page-link <?= $p === $page ? 'active' : '' ?>"><?= $p ?></a>
                <?php endfor; ?>
            </div>
            <div>
                <?php if ($page < $total_pages): ?>
                    <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>" class="page-link">Next &raquo;</a>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>

</body>
</html>