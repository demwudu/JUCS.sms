<?php
// marks_manager.php
// Tables used: classes, students, users, roles, teacher_subjects, marks, mark_edit_requests
// (+ academic_terms for the term selector)
require_once 'config/db.php';
require_once 'includes/auth.php';

authorize(['super_admin', 'admin', 'principal', 'school_principal', 'vice_principal', 'teacher']);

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

/* ------------------------------------------------------------------
 | Ensure mark_edit_requests table exists & inspect its actual columns
 ------------------------------------------------------------------ */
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
    // Ignore if table already exists with another definition
}

$mer_cols = [];
try {
    $mer_cols = $pdo->query("SHOW COLUMNS FROM `mark_edit_requests`")->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    $mer_cols = [];
}
$has_mer_col = static fn(string $col): bool => in_array($col, $mer_cols, true);

// Detect requester column (`teacher_id` vs `requested_by` vs `user_id`)
$mer_teacher_col = 'teacher_id';
foreach (['teacher_id', 'requested_by', 'user_id', 'created_by'] as $cand) {
    if ($has_mer_col($cand)) {
        $mer_teacher_col = $cand;
        break;
    }
}

/* ------------------------------------------------------------------
 | Helpers
 ------------------------------------------------------------------ */
function mm_e($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

// Prevent spreadsheet formula injection in exported text cells
function mm_csv_cell($v)
{
    if (is_string($v) && $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false) {
        return "'" . $v;
    }
    return $v;
}

// Returns [score, max] as floats, or null when the pair is invalid
function mm_valid_score($score, $max): ?array
{
    if (!is_numeric($score) || !is_numeric($max)) {
        return null;
    }
    $score = (float)$score;
    $max = (float)$max;
    if ($max <= 0 || $score < 0 || $score > $max) {
        return null;
    }
    return [$score, $max];
}

function mm_is_delete_request(array $r): bool
{
    $reason = trim((string)($r['reason'] ?? ''));
    $action_type = strtolower(trim((string)($r['action_type'] ?? '')));
    $req_type = strtolower(trim((string)($r['request_type'] ?? '')));
    return stripos($reason, '[DELETE REQUEST]') === 0
        || in_array($action_type, ['delete', 'delete_mark', 'remove'], true)
        || in_array($req_type, ['delete', 'delete_mark', 'remove'], true);
}

function mm_result_visible(array $m): bool
{
    if (empty($m['results_active'])) {
        return false;
    }
    $today = date('Y-m-d');
    if (!empty($m['result_start_date']) && substr($m['result_start_date'], 0, 10) > $today) {
        return false;
    }
    if (!empty($m['result_end_date']) && substr($m['result_end_date'], 0, 10) < $today) {
        return false;
    }
    return true;
}

function mm_marklist(PDO $pdo, int $term_id, int $class_id, int $teacher_id): array
{
    $where = " WHERE m.term_id = ?";
    $params = [$term_id];
    if ($class_id > 0) {
        $where .= " AND s.class_id = ?";
        $params[] = $class_id;
    }
    if ($teacher_id > 0) {
        $where .= " AND m.teacher_id = ?";
        $params[] = $teacher_id;
    }

    $rows_stmt = $pdo->prepare("
        SELECT
            s.id AS student_id, s.roll_number, s.student_code,
            u.first_name, u.last_name,
            c.class_name, c.section,
            sub.subject_id, sub.subject_name
        FROM marks m
        JOIN students s ON s.id = m.student_id
        JOIN users u ON u.id = s.user_id
        JOIN classes c ON c.id = s.class_id
        JOIN (
            SELECT subject_id, MIN(subject_name) AS subject_name
            FROM teacher_subjects
            GROUP BY subject_id
        ) sub ON sub.subject_id = m.subject_id
        $where
        GROUP BY s.id, s.roll_number, s.student_code, u.first_name, u.last_name,
                 c.class_name, c.section, sub.subject_id, sub.subject_name
        ORDER BY c.class_name ASC, c.section ASC, s.roll_number ASC, u.last_name ASC, sub.subject_name ASC
    ");
    $rows_stmt->execute($params);
    $rows = $rows_stmt->fetchAll(PDO::FETCH_ASSOC);

    $cells_stmt = $pdo->prepare("
        SELECT m.student_id, m.subject_id, m.assessment_type, m.score, m.max_score
        FROM marks m
        JOIN students s ON s.id = m.student_id
        $where
        ORDER BY m.assessment_type ASC
    ");
    $cells_stmt->execute($params);

    $types = [];
    $max = [];
    $cells = [];
    foreach ($cells_stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $t = (string)$r['assessment_type'];
        $types[$t] = true;
        if (!isset($max[$t])) {
            $max[$t] = $r['max_score'];
        }
        if ($r['score'] !== null) {
            $cells[$r['student_id']][$r['subject_id']][$t] = (float)$r['score'];
        }
    }
    $types = array_map('strval', array_keys($types));

    return ['rows' => $rows, 'types' => $types, 'max' => $max, 'cells' => $cells];
}

/* ------------------------------------------------------------------
 | Current user + role
 ------------------------------------------------------------------ */
$current_user_id = (int)($_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? 0));
$role_stmt = $pdo->prepare("
    SELECT COALESCE(r.role_name, u.role)
    FROM users u
    LEFT JOIN roles r ON r.id = u.role_id
    WHERE u.id = ?
");
$role_stmt->execute([$current_user_id]);
$current_user_role = strtolower(str_replace([' ', '-'], '_', trim((string)($role_stmt->fetchColumn() ?: ''))));

$is_teacher = $current_user_role === 'teacher';
$is_admin = in_array($current_user_role, ['admin', 'super_admin'], true);
$is_vice_principal = $current_user_role === 'vice_principal';
$is_principal = in_array($current_user_role, ['principal', 'school_principal'], true);
$is_approver = $is_vice_principal || $is_principal;
$can_enter_marks = $is_teacher || $is_admin;

if (!$is_teacher && !$is_admin && !$is_approver) {
    http_response_code(403);
    die('You do not have permission to access the marks manager.');
}

$teacher_scope_id = $is_teacher ? $current_user_id : 0;

/* ------------------------------------------------------------------
 | Subjects (teacher_subjects)
 ------------------------------------------------------------------ */
if ($is_teacher) {
    $subj_stmt = $pdo->prepare("
        SELECT
            MIN(ts.id) AS id,
            ts.subject_id,
            ts.subject_name,
            ts.subject_code,
            ts.grade_level,
            MAX(ts.assigned_at) AS assigned_at,
            ts.teacher_id
        FROM teacher_subjects AS ts
        WHERE ts.teacher_id = ?
        GROUP BY ts.subject_id, ts.subject_name, ts.subject_code, ts.grade_level, ts.teacher_id
        ORDER BY ts.subject_name ASC
    ");
    $subj_stmt->execute([$current_user_id]);
    $subjects = $subj_stmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $subjects = $pdo->query("
        SELECT
            MIN(id) AS id,
            subject_id,
            subject_name,
            subject_code,
            grade_level,
            MAX(assigned_at) AS assigned_at
        FROM teacher_subjects
        GROUP BY subject_id, subject_name, subject_code, grade_level
        ORDER BY subject_name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
}

$allowed_subject_ids = array_map(static fn($s) => (int)$s['subject_id'], $subjects);
$can_use_subject = static function (int $subject_id) use ($is_admin, $is_teacher, $allowed_subject_ids): bool {
    if ($is_admin) {
        return $subject_id > 0;
    }
    return $is_teacher && in_array($subject_id, $allowed_subject_ids, true);
};

/* ------------------------------------------------------------------
 | Save helper (teachers cannot overwrite existing marks directly)
 ------------------------------------------------------------------ */
$find_mark = $pdo->prepare("SELECT id FROM marks WHERE student_id = ? AND subject_id = ? AND term_id = ? AND assessment_type = ? LIMIT 1");
$insert_mark = $pdo->prepare("
    INSERT INTO marks (student_id, subject_id, term_id, assessment_type, score, max_score, teacher_id, results_active)
    VALUES (?, ?, ?, ?, ?, ?, ?, 1)
");
$update_mark = $pdo->prepare("UPDATE marks SET score = ?, max_score = ? WHERE id = ?");

$save_mark = static function (int $student_id, int $subject_id, int $term_id, string $assessment, float $score, float $max)
    use ($find_mark, $insert_mark, $update_mark, $is_admin, $current_user_id): string {
    $find_mark->execute([$student_id, $subject_id, $term_id, $assessment]);
    $existing_id = $find_mark->fetchColumn();
    if ($existing_id) {
        if (!$is_admin) {
            return 'locked';
        }
        $update_mark->execute([$score, $max, $existing_id]);
        return 'updated';
    }
    $insert_mark->execute([$student_id, $subject_id, $term_id, $assessment, $score, $max, $current_user_id]);
    return 'inserted';
};

/* ------------------------------------------------------------------
 | GET downloads
 ------------------------------------------------------------------ */
if (isset($_GET['action']) && $_GET['action'] === 'download_sample_csv') {
    if (!$can_enter_marks) {
        http_response_code(403);
        die('Not allowed.');
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=sample_marks_upload.csv');
    $output = fopen('php://output', 'w');

    fputcsv($output, ['student_code', 'score', 'max_score']);

    $sample_students = $pdo->query("SELECT student_code FROM students LIMIT 3")->fetchAll(PDO::FETCH_COLUMN);
    if (!empty($sample_students)) {
        $sample_scores = [45, 45, 40];
        foreach ($sample_students as $index => $code) {
            fputcsv($output, [$code, $sample_scores[$index] ?? 40, 50]);
        }
    } else {
        fputcsv($output, ['STU1001', '45', '50']);
        fputcsv($output, ['STU1002', '45', '50']);
        fputcsv($output, ['STU1003', '40', '50']);
    }

    fclose($output);
    exit;
}

if (isset($_GET['action']) && $_GET['action'] === 'export_marklist_excel') {
    $term_id = (int)($_GET['term_id'] ?? 0);
    $class_id = (int)($_GET['marklist_class_id'] ?? 0);
    $ml = mm_marklist($pdo, $term_id, $class_id, $teacher_scope_id);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=student_marklist_term_' . $term_id . '.csv');
    $output = fopen('php://output', 'w');
    fwrite($output, "\xEF\xBB\xBF");

    $header_row = ['Roll Number', 'Student Code', 'Student Name', 'Class', 'Subject'];
    foreach ($ml['types'] as $ast) {
        $header_row[] = mm_csv_cell($ast);
    }
    $header_row[] = 'Total Score';
    $header_row[] = 'Remark';
    fputcsv($output, $header_row);

    foreach ($ml['rows'] as $r) {
        $row = [
            $r['roll_number'] ?? '',
            mm_csv_cell($r['student_code']),
            mm_csv_cell(trim($r['first_name'] . ' ' . $r['last_name'])),
            mm_csv_cell($r['class_name'] . ' - Sec ' . $r['section']),
            mm_csv_cell($r['subject_name']),
        ];
        $scores = $ml['cells'][$r['student_id']][$r['subject_id']] ?? [];
        foreach ($ml['types'] as $ast) {
            $row[] = $scores[$ast] ?? '';
        }
        $total = min(100, array_sum($scores));
        $row[] = $total;
        $row[] = ($total >= 50) ? 'Pass' : 'Fail';
        fputcsv($output, $row);
    }

    fclose($output);
    exit;
}

/* ------------------------------------------------------------------
 | POST actions
 ------------------------------------------------------------------ */
$msg = '';
$error = '';
$active_tab = $_REQUEST['tab'] ?? 'ledger';
$allowed_tabs = ['ledger', 'marklist', 'single', 'bulk', 'csv', 'requests'];
if (!in_array($active_tab, $allowed_tabs, true)) {
    $active_tab = 'ledger';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        die("CSRF verification failed.");
    }

    $action = $_POST['action'] ?? '';

    try {
        /* ---- Single entry ---- */
        if ($action === 'create' && $can_enter_marks) {
            $active_tab = 'single';
            $subject_id = (int)($_POST['subject_id'] ?? 0);
            $student_id = (int)($_POST['student_id'] ?? 0);
            $term_id = (int)($_POST['term_id'] ?? 0);
            $assessment = trim($_POST['assessment_type'] ?? '');
            $valid = mm_valid_score($_POST['score'] ?? '', $_POST['max_score'] ?? 100);

            if (!$can_use_subject($subject_id)) {
                $error = "You are not assigned to the selected subject.";
            } elseif ($student_id <= 0 || $term_id <= 0 || $assessment === '') {
                $error = "Student, term and assessment type are required.";
            } elseif (!$valid) {
                $error = "Score must be a number between 0 and the max score (max score must be above 0).";
            } else {
                $result = $save_mark($student_id, $subject_id, $term_id, $assessment, $valid[0], $valid[1]);
                if ($result === 'locked') {
                    $error = "This mark is already recorded. Submit a mark edit or delete request for school principal or vice principal approval.";
                } else {
                    $msg = $result === 'updated' ? "Result entry updated." : "Result entry recorded successfully.";
                }
            }

        /* ---- Bulk class entry ---- */
        } elseif ($action === 'bulk_create' && $can_enter_marks) {
            $active_tab = 'bulk';
            $term_id = (int)($_POST['term_id'] ?? 0);
            $class_id = (int)($_POST['bulk_class_id'] ?? 0);
            $subject_id = (int)($_POST['bulk_subject_id'] ?? 0);
            $assessment = trim($_POST['bulk_assessment_type'] ?? '');
            $max_score = $_POST['bulk_max_score'] ?? 100;
            $scores = $_POST['bulk_scores'] ?? [];

            if (!$can_use_subject($subject_id)) {
                $error = "You are not assigned to the selected subject.";
            } elseif ($term_id > 0 && $class_id > 0 && $assessment !== '' && !empty($scores) && is_array($scores)) {
                $cs = $pdo->prepare("SELECT id FROM students WHERE class_id = ?");
                $cs->execute([$class_id]);
                $class_student_ids = array_flip(array_map('intval', $cs->fetchAll(PDO::FETCH_COLUMN)));

                $counts = ['inserted' => 0, 'updated' => 0, 'locked' => 0, 'invalid' => 0];
                $pdo->beginTransaction();
                foreach ($scores as $student_id => $score_val) {
                    $student_id = (int)$student_id;
                    if ($score_val === '' || !isset($class_student_ids[$student_id])) {
                        continue;
                    }
                    $valid = mm_valid_score($score_val, $max_score);
                    if (!$valid) {
                        $counts['invalid']++;
                        continue;
                    }
                    $counts[$save_mark($student_id, $subject_id, $term_id, $assessment, $valid[0], $valid[1])]++;
                }
                $pdo->commit();

                $msg = "Bulk entry done: {$counts['inserted']} new, {$counts['updated']} updated.";
                if ($counts['locked'] > 0) {
                    $msg .= " {$counts['locked']} already recorded (submit edit or delete requests for school principal/vice principal approval).";
                }
                if ($counts['invalid'] > 0) {
                    $msg .= " {$counts['invalid']} skipped (invalid score).";
                }
            } else {
                $error = "Please fill in all required bulk entry fields and ensure scores are provided.";
            }

        /* ---- CSV import ---- */
        } elseif ($action === 'csv_import' && $can_enter_marks) {
            $active_tab = 'csv';
            $term_id = (int)($_POST['term_id'] ?? 0);
            $subject_id = (int)($_POST['csv_subject_id'] ?? 0);
            $assessment = trim($_POST['csv_assessment_type'] ?? '');
            $default_max = $_POST['csv_max_score'] ?? 100;

            if (!$can_use_subject($subject_id)) {
                $error = "You are not assigned to the selected subject.";
            } elseif (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
                $error = "Please select a CSV file to upload.";
            } elseif (strtolower(pathinfo($_FILES['csv_file']['name'], PATHINFO_EXTENSION)) !== 'csv') {
                $error = "Please upload a valid .csv file format.";
            } elseif (($handle = fopen($_FILES['csv_file']['tmp_name'], 'r')) === false) {
                $error = "Could not open the uploaded CSV file.";
            } else {
                $header = fgetcsv($handle);
                if (!$header) {
                    $error = "The uploaded CSV file is empty.";
                } else {
                    $header = array_map(static function ($h) {
                        return strtolower(trim(preg_replace('/[\x00-\x1F\x7F-\xFF]/', '', (string)$h)));
                    }, $header);

                    $codeIndex = array_search('student_code', $header);
                    if ($codeIndex === false) $codeIndex = array_search('code', $header);
                    $scoreIndex = array_search('score', $header);
                    $maxIndex = array_search('max_score', $header);
                    if ($maxIndex === false) $maxIndex = array_search('max score', $header);

                    if ($codeIndex === false || $scoreIndex === false || $term_id <= 0 || $assessment === '') {
                        $error = "Invalid CSV structure. Ensure your CSV includes 'student_code' and 'score' columns and an assessment type is given.";
                    } else {
                        $studentStmt = $pdo->prepare("SELECT id FROM students WHERE student_code = ?");
                        $counts = ['inserted' => 0, 'updated' => 0, 'locked' => 0, 'invalid' => 0, 'unknown' => 0];

                        $pdo->beginTransaction();
                        while (($data = fgetcsv($handle)) !== false) {
                            $code = trim($data[$codeIndex] ?? '');
                            $score_val = trim($data[$scoreIndex] ?? '');
                            if ($code === '' || $score_val === '') {
                                continue;
                            }
                            $max_val = ($maxIndex !== false && isset($data[$maxIndex]) && trim($data[$maxIndex]) !== '')
                                ? trim($data[$maxIndex])
                                : $default_max;

                            $valid = mm_valid_score($score_val, $max_val);
                            if (!$valid) {
                                $counts['invalid']++;
                                continue;
                            }
                            $studentStmt->execute([$code]);
                            $sid = $studentStmt->fetchColumn();
                            if (!$sid) {
                                $counts['unknown']++;
                                continue;
                            }
                            $counts[$save_mark((int)$sid, $subject_id, $term_id, $assessment, $valid[0], $valid[1])]++;
                        }
                        $pdo->commit();

                        $msg = "CSV import done: {$counts['inserted']} new, {$counts['updated']} updated.";
                        if ($counts['locked'] > 0) $msg .= " {$counts['locked']} already recorded (need school principal/vice principal approval via edit or delete request).";
                        if ($counts['invalid'] > 0) $msg .= " {$counts['invalid']} skipped (invalid score).";
                        if ($counts['unknown'] > 0) $msg .= " {$counts['unknown']} skipped (unknown student code).";
                    }
                }
                fclose($handle);
            }

        /* ---- Admin: direct update / delete ---- */
        } elseif ($action === 'update' && $is_admin) {
            $active_tab = 'ledger';
            $valid = mm_valid_score($_POST['score'] ?? '', $_POST['max_score'] ?? '');
            if (!$valid) {
                $error = "Score must be a number between 0 and the max score.";
            } else {
                $update_mark->execute([$valid[0], $valid[1], (int)($_POST['mark_id'] ?? 0)]);
                $msg = "Result updated.";
            }
        } elseif ($action === 'delete' && $is_admin) {
            $active_tab = 'ledger';
            $pdo->prepare("DELETE FROM marks WHERE id = ?")->execute([(int)($_POST['mark_id'] ?? 0)]);
            $msg = "Result record deleted.";

        /* ---- Teacher: submit an edit or delete request to mark_edit_requests ---- */
        } elseif (in_array($action, ['request_update', 'request_delete'], true) && $is_teacher) {
            $active_tab = 'requests';
            $mark_id = (int)($_POST['mark_id'] ?? 0);
            $reason = trim($_POST['reason'] ?? '');

            $mark_stmt = $pdo->prepare("
                SELECT id, student_id, subject_id, term_id, assessment_type, score, max_score
                FROM marks
                WHERE id = ? AND teacher_id = ?
                LIMIT 1
            ");
            $mark_stmt->execute([$mark_id, $current_user_id]);
            $mark = $mark_stmt->fetch(PDO::FETCH_ASSOC);

            $pending_count_req = 0;
            if ($mark) {
                $pending_stmt = $pdo->prepare("SELECT COUNT(*) FROM mark_edit_requests WHERE mark_id = ? AND LOWER(status) = 'pending'");
                $pending_stmt->execute([$mark['id']]);
                $pending_count_req = (int)$pending_stmt->fetchColumn();
            }

            if (!$mark) {
                $error = "You can only request changes or deletions for marks you entered.";
            } elseif ($pending_count_req > 0) {
                $error = "This mark already has a pending request waiting for school principal or vice principal approval.";
            } elseif ($reason === '') {
                $error = $action === 'request_delete'
                    ? "Please enter a reason for requesting mark deletion."
                    : "Please enter a reason for requesting this mark edit.";
            } else {
                $old_score = $mark['score'] !== null ? (float)$mark['score'] : null;
                $new_score = $old_score ?? 0.0;
                $req_max_score = (float)($mark['max_score'] ?? 100);

                if ($action === 'request_update') {
                    $valid = mm_valid_score($_POST['score'] ?? '', $_POST['max_score'] ?? $req_max_score);
                    if (!$valid) {
                        $error = "Requested score must be a valid number between 0 and max score.";
                    } else {
                        $new_score = $valid[0];
                        $req_max_score = $valid[1];
                    }
                } else {
                    $new_score = 0.0;
                    if (stripos($reason, '[DELETE REQUEST]') !== 0) {
                        $reason = "[DELETE REQUEST] " . $reason;
                    }
                }

                if ($error === '') {
                    $ins_cols = [];
                    $ins_vals = [];

                    if ($has_mer_col('mark_id')) {
                        $ins_cols[] = '`mark_id`';
                        $ins_vals[] = (int)$mark['id'];
                    }
                    if ($has_mer_col('student_id')) {
                        $ins_cols[] = '`student_id`';
                        $ins_vals[] = (int)$mark['student_id'];
                    }
                    if ($has_mer_col('subject_id')) {
                        $ins_cols[] = '`subject_id`';
                        $ins_vals[] = (int)$mark['subject_id'];
                    }
                    if ($has_mer_col('term_id')) {
                        $ins_cols[] = '`term_id`';
                        $ins_vals[] = (int)$mark['term_id'];
                    }
                    if ($has_mer_col('assessment_type')) {
                        $ins_cols[] = '`assessment_type`';
                        $ins_vals[] = (string)$mark['assessment_type'];
                    }
                    if ($has_mer_col($mer_teacher_col)) {
                        $ins_cols[] = "`{$mer_teacher_col}`";
                        $ins_vals[] = $current_user_id;
                    }
                    if ($has_mer_col('old_score')) {
                        $ins_cols[] = '`old_score`';
                        $ins_vals[] = $old_score;
                    }
                    if ($has_mer_col('new_score')) {
                        $ins_cols[] = '`new_score`';
                        $ins_vals[] = $new_score;
                    } elseif ($has_mer_col('score')) {
                        $ins_cols[] = '`score`';
                        $ins_vals[] = $new_score;
                    }
                    if ($has_mer_col('max_score')) {
                        $ins_cols[] = '`max_score`';
                        $ins_vals[] = $req_max_score;
                    }
                    if ($has_mer_col('action_type')) {
                        $ins_cols[] = '`action_type`';
                        $ins_vals[] = $action === 'request_delete' ? 'delete' : 'update';
                    }
                    if ($has_mer_col('request_type')) {
                        $ins_cols[] = '`request_type`';
                        $ins_vals[] = $action === 'request_delete' ? 'delete' : 'update';
                    }
                    if ($has_mer_col('reason')) {
                        $ins_cols[] = '`reason`';
                        $ins_vals[] = $reason;
                    }
                    if ($has_mer_col('status')) {
                        $ins_cols[] = '`status`';
                        $ins_vals[] = 'Pending';
                    }
                    if ($has_mer_col('created_at')) {
                        $ins_cols[] = '`created_at`';
                        $ins_vals[] = date('Y-m-d H:i:s');
                    }

                    $placeholders = implode(', ', array_fill(0, count($ins_cols), '?'));
                    $ins_req = $pdo->prepare("INSERT INTO `mark_edit_requests` (" . implode(', ', $ins_cols) . ") VALUES ({$placeholders})");
                    $ins_req->execute($ins_vals);

                    $msg = $action === 'request_delete'
                        ? "Mark delete request submitted for school principal or vice principal approval."
                        : "Mark edit request submitted for school principal or vice principal approval.";
                }
            }

        /* ---- School Principal / Vice Principal / Admin: review a request ---- */
        } elseif ($action === 'review_request' && ($is_approver || $is_admin)) {
            $active_tab = 'requests';
            $request_id = (int)($_POST['request_id'] ?? 0);
            $decision = strtolower(trim($_POST['decision'] ?? ''));
            $review_note = trim($_POST['review_note'] ?? '');

            $pdo->beginTransaction();
            $req_stmt = $pdo->prepare("SELECT * FROM mark_edit_requests WHERE id = ? FOR UPDATE");
            $req_stmt->execute([$request_id]);
            $req = $req_stmt->fetch(PDO::FETCH_ASSOC);

            if (!$req || strtolower((string)($req['status'] ?? 'pending')) !== 'pending') {
                $pdo->rollBack();
                $error = "This request is no longer pending.";
            } elseif ($decision === 'approve') {
                $is_delete = mm_is_delete_request($req);
                $raw_score = $req['new_score'] ?? ($req['requested_score'] ?? ($req['score'] ?? null));

                if (!$is_delete && (!is_numeric($raw_score) || (float)$raw_score < 0)) {
                    $pdo->rollBack();
                    $error = "Invalid or missing requested score on request #{$request_id}. Open the Approval Queue to review or reject it.";
                } else {
                    $new_score = is_numeric($raw_score) ? (float)$raw_score : 0.0;

                    if (!empty($req['mark_id'])) {
                        if ($is_delete) {
                            $pdo->prepare("DELETE FROM marks WHERE id = ?")->execute([(int)$req['mark_id']]);
                        } elseif (!empty($req['max_score'])) {
                            $pdo->prepare("UPDATE marks SET score = ?, max_score = ? WHERE id = ?")
                                ->execute([$new_score, (float)$req['max_score'], (int)$req['mark_id']]);
                        } else {
                            $pdo->prepare("UPDATE marks SET score = ? WHERE id = ?")
                                ->execute([$new_score, (int)$req['mark_id']]);
                        }
                    } else {
                        if ($is_delete) {
                            $pdo->prepare("DELETE FROM marks WHERE student_id = ? AND subject_id = ?")
                                ->execute([(int)$req['student_id'], (int)$req['subject_id']]);
                        } else {
                            $pdo->prepare("UPDATE marks SET score = ? WHERE student_id = ? AND subject_id = ?")
                                ->execute([$new_score, (int)$req['student_id'], (int)$req['subject_id']]);
                        }
                    }

                    $upd_parts = [];
                    $upd_params = [];
                    if ($has_mer_col('status')) {
                        $upd_parts[] = "`status` = ?";
                        $upd_params[] = 'Approved';
                    }
                    if ($has_mer_col('review_note')) {
                        $upd_parts[] = "`review_note` = ?";
                        $upd_params[] = $review_note !== '' ? $review_note : null;
                    }
                    if ($has_mer_col('reviewed_by')) {
                        $upd_parts[] = "`reviewed_by` = ?";
                        $upd_params[] = $current_user_id ?: null;
                    }
                    if ($has_mer_col('reviewed_at')) {
                        $upd_parts[] = "`reviewed_at` = NOW()";
                    }
                    if (!empty($upd_parts)) {
                        $upd_params[] = $request_id;
                        $pdo->prepare("UPDATE `mark_edit_requests` SET " . implode(', ', $upd_parts) . " WHERE `id` = ?")
                            ->execute($upd_params);
                    }

                    $pdo->commit();
                    $msg = $is_delete
                        ? "Mark delete request approved and mark record removed."
                        : "Mark edit request approved and mark updated.";
                }
            } elseif ($decision === 'reject') {
                $upd_parts = [];
                $upd_params = [];
                if ($has_mer_col('status')) {
                    $upd_parts[] = "`status` = ?";
                    $upd_params[] = 'Rejected';
                }
                if ($has_mer_col('review_note')) {
                    $upd_parts[] = "`review_note` = ?";
                    $upd_params[] = $review_note !== '' ? $review_note : null;
                }
                if ($has_mer_col('reviewed_by')) {
                    $upd_parts[] = "`reviewed_by` = ?";
                    $upd_params[] = $current_user_id ?: null;
                }
                if ($has_mer_col('reviewed_at')) {
                    $upd_parts[] = "`reviewed_at` = NOW()";
                }
                if (!empty($upd_parts)) {
                    $upd_params[] = $request_id;
                    $pdo->prepare("UPDATE `mark_edit_requests` SET " . implode(', ', $upd_parts) . " WHERE `id` = ?")
                        ->execute($upd_params);
                }

                $pdo->commit();
                $msg = "Request rejected.";
            } else {
                $pdo->rollBack();
                $error = "Unknown review decision.";
            }

        /* ---- Admin: result visibility window ---- */
        } elseif ($action === 'publish_results' && $is_admin) {
            $active_tab = 'ledger';
            $term_id = (int)($_POST['term_id'] ?? 0);
            $class_id = (int)($_POST['publish_class_id'] ?? 0);
            $active = !empty($_POST['results_active']) ? 1 : 0;

            $parse_date = static function ($v) {
                $v = trim((string)$v);
                if ($v === '') return null;
                $d = DateTime::createFromFormat('Y-m-d', $v);
                return ($d && $d->format('Y-m-d') === $v) ? $v : false;
            };
            $start = $parse_date($_POST['result_start_date'] ?? '');
            $end = $parse_date($_POST['result_end_date'] ?? '');

            if ($term_id <= 0) {
                $error = "Select a term.";
            } elseif ($start === false || $end === false) {
                $error = "Dates must use the YYYY-MM-DD format.";
            } elseif ($start && $end && $start > $end) {
                $error = "The start date cannot be after the end date.";
            } else {
                $sql = "UPDATE marks m JOIN students s ON s.id = m.student_id
                        SET m.result_start_date = ?, m.result_end_date = ?, m.results_active = ?
                        WHERE m.term_id = ?";
                $params = [$start, $end, $active, $term_id];
                if ($class_id > 0) {
                    $sql .= " AND s.class_id = ?";
                    $params[] = $class_id;
                }
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                $msg = "Result visibility updated for " . $stmt->rowCount() . " mark record(s).";
            }
        } else {
            $error = "That action is not available for your role.";
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = "An error occurred while processing your request: " . mm_e($e->getMessage());
    }
}

/* ------------------------------------------------------------------
 | Load reference data for session bar, tabs, and ledger
 ------------------------------------------------------------------ */
$terms = [];
try {
    $terms = $pdo->query("SELECT * FROM academic_terms ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $terms = [];
}

$selected_term_id = (int)($_REQUEST['term_id'] ?? ($terms[0]['id'] ?? 2));
$filter_class_id = (int)($_REQUEST['class_id'] ?? 0);

$term_label = static function (array $t): string {
    if (!empty($t['label'])) {
        return (string)$t['label'];
    }
    $parts = [];
    if (!empty($t['academic_year'])) {
        $parts[] = 'Year: ' . $t['academic_year'];
    }
    if (!empty($t['term_name'])) {
        $parts[] = 'Term: ' . $t['term_name'];
    } elseif (!empty($t['name'])) {
        $parts[] = 'Term: ' . $t['name'];
    }
    return !empty($parts) ? implode(' | ', $parts) : ('Term #' . ($t['id'] ?? ''));
};

$classes = [];
try {
    $classes = $pdo->query("SELECT id, class_name, section FROM classes ORDER BY class_name ASC, section ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $classes = [];
}

$students_list = [];
try {
    $stu_sql = "
        SELECT s.id, s.student_code, s.roll_number, s.class_id, u.first_name, u.last_name, c.class_name, c.section
        FROM students s
        JOIN users u ON u.id = s.user_id
        LEFT JOIN classes c ON c.id = s.class_id
        ORDER BY c.class_name ASC, c.section ASC, s.roll_number ASC, u.last_name ASC
    ";
    $students_list = $pdo->query($stu_sql)->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $students_list = [];
}

// Fetch mark records including Teacher name for the ledger
$mark_where = ["1=1"];
$mark_params = [];
if ($selected_term_id > 0) {
    $mark_where[] = "m.term_id = ?";
    $mark_params[] = $selected_term_id;
}
if ($filter_class_id > 0) {
    $mark_where[] = "s.class_id = ?";
    $mark_params[] = $filter_class_id;
}
if ($is_teacher) {
    $mark_where[] = "m.teacher_id = ?";
    $mark_params[] = $current_user_id;
}

$marks_stmt = $pdo->prepare("
    SELECT
        m.id, m.student_id, m.subject_id, m.term_id, m.assessment_type,
        m.score, m.max_score, m.teacher_id, m.results_active,
        m.result_start_date, m.result_end_date,
        s.student_code, s.roll_number,
        u.first_name, u.last_name,
        ut.first_name AS teacher_first_name, ut.last_name AS teacher_last_name,
        c.class_name, c.section,
        sub.subject_name,
        (SELECT COUNT(*) FROM mark_edit_requests mer WHERE mer.mark_id = m.id AND LOWER(mer.status) = 'pending') AS pending_requests
    FROM marks m
    JOIN students s ON s.id = m.student_id
    JOIN users u ON u.id = s.user_id
    LEFT JOIN users ut ON ut.id = m.teacher_id
    LEFT JOIN classes c ON c.id = s.class_id
    LEFT JOIN (
        SELECT subject_id, MIN(subject_name) AS subject_name
        FROM teacher_subjects
        GROUP BY subject_id
    ) sub ON sub.subject_id = m.subject_id
    WHERE " . implode(' AND ', $mark_where) . "
    ORDER BY s.roll_number ASC, m.id DESC
    LIMIT 300
");
$marks_stmt->execute($mark_params);
$mark_records = $marks_stmt->fetchAll(PDO::FETCH_ASSOC);

// Marklist preview data
$marklist_class_id = (int)($_GET['marklist_class_id'] ?? $filter_class_id);
$marklist_data = mm_marklist($pdo, $selected_term_id, $marklist_class_id, $teacher_scope_id);

// Edit/delete requests data for school principal / vice principal / admin or teachers viewing their own requests
$edit_requests = [];
if ($is_approver || $is_admin || $is_teacher) {
    $req_sql = "
        SELECT mer.*,
               u_req.first_name AS t_first, u_req.last_name AS t_last,
               u_stu.first_name AS s_first, u_stu.last_name AS s_last, s.student_code,
               sub.subject_name
        FROM mark_edit_requests mer
        LEFT JOIN users u_req ON u_req.id = mer.{$mer_teacher_col}
        LEFT JOIN students s ON s.id = mer.student_id
        LEFT JOIN users u_stu ON u_stu.id = s.user_id
        LEFT JOIN (
            SELECT subject_id, MIN(subject_name) AS subject_name
            FROM teacher_subjects
            GROUP BY subject_id
        ) sub ON sub.subject_id = mer.subject_id
    ";
    $req_params = [];
    if ($is_teacher && !$is_approver && !$is_admin) {
        $req_sql .= " WHERE mer.{$mer_teacher_col} = ?";
        $req_params[] = $current_user_id;
    }
    $req_sql .= " ORDER BY (LOWER(mer.status) = 'pending') DESC, mer.id DESC LIMIT 200";
    $req_list_stmt = $pdo->prepare($req_sql);
    $req_list_stmt->execute($req_params);
    $edit_requests = $req_list_stmt->fetchAll(PDO::FETCH_ASSOC);
}

$tabs_meta = [
    'ledger'   => 'Recorded Results Ledger',
    'marklist' => 'Student Marklist & Totals',
    'single'   => 'Single Score Entry',
    'bulk'     => 'Bulk Class Score Entry',
    'csv'      => 'CSV Bulk Upload',
    'requests' => 'Edit & Delete Requests',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Marks Control &amp; Assessment Management</title>
    <style>
        :root {
            --bg: #f8fafc;
            --surface: #ffffff;
            --surface-alt: #f1f5f9;
            --text: #0f172a;
            --muted: #64748b;
            --border: #e2e8f0;
            --blue: #0d6efd;
            --blue-hover: #0b5ed7;
            --tab-bg: #eef2f6;
            --tab-hover: #e2e8f0;
            --danger: #dc2626;
            --danger-hover: #b91c1c;
            --success-bg: #dcfce7;
            --success-text: #166534;
            --warn-bg: #fef9c3;
            --warn-text: #854d0e;
            --error-bg: #fee2e2;
            --error-text: #991b1b;
            --radius: 8px;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background: var(--bg);
            color: var(--text);
            margin: 0;
            padding: 20px 28px 40px;
            line-height: 1.45;
        }

        .page-wrap {
            max-width: 1360px;
            margin: 0 auto;
        }

        .back-link {
            display: inline-block;
            color: var(--blue);
            text-decoration: none;
            font-weight: 600;
            font-size: 0.92rem;
            margin-bottom: 10px;
        }

        .back-link:hover {
            text-decoration: underline;
        }

        .page-title {
            margin: 0 0 18px;
            font-size: 1.55rem;
            font-weight: 700;
            color: #0f172a;
        }

        .session-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 16px 20px;
            margin-bottom: 18px;
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .session-label {
            font-weight: 700;
            font-size: 0.95rem;
            color: #0f172a;
        }

        .tab-bar {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            padding-bottom: 16px;
            border-bottom: 1px solid var(--border);
            margin-bottom: 18px;
        }

        .tab-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 9px 15px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 0.9rem;
            font-weight: 600;
            background: var(--tab-bg);
            color: #334155;
            border: 1px solid transparent;
            cursor: pointer;
        }

        .tab-btn:hover {
            background: var(--tab-hover);
        }

        .tab-btn.active {
            background: var(--blue);
            color: #ffffff;
        }

        .panel-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 20px;
            margin-bottom: 20px;
        }

        .panel-title {
            margin: 0 0 14px;
            font-size: 1.15rem;
            font-weight: 700;
            color: #0f172a;
        }

        .filter-row {
            margin-bottom: 14px;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .filter-row label {
            font-weight: 700;
            font-size: 0.9rem;
        }

        select,
        input[type="text"],
        input[type="number"],
        input[type="date"],
        input[type="file"] {
            padding: 7px 10px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 0.9rem;
            background: #ffffff;
            color: var(--text);
        }

        input.score-box {
            width: 84px;
            text-align: left;
        }

        input.invalid-score {
            border-color: var(--danger);
            background: #fef2f2;
        }

        .btn {
            display: inline-block;
            padding: 7px 13px;
            border-radius: 6px;
            border: 1px solid transparent;
            background: var(--blue);
            color: #ffffff;
            font-size: 0.86rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
        }

        .btn:hover {
            background: var(--blue-hover);
        }

        .btn-approve {
            background: #15803d;
        }

        .btn-approve:hover {
            background: #166534;
        }

        .btn-reject,
        .btn-danger {
            background: var(--danger);
        }

        .btn-reject:hover,
        .btn-danger:hover {
            background: var(--danger-hover);
        }

        .alert-ok,
        .alert-err {
            padding: 11px 15px;
            border-radius: var(--radius);
            margin-bottom: 16px;
            font-weight: 600;
            font-size: 0.9rem;
        }

        .alert-ok {
            background: var(--success-bg);
            color: var(--success-text);
            border: 1px solid #86efac;
        }

        .alert-err {
            background: var(--error-bg);
            color: var(--error-text);
            border: 1px solid #fca5a5;
        }

        .table-responsive {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th,
        td {
            padding: 10px 12px;
            border-bottom: 1px solid var(--border);
            text-align: left;
            font-size: 0.9rem;
            vertical-align: middle;
        }

        th {
            background: var(--surface-alt);
            font-weight: 700;
            color: #1e293b;
            white-space: nowrap;
        }

        tbody tr:hover {
            background: #f8fafc;
        }

        .vis-hidden {
            display: inline-block;
            background: #fef3c7;
            color: #92400e;
            padding: 3px 9px;
            border-radius: 5px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .vis-visible {
            display: inline-block;
            background: var(--success-bg);
            color: var(--success-text);
            padding: 3px 9px;
            border-radius: 5px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .badge-pending,
        .badge-approved,
        .badge-rejected,
        .badge-delete {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 5px;
            font-size: 0.8rem;
            font-weight: 700;
        }

        .badge-pending {
            background: var(--warn-bg);
            color: var(--warn-text);
        }

        .badge-approved {
            background: var(--success-bg);
            color: var(--success-text);
        }

        .badge-rejected,
        .badge-delete {
            background: var(--error-bg);
            color: var(--error-text);
        }

        .inline-form {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }

        .form-stack {
            display: flex;
            flex-direction: column;
            gap: 12px;
            max-width: 560px;
        }

        .form-stack label {
            display: flex;
            flex-direction: column;
            gap: 5px;
            font-weight: 600;
            font-size: 0.9rem;
        }

        .toolbar-flex {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 12px;
        }

        .sub-box {
            margin-bottom: 16px;
            padding: 12px;
            background: var(--surface-alt);
            border-radius: var(--radius);
        }

        .sub-box-title {
            font-weight: 700;
            font-size: 0.92rem;
            margin: 0 0 8px;
        }
    </style>
</head>
<body>
<div class="page-wrap">
    <a class="back-link" href="dashboard.php">&larr; Back to Dashboard</a>
    <h1 class="page-title">Marks Control &amp; Assessment Management</h1>

    <?php if ($msg !== ''): ?>
        <div class="alert-ok"><?= mm_e($msg) ?></div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="alert-err"><?= $error ?></div>
    <?php endif; ?>

    <!-- Academic Session Selector -->
    <div class="session-card">
        <form method="get" id="sessionTermForm" class="inline-form">
            <input type="hidden" name="tab" value="<?= mm_e($active_tab) ?>">
            <?php if ($filter_class_id > 0): ?>
                <input type="hidden" name="class_id" value="<?= (int)$filter_class_id ?>">
            <?php endif; ?>
            <label for="session_term_select" class="session-label">Academic Session:</label>
            <select id="session_term_select" name="term_id" onchange="this.form.submit()">
                <?php if (!empty($terms)): ?>
                    <?php foreach ($terms as $t): ?>
                        <option value="<?= (int)$t['id'] ?>" <?= (int)$t['id'] === $selected_term_id ? 'selected' : '' ?>>
                            <?= mm_e($term_label($t)) ?>
                        </option>
                    <?php endforeach; ?>
                <?php else: ?>
                    <option value="<?= (int)$selected_term_id ?>">Year: 2019E.c. | Term: Semester 2</option>
                <?php endif; ?>
            </select>
        </form>
    </div>

    <!-- Primary Navigation Tabs -->
    <nav class="tab-bar" aria-label="Marks Sections">
        <?php foreach ($tabs_meta as $tab_key => $tab_label):
            $url = '?term_id=' . (int)$selected_term_id . '&tab=' . urlencode($tab_key);
            if ($filter_class_id > 0) {
                $url .= '&class_id=' . (int)$filter_class_id;
            }
            $is_active = ($active_tab === $tab_key);
        ?>
            <a href="<?= mm_e($url) ?>" class="tab-btn <?= $is_active ? 'active' : '' ?>">
                <?= mm_e($tab_label) ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <?php if ($active_tab === 'ledger'): ?>
        <!-- Recorded Results Ledger -->
        <div class="panel-card">
            <div class="toolbar-flex">
                <h2 class="panel-title" style="margin:0;">Recorded Results Ledger</h2>
                <input type="text" id="ledgerSearchInput" placeholder="Search student, subject, teacher..." style="width:250px;">
            </div>

            <div class="filter-row">
                <form method="get" id="ledgerClassFilterForm">
                    <input type="hidden" name="term_id" value="<?= (int)$selected_term_id ?>">
                    <input type="hidden" name="tab" value="ledger">
                    <label for="ledger_class_id">Filter by Class:</label>
                    <select id="ledger_class_id" name="class_id" onchange="this.form.submit()">
                        <option value="0">All Classes</option>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?= (int)$c['id'] ?>" <?= (int)$c['id'] === $filter_class_id ? 'selected' : '' ?>>
                                <?= mm_e($c['class_name'] . ($c['section'] ? ' - Sec ' . $c['section'] : '')) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>

            <div class="table-responsive">
                <table id="ledgerTable">
                    <thead>
                        <tr>
                            <th>Roll #</th>
                            <th>Student Code</th>
                            <th>Student Name</th>
                            <th>Class</th>
                            <th>Subject</th>
                            <th>Assessment</th>
                            <th>Teacher</th>
                            <th>Score</th>
                            <th>Max Score</th>
                            <th>Visibility</th>
                            <?php if ($is_admin || $is_teacher): ?>
                                <th>Action / Edit or Delete Request</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($mark_records)): ?>
                        <tr><td colspan="11">No recorded results found for this selection.</td></tr>
                    <?php else: ?>
                        <?php foreach ($mark_records as $m):
                            $teacher_full = trim(($m['teacher_first_name'] ?? '') . ' ' . ($m['teacher_last_name'] ?? ''));
                            $student_full = trim(($m['first_name'] ?? '') . ' ' . ($m['last_name'] ?? ''));
                            $class_display = $m['class_name'] ? ($m['class_name'] . ($m['section'] ? ' - Sec ' . $c['section'] : '')) : '';
                        ?>
                            <tr class="ledger-row">
                                <td><?= mm_e($m['roll_number'] ?? '') ?></td>
                                <td><?= mm_e($m['student_code'] ?? '') ?></td>
                                <td><?= mm_e($student_full) ?></td>
                                <td><?= mm_e($class_display) ?></td>
                                <td><?= mm_e($m['subject_name'] ?? ('#' . $m['subject_id'])) ?></td>
                                <td><?= mm_e($m['assessment_type']) ?></td>
                                <td><?= mm_e($teacher_full !== '' ? $teacher_full : ('Teacher #' . $m['teacher_id'])) ?></td>
                                <?php if ($is_admin): ?>
                                    <td colspan="2">
                                        <form method="post" class="inline-form">
                                            <input type="hidden" name="csrf_token" value="<?= mm_e($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="action" value="update">
                                            <input type="hidden" name="tab" value="ledger">
                                            <input type="hidden" name="mark_id" value="<?= (int)$m['id'] ?>">
                                            <input type="number" step="0.01" min="0" name="score" class="score-box" value="<?= mm_e(number_format((float)$m['score'], 2, '.', '')) ?>" required>
                                            <input type="number" step="0.01" min="1" name="max_score" class="score-box" value="<?= mm_e(number_format((float)$m['max_score'], 2, '.', '')) ?>" required>
                                            <button type="submit" class="btn">Save</button>
                                        </form>
                                    </td>
                                <?php else: ?>
                                    <td>
                                        <input type="text" readonly class="score-box" value="<?= mm_e(number_format((float)$m['score'], 2, '.', '')) ?>">
                                    </td>
                                    <td>
                                        <input type="text" readonly class="score-box" value="<?= mm_e(number_format((float)$m['max_score'], 2, '.', '')) ?>">
                                    </td>
                                <?php endif; ?>
                                <td>
                                    <?php if (mm_result_visible($m)): ?>
                                        <span class="vis-visible">Visible</span>
                                    <?php else: ?>
                                        <span class="vis-hidden">Hidden</span>
                                    <?php endif; ?>
                                </td>
                                <?php if ($is_admin || $is_teacher): ?>
                                    <td>
                                        <?php if ($is_admin): ?>
                                            <form method="post" class="inline-form" onsubmit="return confirm('Delete this mark record?');">
                                                <input type="hidden" name="csrf_token" value="<?= mm_e($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="tab" value="ledger">
                                                <input type="hidden" name="mark_id" value="<?= (int)$m['id'] ?>">
                                                <button type="submit" class="btn btn-danger">Delete</button>
                                            </form>
                                        <?php elseif ($is_teacher && (int)$m['teacher_id'] === $current_user_id): ?>
                                            <?php if ((int)$m['pending_requests'] > 0): ?>
                                                <span class="badge-pending">Pending School Principal / Vice Principal Approval</span>
                                            <?php else: ?>
                                                <form method="post" class="inline-form" style="margin-bottom:4px;">
                                                    <input type="hidden" name="csrf_token" value="<?= mm_e($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="action" value="request_update">
                                                    <input type="hidden" name="tab" value="requests">
                                                    <input type="hidden" name="mark_id" value="<?= (int)$m['id'] ?>">
                                                    <input type="number" step="0.01" min="0" max="<?= mm_e($m['max_score']) ?>" name="score" value="<?= mm_e($m['score']) ?>" required style="width:76px;" title="Requested new score">
                                                    <input type="text" name="reason" required placeholder="Reason for edit" style="width:135px;">
                                                    <button type="submit" class="btn">Request Edit</button>
                                                </form>
                                                <form method="post" class="inline-form" onsubmit="return confirm('Submit a request to delete this mark record?');">
                                                    <input type="hidden" name="csrf_token" value="<?= mm_e($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="action" value="request_delete">
                                                    <input type="hidden" name="tab" value="requests">
                                                    <input type="hidden" name="mark_id" value="<?= (int)$m['id'] ?>">
                                                    <input type="text" name="reason" required placeholder="Reason for deletion" style="width:170px;">
                                                    <button type="submit" class="btn btn-danger">Request Delete</button>
                                                </form>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($is_admin): ?>
        <div class="panel-card">
            <h2 class="panel-title">Result Visibility Window</h2>
            <form method="post" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?= mm_e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="publish_results">
                <input type="hidden" name="tab" value="ledger">
                <input type="hidden" name="term_id" value="<?= (int)$selected_term_id ?>">

                <label>Class:
                    <select name="publish_class_id">
                        <option value="0">All Classes</option>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?= (int)$c['id'] ?>">
                                <?= mm_e($c['class_name'] . ($c['section'] ? ' - Sec ' . $c['section'] : '')) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label>Start Date:
                    <input type="date" name="result_start_date">
                </label>

                <label>End Date:
                    <input type="date" name="result_end_date">
                </label>

                <label>
                    <input type="checkbox" name="results_active" value="1" checked> Results Active
                </label>

                <button type="submit" class="btn">Update Visibility</button>
            </form>
        </div>
        <?php endif; ?>

    <?php elseif ($active_tab === 'marklist'): ?>
        <!-- Student Marklist & Totals -->
        <div class="panel-card">
            <div class="toolbar-flex">
                <h2 class="panel-title" style="margin:0;">Student Marklist &amp; Totals</h2>
                <a class="btn" href="?action=export_marklist_excel&amp;term_id=<?= (int)$selected_term_id ?>&amp;marklist_class_id=<?= (int)$marklist_class_id ?>">
                    Export Marklist CSV
                </a>
            </div>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Roll #</th>
                            <th>Student Code</th>
                            <th>Student Name</th>
                            <th>Class</th>
                            <th>Subject</th>
                            <?php foreach ($marklist_data['types'] as $ast): ?>
                                <th><?= mm_e($ast) ?></th>
                            <?php endforeach; ?>
                            <th>Total</th>
                            <th>Remark</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($marklist_data['rows'])): ?>
                        <tr><td colspan="<?= 7 + count($marklist_data['types']) ?>">No marklist records for this term.</td></tr>
                    <?php else: ?>
                        <?php foreach ($marklist_data['rows'] as $row):
                            $scores = $marklist_data['cells'][$row['student_id']][$row['subject_id']] ?? [];
                            $total = min(100, array_sum($scores));
                        ?>
                            <tr>
                                <td><?= mm_e($row['roll_number'] ?? '') ?></td>
                                <td><?= mm_e($row['student_code']) ?></td>
                                <td><?= mm_e(trim($row['first_name'] . ' ' . $row['last_name'])) ?></td>
                                <td><?= mm_e($row['class_name'] . ' - Sec ' . $row['section']) ?></td>
                                <td><?= mm_e($row['subject_name']) ?></td>
                                <?php foreach ($marklist_data['types'] as $ast): ?>
                                    <td><?= mm_e($scores[$ast] ?? '-') ?></td>
                                <?php endforeach; ?>
                                <td><strong><?= mm_e($total) ?></strong></td>
                                <td><?= $total >= 50 ? 'Pass' : 'Fail' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <?php elseif ($active_tab === 'single' && $can_enter_marks): ?>
        <!-- Single Score Entry -->
        <div class="panel-card">
            <h2 class="panel-title">Single Score Entry</h2>
            <form method="post" id="singleMarkForm" class="form-stack">
                <input type="hidden" name="csrf_token" value="<?= mm_e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="create">
                <input type="hidden" name="tab" value="single">
                <input type="hidden" name="term_id" value="<?= (int)$selected_term_id ?>">

                <label>Student
                    <select name="student_id" required>
                        <option value="">-- Select Student --</option>
                        <?php foreach ($students_list as $stu): ?>
                            <option value="<?= (int)$stu['id'] ?>">
                                <?= mm_e($stu['student_code'] . ' - ' . $stu['first_name'] . ' ' . $stu['last_name'] . ' (' . ($stu['class_name'] ?? '') . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label>Subject
                    <select name="subject_id" required>
                        <option value="">-- Select Subject --</option>
                        <?php foreach ($subjects as $s): ?>
                            <option value="<?= (int)$s['subject_id'] ?>"><?= mm_e($s['subject_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label>Assessment Type
                    <input type="text" name="assessment_type" required placeholder="e.g. Quiz 1, Midterm, Final">
                </label>

                <label>Score
                    <input type="number" step="0.01" min="0" name="score" id="single_score" required>
                </label>

                <label>Max Score
                    <input type="number" step="0.01" min="1" name="max_score" id="single_max_score" value="100" required>
                </label>

                <div><button type="submit" class="btn">Save Mark</button></div>
            </form>
        </div>

    <?php elseif ($active_tab === 'bulk' && $can_enter_marks): ?>
        <!-- Bulk Class Score Entry -->
        <div class="panel-card">
            <h2 class="panel-title">Bulk Class Score Entry</h2>
            <form method="post" id="bulkMarkForm">
                <input type="hidden" name="csrf_token" value="<?= mm_e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="bulk_create">
                <input type="hidden" name="tab" value="bulk">
                <input type="hidden" name="term_id" value="<?= (int)$selected_term_id ?>">

                <div class="inline-form" style="margin-bottom:14px;">
                    <label>Class:
                        <select name="bulk_class_id" id="bulk_class_id" required>
                            <option value="">-- Select Class --</option>
                            <?php foreach ($classes as $c): ?>
                                <option value="<?= (int)$c['id'] ?>" <?= (int)$c['id'] === $filter_class_id ? 'selected' : '' ?>>
                                    <?= mm_e($c['class_name'] . ($c['section'] ? ' - Sec ' . $c['section'] : '')) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label>Subject:
                        <select name="bulk_subject_id" required>
                            <option value="">-- Select Subject --</option>
                            <?php foreach ($subjects as $s): ?>
                                <option value="<?= (int)$s['subject_id'] ?>"><?= mm_e($s['subject_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label>Assessment Type:
                        <input type="text" name="bulk_assessment_type" required placeholder="e.g. Quiz 1">
                    </label>

                    <label>Max Score:
                        <input type="number" step="0.01" min="1" name="bulk_max_score" id="bulk_max_score" value="100" required style="width:90px;">
                    </label>
                </div>

                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Student Code</th>
                                <th>Student Name</th>
                                <th>Class</th>
                                <th>Score</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($students_list as $stu): ?>
                            <tr class="bulk-stu-row" data-class-id="<?= (int)($stu['class_id'] ?? 0) ?>">
                                <td><?= mm_e($stu['student_code']) ?></td>
                                <td><?= mm_e($stu['first_name'] . ' ' . $stu['last_name']) ?></td>
                                <td><?= mm_e(($stu['class_name'] ?? '') . ($stu['section'] ? ' - Sec ' . $stu['section'] : '')) ?></td>
                                <td>
                                    <input type="number" step="0.01" min="0" class="bulk-score-input" name="bulk_scores[<?= (int)$stu['id'] ?>]" placeholder="Leave blank to skip">
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p><button type="submit" class="btn">Save Bulk Marks</button></p>
            </form>
        </div>

    <?php elseif ($active_tab === 'csv' && $can_enter_marks): ?>
        <!-- CSV Bulk Upload -->
        <div class="panel-card">
            <div class="toolbar-flex">
                <h2 class="panel-title" style="margin:0;">CSV Bulk Upload</h2>
                <a class="btn" href="?action=download_sample_csv">Download Sample CSV</a>
            </div>
            <form method="post" enctype="multipart/form-data" class="form-stack">
                <input type="hidden" name="csrf_token" value="<?= mm_e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="csv_import">
                <input type="hidden" name="tab" value="csv">
                <input type="hidden" name="term_id" value="<?= (int)$selected_term_id ?>">

                <label>Subject
                    <select name="csv_subject_id" required>
                        <option value="">-- Select Subject --</option>
                        <?php foreach ($subjects as $s): ?>
                            <option value="<?= (int)$s['subject_id'] ?>"><?= mm_e($s['subject_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label>Assessment Type
                    <input type="text" name="csv_assessment_type" required placeholder="e.g. Midterm">
                </label>

                <label>Default Max Score
                    <input type="number" step="0.01" min="1" name="csv_max_score" value="100" required>
                </label>

                <label>CSV File
                    <input type="file" name="csv_file" accept=".csv" required>
                </label>

                <div><button type="submit" class="btn">Upload &amp; Import CSV</button></div>
            </form>
        </div>

    <?php elseif ($active_tab === 'requests'): ?>
        <!-- Edit & Delete Requests (Teacher Submission & School Principal / Vice Principal Approval) -->
        <div class="panel-card">
            <div class="toolbar-flex">
                <h2 class="panel-title" style="margin:0;">
                    Mark Edit &amp; Delete Requests <?= ($is_approver || $is_admin) ? '(School Principal & Vice Principal Approval)' : '(My Submitted Requests)' ?>
                </h2>
                <?php if ($is_approver || $is_admin): ?>
                    <a class="btn" href="approve_mark_edit_request.php?status=pending">Open Approval Queue</a>
                <?php endif; ?>
            </div>

            <?php if ($is_teacher && !$is_approver && !$is_admin): ?>
                <div class="sub-box">
                    <div class="sub-box-title">Request Mark Edit</div>
                    <form method="post" class="inline-form">
                        <input type="hidden" name="csrf_token" value="<?= mm_e($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="request_update">
                        <input type="hidden" name="tab" value="requests">

                        <label>Mark Record:
                            <select name="mark_id" required>
                                <option value="">-- Select Your Recorded Mark --</option>
                                <?php foreach ($mark_records as $m): ?>
                                    <option value="<?= (int)$m['id'] ?>">
                                        <?= mm_e(($m['student_code'] ?? '') . ' - ' . ($m['first_name'] ?? '') . ' ' . ($m['last_name'] ?? '') . ' | ' . ($m['subject_name'] ?? '') . ' (' . $m['assessment_type'] . ': ' . $m['score'] . '/' . $m['max_score'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>

                        <label>New Score:
                            <input type="number" step="0.01" min="0" name="score" required style="width:90px;">
                        </label>

                        <label>Reason:
                            <input type="text" name="reason" required placeholder="Reason for requesting mark edit" style="width:230px;">
                        </label>

                        <button type="submit" class="btn">Submit Edit Request</button>
                    </form>
                </div>

                <div class="sub-box">
                    <div class="sub-box-title">Request Mark Deletion</div>
                    <form method="post" class="inline-form" onsubmit="return confirm('Submit a request to delete this mark record?');">
                        <input type="hidden" name="csrf_token" value="<?= mm_e($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="request_delete">
                        <input type="hidden" name="tab" value="requests">

                        <label>Mark Record to Delete:
                            <select name="mark_id" required>
                                <option value="">-- Select Your Recorded Mark --</option>
                                <?php foreach ($mark_records as $m): ?>
                                    <option value="<?= (int)$m['id'] ?>">
                                        <?= mm_e(($m['student_code'] ?? '') . ' - ' . ($m['first_name'] ?? '') . ' ' . ($m['last_name'] ?? '') . ' | ' . ($m['subject_name'] ?? '') . ' (' . $m['assessment_type'] . ': ' . $m['score'] . '/' . $m['max_score'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>

                        <label>Deletion Reason:
                            <input type="text" name="reason" required placeholder="Reason for requesting mark deletion" style="width:260px;">
                        </label>

                        <button type="submit" class="btn btn-danger">Submit Delete Request</button>
                    </form>
                </div>
            <?php endif; ?>

            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Request Type</th>
                            <th>Teacher</th>
                            <th>Student</th>
                            <th>Subject</th>
                            <th>Old Score</th>
                            <th>New Score</th>
                            <th>Reason</th>
                            <th>Status</th>
                            <th>School Principal / Vice Principal Decision</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($edit_requests)): ?>
                        <tr><td colspan="10">No mark edit or delete requests found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($edit_requests as $r):
                            $st = strtolower((string)($r['status'] ?? 'pending'));
                            $badge = $st === 'approved' ? 'badge-approved' : ($st === 'rejected' ? 'badge-rejected' : 'badge-pending');
                            $is_del_req = mm_is_delete_request($r);
                            $clean_reason = preg_replace('/^\[DELETE REQUEST\]\s*/i', '', (string)($r['reason'] ?? ''));
                        ?>
                            <tr>
                                <td><?= (int)$r['id'] ?></td>
                                <td>
                                    <?php if ($is_del_req): ?>
                                        <span class="badge-delete">Delete Mark</span>
                                    <?php else: ?>
                                        <span class="badge-pending">Edit Mark</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= mm_e(trim(($r['t_first'] ?? '') . ' ' . ($r['t_last'] ?? ''))) ?></td>
                                <td><?= mm_e(trim(($r['s_first'] ?? '') . ' ' . ($r['s_last'] ?? ''))) ?> (<?= mm_e($r['student_code'] ?? '') ?>)</td>
                                <td><?= mm_e($r['subject_name'] ?? ('#' . ($r['subject_id'] ?? ''))) ?></td>
                                <td><?= mm_e($r['old_score'] ?? '-') ?></td>
                                <td><?= $is_del_req ? '<em>Delete</em>' : mm_e($r['new_score'] ?? '-') ?></td>
                                <td><?= mm_e($clean_reason) ?></td>
                                <td><span class="<?= $badge ?>"><?= mm_e($r['status'] ?? 'Pending') ?></span></td>
                                <td>
                                    <?php if (($is_approver || $is_admin) && $st === 'pending'): ?>
                                        <form method="post" class="inline-form">
                                            <input type="hidden" name="csrf_token" value="<?= mm_e($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="action" value="review_request">
                                            <input type="hidden" name="tab" value="requests">
                                            <input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
                                            <input type="text" name="review_note" placeholder="Review note (optional)" style="width:150px;">
                                            <button type="submit" name="decision" value="approve" class="btn btn-approve" onclick="return confirm('<?= $is_del_req ? 'Approve deletion of this mark record?' : 'Approve this mark edit?' ?>');">Approve</button>
                                            <button type="submit" name="decision" value="reject" class="btn btn-reject">Reject</button>
                                        </form>
                                    <?php else: ?>
                                        <?= mm_e($r['review_note'] ?? ($st === 'pending' ? 'Awaiting school principal or vice principal approval' : 'Reviewed')) ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php else: ?>
        <div class="panel-card">
            <p>You do not have permission to view this tab.</p>
        </div>
    <?php endif; ?>
</div>

<script>
(function () {
    // Bulk class row filtering
    const bulkClassSelect = document.getElementById('bulk_class_id');
    const bulkRows = document.querySelectorAll('.bulk-stu-row');
    const bulkMaxInput = document.getElementById('bulk_max_score');

    function filterBulkRows() {
        if (!bulkClassSelect || !bulkRows.length) return;
        const selectedClass = bulkClassSelect.value;
        bulkRows.forEach((row) => {
            const show = !selectedClass || row.dataset.classId === selectedClass;
            row.style.display = show ? '' : 'none';
            if (!show) {
                const inp = row.querySelector('.bulk-score-input');
                if (inp) inp.value = '';
            }
        });
    }

    if (bulkClassSelect) {
        bulkClassSelect.addEventListener('change', filterBulkRows);
        filterBulkRows();
    }

    // Client-side score bounds validation
    function checkScore(input, maxVal) {
        if (!input || input.value === '') {
            if (input) input.classList.remove('invalid-score');
            return true;
        }
        const v = parseFloat(input.value);
        const m = parseFloat(maxVal);
        const ok = !Number.isNaN(v) && !Number.isNaN(m) && m > 0 && v >= 0 && v <= m;
        input.classList.toggle('invalid-score', !ok);
        return ok;
    }

    const singleScore = document.getElementById('single_score');
    const singleMax = document.getElementById('single_max_score');
    const singleForm = document.getElementById('singleMarkForm');
    if (singleScore && singleMax) {
        singleScore.addEventListener('input', () => checkScore(singleScore, singleMax.value));
        singleMax.addEventListener('input', () => checkScore(singleScore, singleMax.value));
    }
    if (singleForm) {
        singleForm.addEventListener('submit', (e) => {
            if (!checkScore(singleScore, singleMax ? singleMax.value : 100)) {
                e.preventDefault();
                alert('Score must be between 0 and Max Score.');
            }
        });
    }

    const bulkForm = document.getElementById('bulkMarkForm');
    if (bulkForm && bulkMaxInput) {
        bulkForm.querySelectorAll('.bulk-score-input').forEach((inp) => {
            inp.addEventListener('input', () => checkScore(inp, bulkMaxInput.value));
        });
        bulkMaxInput.addEventListener('input', () => {
            bulkForm.querySelectorAll('.bulk-score-input').forEach((inp) => checkScore(inp, bulkMaxInput.value));
        });
        bulkForm.addEventListener('submit', (e) => {
            let bad = false;
            bulkForm.querySelectorAll('.bulk-score-input').forEach((inp) => {
                if (!checkScore(inp, bulkMaxInput.value)) bad = true;
            });
            if (bad) {
                e.preventDefault();
                alert('One or more scores are out of range.');
            }
        });
    }

    // Quick search in Recorded Results Ledger
    const searchInput = document.getElementById('ledgerSearchInput');
    const ledgerRows = document.querySelectorAll('.ledger-row');
    if (searchInput && ledgerRows.length) {
        searchInput.addEventListener('input', () => {
            const q = searchInput.value.trim().toLowerCase();
            ledgerRows.forEach((tr) => {
                tr.style.display = tr.textContent.toLowerCase().includes(q) ? '' : 'none';
            });
        });
    }
})();
</script>
</body>
</html>