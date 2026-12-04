<?php
// approve_mark_edit_request.php - Review, Approve, or Reject Teacher Mark Edit & Delete Requests
require_once 'config/db.php';
require_once 'includes/auth.php';

authorize(['school_principal', 'vice_principal', 'department_head', 'admin', 'super_admin']);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
if (!function_exists('verify_csrf')) {
    function verify_csrf(string $token): bool {
        return hash_equals($_SESSION['csrf_token'] ?? '', $token);
    }
}

$current_user_id = (int)($_SESSION['user']['id'] ?? ($_SESSION['user_id'] ?? 0));
if ($current_user_id > 0) {
    $chk_u = $pdo->prepare("SELECT id FROM `users` WHERE `id` = ? LIMIT 1");
    $chk_u->execute([$current_user_id]);
    if (!$chk_u->fetchColumn()) {
        $current_user_id = 0;
    }
}

$msg = '';
$error = '';

// Ensure mark_edit_requests table exists if not yet created
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `mark_edit_requests` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `mark_id` INT UNSIGNED DEFAULT NULL,
            `student_id` INT UNSIGNED NOT NULL,
            `subject_id` INT UNSIGNED NOT NULL,
            `teacher_id` INT UNSIGNED NOT NULL,
            `old_score` DECIMAL(6,2) DEFAULT NULL,
            `new_score` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
            `reason` TEXT,
            `status` ENUM('Pending', 'Approved', 'Rejected') NOT NULL DEFAULT 'Pending',
            `review_note` VARCHAR(255) DEFAULT NULL,
            `reviewed_by` INT UNSIGNED DEFAULT NULL,
            `reviewed_at` DATETIME DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY `idx_mer_status` (`status`),
            KEY `idx_mer_mark` (`mark_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
} catch (PDOException $e) {
    // Table may already exist with custom columns
}

// Inspect columns of mark_edit_requests and marks so queries stay compatible
$req_cols = [];
try {
    $req_cols = $pdo->query("SHOW COLUMNS FROM `mark_edit_requests`")->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    $error = "Could not inspect mark_edit_requests table: " . $e->getMessage();
}

$marks_cols = [];
if ($error === '') {
    try {
        $marks_cols = $pdo->query("SHOW COLUMNS FROM `marks`")->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        $error = "Could not inspect marks table: " . $e->getMessage();
    }
}

$has_req_col   = static fn(string $c): bool => in_array($c, $req_cols, true);
$has_marks_col = static fn(string $c): bool => in_array($c, $marks_cols, true);

// Detect actual column names in mark_edit_requests
$teacher_col = null;
foreach (['teacher_id', 'requested_by', 'user_id', 'created_by', 'staff_id'] as $cand) {
    if ($has_req_col($cand)) {
        $teacher_col = $cand;
        break;
    }
}

$old_score_candidates = ['old_score', 'previous_score', 'current_score', 'old_mark', 'previous_mark', 'current_mark'];
$new_score_candidates = ['new_score', 'requested_score', 'updated_score', 'proposed_score', 'edited_score', 'new_mark', 'requested_mark', 'score', 'marks'];
$reason_candidates    = ['reason', 'justification', 'notes', 'comment', 'description'];

$old_score_col = null;
foreach ($old_score_candidates as $cand) {
    if ($has_req_col($cand)) {
        $old_score_col = $cand;
        break;
    }
}

$new_score_col = null;
foreach ($new_score_candidates as $cand) {
    if ($has_req_col($cand)) {
        $new_score_col = $cand;
        break;
    }
}

$reason_col = null;
foreach ($reason_candidates as $cand) {
    if ($has_req_col($cand)) {
        $reason_col = $cand;
        break;
    }
}

// Helper to detect whether a request row is a mark deletion request
$is_delete_request = static function (array $row) use ($reason_col): bool {
    $reason_txt = trim((string)($reason_col && isset($row[$reason_col]) ? $row[$reason_col] : ($row['reason'] ?? '')));
    $action_type = strtolower(trim((string)($row['action_type'] ?? '')));
    $req_type = strtolower(trim((string)($row['request_type'] ?? '')));

    return stripos($reason_txt, '[DELETE REQUEST]') === 0
        || in_array($action_type, ['delete', 'delete_mark', 'remove'], true)
        || in_array($req_type, ['delete', 'delete_mark', 'remove'], true);
};

// Helper to extract the requested score from any matching column in a request row
$extract_new_score = static function (array $row) use ($new_score_col, $new_score_candidates): ?float {
    if ($new_score_col && isset($row[$new_score_col]) && $row[$new_score_col] !== '' && is_numeric($row[$new_score_col])) {
        return (float)$row[$new_score_col];
    }
    foreach ($new_score_candidates as $cand) {
        if (isset($row[$cand]) && $row[$cand] !== '' && is_numeric($row[$cand])) {
            return (float)$row[$cand];
        }
    }
    return null;
};

// Detect score and max_score column names in marks table
$mark_score_col = $has_marks_col('score') ? 'score' : ($has_marks_col('marks') ? 'marks' : ($has_marks_col('total_score') ? 'total_score' : 'score'));
$mark_max_col   = $has_marks_col('max_score') ? 'max_score' : null;

// Handle POST: Approve or Reject a mark edit/delete request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === '') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        die("CSRF token validation failed.");
    }

    $decision    = strtolower(trim($_POST['decision'] ?? ''));
    $request_id  = (int)($_POST['request_id'] ?? 0);
    $review_note = trim($_POST['review_note'] ?? '');

    if ($request_id <= 0 || !in_array($decision, ['approve', 'reject'], true)) {
        $error = "Invalid request selection or decision.";
    } else {
        try {
            $pdo->beginTransaction();

            $sel = $pdo->prepare("SELECT * FROM `mark_edit_requests` WHERE `id` = ? FOR UPDATE");
            $sel->execute([$request_id]);
            $req = $sel->fetch(PDO::FETCH_ASSOC);

            if (!$req) {
                throw new RuntimeException("Mark request #{$request_id} was not found.");
            }

            $current_status = strtolower(trim((string)($req['status'] ?? 'pending')));
            if ($current_status !== '' && $current_status !== 'pending') {
                throw new RuntimeException("Request #{$request_id} has already been processed ({$req['status']}).");
            }

            $is_delete = $is_delete_request($req);

            if ($decision === 'approve') {
                $resolved_score = $extract_new_score($req);
                if ($resolved_score === null && isset($_POST['override_score']) && trim((string)$_POST['override_score']) !== '' && is_numeric($_POST['override_score'])) {
                    $resolved_score = (float)$_POST['override_score'];
                }

                if (!$is_delete && ($resolved_score === null || $resolved_score < 0)) {
                    throw new RuntimeException(
                        "Invalid or missing requested score on request #{$request_id}. Enter a valid score in the approval box or click Reject."
                    );
                }

                $new_score  = $resolved_score ?? 0.0;
                $mark_id    = (int)($req['mark_id'] ?? 0);
                $student_id = (int)($req['student_id'] ?? 0);
                $subject_id = (int)($req['subject_id'] ?? 0);

                if ($mark_id > 0) {
                    if ($mark_max_col && !$is_delete) {
                        $m_chk = $pdo->prepare("SELECT `{$mark_max_col}` FROM `marks` WHERE `id` = ? LIMIT 1");
                        $m_chk->execute([$mark_id]);
                        $max_s = $m_chk->fetchColumn();
                        if ($max_s !== false && is_numeric($max_s) && $new_score > (float)$max_s) {
                            throw new RuntimeException("Requested score ({$new_score}) exceeds max score ({$max_s}).");
                        }
                    }

                    if ($is_delete) {
                        $del = $pdo->prepare("DELETE FROM `marks` WHERE `id` = ?");
                        $del->execute([$mark_id]);
                        if ($del->rowCount() === 0) {
                            throw new RuntimeException("Target mark record #{$mark_id} could not be deleted (it may already have been removed).");
                        }
                        $final_status = 'Approved';
                        $msg = "Mark delete request #{$request_id} approved and mark record #{$mark_id} deleted.";
                    } else {
                        $upd_sql = "UPDATE `marks` SET `{$mark_score_col}` = ?";
                        $upd_params = [$new_score];
                        if ($has_marks_col('updated_at')) {
                            $upd_sql .= ", `updated_at` = NOW()";
                        }
                        $upd_sql .= " WHERE `id` = ?";
                        $upd_params[] = $mark_id;

                        $upd = $pdo->prepare($upd_sql);
                        $upd->execute($upd_params);

                        $final_status = 'Approved';
                        $msg = "Mark edit request #{$request_id} approved and score updated to {$new_score}.";
                    }
                } elseif ($student_id > 0 && $subject_id > 0) {
                    if ($is_delete) {
                        $del_sql = "DELETE FROM `marks` WHERE `student_id` = ? AND `subject_id` = ?";
                        $del_params = [$student_id, $subject_id];
                        if ($has_req_col('term_id') && $has_marks_col('term_id') && !empty($req['term_id'])) {
                            $del_sql .= " AND `term_id` = ?";
                            $del_params[] = (int)$req['term_id'];
                        }
                        if ($has_req_col('assessment_type') && $has_marks_col('assessment_type') && !empty($req['assessment_type'])) {
                            $del_sql .= " AND `assessment_type` = ?";
                            $del_params[] = (string)$req['assessment_type'];
                        }
                        $del = $pdo->prepare($del_sql);
                        $del->execute($del_params);
                        if ($del->rowCount() === 0) {
                            throw new RuntimeException("Matching mark record could not be deleted for request #{$request_id}.");
                        }
                        $final_status = 'Approved';
                        $msg = "Mark delete request #{$request_id} approved and matching mark record(s) deleted.";
                    } else {
                        $upd_sql = "UPDATE `marks` SET `{$mark_score_col}` = ?";
                        $upd_params = [$new_score];
                        if ($has_marks_col('updated_at')) {
                            $upd_sql .= ", `updated_at` = NOW()";
                        }
                        $upd_sql .= " WHERE `student_id` = ? AND `subject_id` = ?";
                        $upd_params[] = $student_id;
                        $upd_params[] = $subject_id;
                        if ($has_req_col('term_id') && $has_marks_col('term_id') && !empty($req['term_id'])) {
                            $upd_sql .= " AND `term_id` = ?";
                            $upd_params[] = (int)$req['term_id'];
                        }
                        if ($has_req_col('assessment_type') && $has_marks_col('assessment_type') && !empty($req['assessment_type'])) {
                            $upd_sql .= " AND `assessment_type` = ?";
                            $upd_params[] = (string)$req['assessment_type'];
                        }

                        $upd = $pdo->prepare($upd_sql);
                        $upd->execute($upd_params);

                        $final_status = 'Approved';
                        $msg = "Mark edit request #{$request_id} approved and score updated to {$new_score}.";
                    }
                } else {
                    throw new RuntimeException("Missing mark identifier on request #{$request_id}.");
                }
            } else {
                $final_status = 'Rejected';
                $msg = $is_delete
                    ? "Mark delete request #{$request_id} rejected. Mark record remains unchanged."
                    : "Mark edit request #{$request_id} rejected. Original mark remains unchanged.";
            }

            // Update request status and reviewer metadata
            $req_set = ["`status` = ?"];
            $req_params = [$final_status];

            if ($has_req_col('review_note')) {
                $req_set[] = "`review_note` = ?";
                $req_params[] = ($review_note !== '' ? $review_note : null);
            }
            if ($has_req_col('reviewed_by')) {
                $req_set[] = "`reviewed_by` = ?";
                $req_params[] = ($current_user_id > 0 ? $current_user_id : null);
            }
            if ($has_req_col('reviewed_at')) {
                $req_set[] = "`reviewed_at` = NOW()";
            }
            $req_params[] = $request_id;

            $req_upd = $pdo->prepare("UPDATE `mark_edit_requests` SET " . implode(', ', $req_set) . " WHERE `id` = ?");
            $req_upd->execute($req_params);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = "Failed to process request: " . $e->getMessage();
        }
    }
}

// Filter by status tab (`pending`, `approved`, `rejected`, `all`)
$filter_status = strtolower(trim($_GET['status'] ?? 'pending'));
if (!in_array($filter_status, ['pending', 'approved', 'rejected', 'all'], true)) {
    $filter_status = 'pending';
}

// Resolve subject name source (`teacher_subjects` first, falling back to `subjects` if present)
$sub_join_sql = "";
$sub_select_sql = "NULL AS subject_name";
$ts_cols = [];
try {
    $ts_cols = $pdo->query("SHOW COLUMNS FROM `teacher_subjects`")->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    $ts_cols = [];
}

if (in_array('subject_id', $ts_cols, true) && in_array('subject_name', $ts_cols, true)) {
    $sub_select_sql = "sub.subject_name";
    $sub_join_sql = "LEFT JOIN (SELECT `subject_id`, MIN(`subject_name`) AS `subject_name` FROM `teacher_subjects` GROUP BY `subject_id`) sub ON mer.subject_id = sub.subject_id";
} else {
    try {
        $sub_cols = $pdo->query("SHOW COLUMNS FROM `subjects`")->fetchAll(PDO::FETCH_COLUMN);
        if (in_array('id', $sub_cols, true) && in_array('subject_name', $sub_cols, true)) {
            $sub_select_sql = "sub.subject_name";
            $sub_join_sql = "LEFT JOIN `subjects` sub ON mer.subject_id = sub.id";
        }
    } catch (PDOException $e2) {
        // Keep NULL subject_name
    }
}

$requests = [];
if (!empty($req_cols) && $error === '') {
    try {
        $where_sql = "1=1";
        $query_params = [];
        if ($filter_status !== 'all' && $has_req_col('status')) {
            if ($filter_status === 'pending') {
                $where_sql = "(LOWER(TRIM(COALESCE(mer.`status`, ''))) IN ('pending', ''))";
            } else {
                $where_sql = "LOWER(TRIM(mer.`status`)) = ?";
                $query_params[] = $filter_status;
            }
        }

        $order_col = $has_req_col('created_at') ? 'mer.created_at DESC, mer.id DESC' : 'mer.id DESC';

        $selects = [
            "mer.*",
            $old_score_col ? "mer.`{$old_score_col}` AS display_old_score" : "NULL AS display_old_score",
            $new_score_col ? "mer.`{$new_score_col}` AS display_new_score" : "NULL AS display_new_score",
            $reason_col    ? "mer.`{$reason_col}` AS display_reason"       : "'' AS display_reason",
            $teacher_col   ? "mer.`{$teacher_col}` AS resolved_teacher_id" : "NULL AS resolved_teacher_id",
        ];
        $joins = [];

        if ($teacher_col) {
            $selects[] = "t.first_name AS teacher_fname, t.last_name AS teacher_lname, t.username AS teacher_username";
            $joins[]   = "LEFT JOIN `users` t ON mer.`{$teacher_col}` = t.id";
        } else {
            $selects[] = "NULL AS teacher_fname, NULL AS teacher_lname, NULL AS teacher_username";
        }

        if ($has_req_col('student_id')) {
            $selects[] = "su.first_name AS student_fname, su.last_name AS student_lname, st.student_code, c.class_name, c.section";
            $joins[]   = "LEFT JOIN `students` st ON mer.student_id = st.id";
            $joins[]   = "LEFT JOIN `users` su ON st.user_id = su.id";
            $joins[]   = "LEFT JOIN `classes` c ON st.class_id = c.id";
        } else {
            $selects[] = "NULL AS student_fname, NULL AS student_lname, NULL AS student_code, NULL AS class_name, NULL AS section";
        }

        if ($has_req_col('subject_id') && $sub_join_sql !== '') {
            $selects[] = $sub_select_sql;
            $joins[]   = $sub_join_sql;
        } else {
            $selects[] = "NULL AS subject_name";
        }

        if ($has_req_col('reviewed_by')) {
            $selects[] = "rev.first_name AS reviewer_fname, rev.last_name AS reviewer_lname";
            $joins[]   = "LEFT JOIN `users` rev ON mer.reviewed_by = rev.id";
        } else {
            $selects[] = "NULL AS reviewer_fname, NULL AS reviewer_lname";
        }

        $sql = "
            SELECT " . implode(",\n                ", $selects) . "
            FROM `mark_edit_requests` mer
            " . implode("\n            ", $joins) . "
            WHERE {$where_sql}
            ORDER BY {$order_col}
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($query_params);
        $requests = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $error = "Failed to load mark edit requests: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Approve Mark Edit &amp; Delete Requests</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 25px; background: #f4f6f9; color: #222; }
        .card { background: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.06); margin-bottom: 20px; }
        .top-links { display: flex; gap: 18px; flex-wrap: wrap; align-items: center; }
        .tabs { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 16px; border-bottom: 2px solid #dee2e6; padding-bottom: 10px; }
        .tab-link { padding: 8px 14px; border-radius: 4px; text-decoration: none; font-weight: 600; background: #e9ecef; color: #333; font-size: 0.9rem; }
        .tab-link.active { background: #0066cc; color: #fff; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 0.88rem; }
        th, td { border: 1px solid #e2e8f0; padding: 9px 10px; text-align: left; vertical-align: top; }
        th { background: #f1f5f9; color: #334155; font-weight: 600; }
        .btn { padding: 6px 12px; border: none; border-radius: 4px; color: #fff; cursor: pointer; font-weight: 600; font-size: 0.82rem; }
        .btn-approve { background: #198754; }
        .btn-reject { background: #dc3545; }
        input[type="text"], input[type="number"] { padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 4px; font-size: 0.82rem; width: 100%; box-sizing: border-box; margin-bottom: 6px; }
        .badge { padding: 3px 8px; border-radius: 4px; font-size: 0.78rem; font-weight: 700; display: inline-block; }
        .st-pending { background: #fef3c7; color: #92400e; }
        .st-approved { background: #dcfce7; color: #166534; }
        .st-rejected { background: #fee2e2; color: #991b1b; }
        .st-delete { background: #fee2e2; color: #991b1b; margin-bottom: 4px; }
        .alert-ok { background: #d1e7dd; color: #0f5132; padding: 12px; border-radius: 5px; margin-bottom: 16px; font-weight: 600; }
        .alert-err { background: #f8d7da; color: #842029; padding: 12px; border-radius: 5px; margin-bottom: 16px; font-weight: 600; }
        .action-box { min-width: 195px; }
    </style>
</head>
<body>

    <div class="top-links">
        <a href="dashboard.php" style="text-decoration: none; font-weight: bold; color: #0066cc;">&larr; Back to Dashboard</a>
        <a href="marks_manager.php?tab=requests" style="text-decoration: none; font-weight: bold; color: #0066cc;">&larr; Marks Manager</a>
    </div>
    <h2 style="margin-top: 12px;">Mark Edit &amp; Delete Request Approvals</h2>
    <p style="color: #64748b; margin-top: -6px;">Review teacher mark change and deletion requests and apply approved actions to student marks</p>

    <?php if ($msg): ?><div class="alert-ok"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert-err"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <div class="tabs">
        <?php foreach (['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All Requests'] as $key => $label): ?>
            <a href="?status=<?= $key ?>" class="tab-link <?= $filter_status === $key ? 'active' : '' ?>"><?= $label ?></a>
        <?php endforeach; ?>
    </div>

    <div class="card" style="overflow-x: auto;">
        <h3 style="margin-top: 0;"><?= htmlspecialchars(ucfirst($filter_status)) ?> Mark Requests</h3>
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Type &amp; Teacher</th>
                    <th>Student &amp; Class</th>
                    <th>Subject</th>
                    <th>Old Score</th>
                    <th>New Score</th>
                    <th>Reason</th>
                    <th>Status / Reviewer</th>
                    <th>Decision</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($requests)): ?>
                    <tr>
                        <td colspan="9" style="text-align: center; color: #777;">No mark requests found in this view.</td>
                    </tr>
                <?php else: ?>
                    <?php $i = 1; foreach ($requests as $r):
                        $st_raw = trim((string)($r['status'] ?? 'Pending'));
                        if ($st_raw === '') $st_raw = 'Pending';
                        $st_low = strtolower($st_raw);
                        $badge_cls = 'st-pending';
                        if ($st_low === 'approved') $badge_cls = 'st-approved';
                        elseif ($st_low === 'rejected') $badge_cls = 'st-rejected';

                        $is_del_row = $is_delete_request($r);
                        $clean_reason = preg_replace('/^\[DELETE REQUEST\]\s*/i', '', (string)($r['display_reason'] ?? ''));

                        $student_full = trim(($r['student_fname'] ?? '') . ' ' . ($r['student_lname'] ?? ''));
                        if ($student_full === '') {
                            $student_full = isset($r['student_id']) ? ('Student #' . (int)$r['student_id']) : 'N/A';
                        }
                        $cls_label = trim(($r['class_name'] ?? '') . (!empty($r['section']) ? ' - ' . $r['section'] : ''));
                        $tid = (int)($r['resolved_teacher_id'] ?? 0);
                        $teacher_full = trim(($r['teacher_fname'] ?? '') . ' ' . ($r['teacher_lname'] ?? '')) ?: ($r['teacher_username'] ?? ($tid > 0 ? "Teacher #{$tid}" : 'N/A'));
                        $reviewer_full = trim(($r['reviewer_fname'] ?? '') . ' ' . ($r['reviewer_lname'] ?? ''));
                        $disp_new = $extract_new_score($r);
                    ?>
                        <tr>
                            <td><?= $i++ ?> (Req #<?= (int)$r['id'] ?>)</td>
                            <td>
                                <?php if ($is_del_row): ?>
                                    <span class="badge st-delete">Delete Mark</span><br>
                                <?php else: ?>
                                    <span class="badge st-pending" style="margin-bottom:4px;">Edit Mark</span><br>
                                <?php endif; ?>
                                <strong><?= htmlspecialchars($teacher_full) ?></strong>
                            </td>
                            <td>
                                <strong><?= htmlspecialchars($student_full) ?></strong>
                                <?php if (!empty($r['student_code'])): ?>
                                    <br><small style="color: #64748b;">Code: <?= htmlspecialchars($r['student_code']) ?></small>
                                <?php endif; ?>
                                <?php if ($cls_label !== ''): ?>
                                    <br><small style="color: #64748b;"><?= htmlspecialchars($cls_label) ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($r['subject_name'] ?? (isset($r['subject_id']) ? ('Subject #' . (int)$r['subject_id']) : '-')) ?></td>
                            <td><?= isset($r['display_old_score']) && $r['display_old_score'] !== null ? htmlspecialchars((string)$r['display_old_score']) : '-' ?></td>
                            <td>
                                <?php if ($is_del_row): ?>
                                    <em style="color:#991b1b;font-weight:600;">Delete</em>
                                <?php else: ?>
                                    <?= $disp_new !== null ? '<strong>' . htmlspecialchars((string)$disp_new) . '</strong>' : '<span style="color:#dc2626;font-weight:700;">Missing</span>' ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= nl2br(htmlspecialchars($clean_reason ?: '-')) ?>
                                <?php if (!empty($r['review_note'])): ?>
                                    <div style="margin-top: 4px; font-size: 0.8rem; color: #475569;">
                                        <strong>Note:</strong> <?= htmlspecialchars($r['review_note']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= $badge_cls ?>"><?= htmlspecialchars(ucfirst($st_raw)) ?></span>
                                <?php if ($reviewer_full !== ''): ?>
                                    <div style="font-size: 0.78rem; color: #64748b; margin-top: 4px;">
                                        By <?= htmlspecialchars($reviewer_full) ?>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($r['reviewed_at'])): ?>
                                    <div style="font-size: 0.75rem; color: #94a3b8;">
                                        <?= htmlspecialchars(date('M d, Y H:i', strtotime($r['reviewed_at']))) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="action-box">
                                <?php if ($st_low === 'pending'): ?>
                                    <form method="POST" action="approve_mark_edit_request.php?status=<?= urlencode($filter_status) ?>">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                        <input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
                                        <?php if (!$is_del_row && $disp_new === null): ?>
                                            <input type="number" step="0.01" min="0" name="override_score" placeholder="Enter score to approve...">
                                        <?php endif; ?>
                                        <input type="text" name="review_note" placeholder="Optional note...">
                                        <div style="display: flex; gap: 6px;">
                                            <button type="submit" name="decision" value="approve" class="btn btn-approve" onclick="return confirm('<?= $is_del_row ? 'Approve deletion of this student mark record?' : 'Approve this mark edit and update the student mark?' ?>');">Approve</button>
                                            <button type="submit" name="decision" value="reject" class="btn btn-reject" onclick="return confirm('<?= $is_del_row ? 'Reject this mark deletion request?' : 'Reject this mark edit request?' ?>');">Reject</button>
                                        </div>
                                    </form>
                                <?php else: ?>
                                    <span style="color: #64748b; font-size: 0.82rem;">Processed</span>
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