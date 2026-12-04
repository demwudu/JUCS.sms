<?php
// manage_club.php - Club Workspace: Reports, Projects, Peer Viewing, Attendance & Final School Report
require_once 'config/db.php';
require_once 'includes/auth.php';

authorize(['super_admin', 'admin', 'school_principal', 'vice_principal', 'club_leader', 'teacher', 'student']);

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

$current_user_id = (int)($_SESSION['user_id'] ?? 0);

// Resolve user info and role
$user_stmt = $pdo->prepare("
    SELECT u.id, u.first_name, u.last_name, u.username, u.role_id, r.role_name
    FROM users u
    LEFT JOIN roles r ON u.role_id = r.id
    WHERE u.id = ?
    LIMIT 1
");
$user_stmt->execute([$current_user_id]);
$current_user = $user_stmt->fetch(PDO::FETCH_ASSOC) ?: [];
$role_name = strtolower(trim($current_user['role_name'] ?? ($_SESSION['role'] ?? 'student')));

// Ensure club tables exist (safe initialization)
$ddl_statements = [
    "CREATE TABLE IF NOT EXISTS `club_members` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `club_id` INT UNSIGNED NOT NULL,
        `user_id` INT UNSIGNED NOT NULL,
        `member_role` ENUM('leader', 'teacher', 'student') NOT NULL DEFAULT 'student',
        `joined_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY `uq_club_user` (`club_id`, `user_id`),
        KEY `idx_cm_user` (`user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `club_submissions` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `club_id` INT UNSIGNED NOT NULL,
        `user_id` INT UNSIGNED NOT NULL,
        `author_role` VARCHAR(30) NOT NULL,
        `submission_type` ENUM('report', 'project') NOT NULL,
        `title` VARCHAR(200) NOT NULL,
        `description` TEXT,
        `file_path` VARCHAR(255) DEFAULT NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY `idx_cs_club` (`club_id`, `created_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `club_attendance` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `club_id` INT UNSIGNED NOT NULL,
        `user_id` INT UNSIGNED NOT NULL,
        `member_role` ENUM('teacher', 'student') NOT NULL,
        `attendance_date` DATE NOT NULL,
        `status` ENUM('Present', 'Absent', 'Late', 'Excused') NOT NULL DEFAULT 'Present',
        `remarks` VARCHAR(255) DEFAULT NULL,
        `recorded_by` INT UNSIGNED NOT NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY `uq_club_att` (`club_id`, `user_id`, `attendance_date`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS `club_final_reports` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `club_id` INT UNSIGNED NOT NULL,
        `prepared_by` INT UNSIGNED NOT NULL,
        `report_title` VARCHAR(200) NOT NULL,
        `summary` LONGTEXT NOT NULL,
        `highlights` TEXT,
        `challenges` TEXT,
        `status` ENUM('Draft', 'Submitted to School') NOT NULL DEFAULT 'Submitted to School',
        `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY `uq_club_final_report` (`club_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];
foreach ($ddl_statements as $sql) {
    try {
        $pdo->exec($sql);
    } catch (PDOException $e) {
        // Ignore if table has existing schema or tablespace issue
    }
}

// Detect clubs table name (`culbe` or `clubs`)
$clubs = [];
$club_name_col = 'clube_name';
$clubs_table = 'culbe';
try {
    $cols = $pdo->query("SHOW COLUMNS FROM `culbe`")->fetchAll(PDO::FETCH_COLUMN);
    if (in_array('club_name', $cols, true)) {
        $club_name_col = 'club_name';
    }
    $clubs = $pdo->query("SELECT id, `{$club_name_col}` AS club_name FROM `culbe` ORDER BY `{$club_name_col}` ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    try {
        $clubs_table = 'clubs';
        $club_name_col = 'club_name';
        $clubs = $pdo->query("SELECT id, `club_name` FROM `clubs` ORDER BY `club_name` ASC")->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e2) {
        $clubs = [];
    }
}

// Determine which clubs this user leads
$led_club_ids = [];
try {
    $cl_stmt = $pdo->prepare("
        SELECT c.id
        FROM `{$clubs_table}` c
        JOIN club_leaders cl ON LOWER(TRIM(cl.club_name)) = LOWER(TRIM(c.`{$club_name_col}`))
        WHERE cl.teacher_id = ?
    ");
    $cl_stmt->execute([$current_user_id]);
    $led_club_ids = array_map('intval', $cl_stmt->fetchAll(PDO::FETCH_COLUMN));
} catch (PDOException $e) {
    $led_club_ids = [];
}

$is_admin_or_mgmt = in_array($role_name, ['super_admin', 'admin', 'school_principal', 'vice_principal'], true);
$is_club_leader = ($role_name === 'club_leader') || !empty($led_club_ids);

// Available clubs for dropdown
$available_clubs = $clubs;
if (!$is_admin_or_mgmt && $role_name === 'club_leader' && !empty($led_club_ids)) {
    $filtered = array_filter($clubs, static fn($c) => in_array((int)$c['id'], $led_club_ids, true));
    if (!empty($filtered)) {
        $available_clubs = array_values($filtered);
    }
}

$selected_club_id = (int)($_GET['club_id'] ?? $_POST['club_id'] ?? ($available_clubs[0]['id'] ?? 0));
if ($selected_club_id === 0 && !empty($available_clubs)) {
    $selected_club_id = (int)$available_clubs[0]['id'];
}

$can_manage_selected_club = $is_admin_or_mgmt || in_array($selected_club_id, $led_club_ids, true);
$can_submit_work = in_array($role_name, ['teacher', 'student', 'club_leader', 'admin', 'super_admin'], true);

$selected_club_name = 'Selected Club';
foreach ($clubs as $c) {
    if ((int)$c['id'] === $selected_club_id) {
        $selected_club_name = $c['club_name'];
        break;
    }
}

// ==========================================
// GET EXPORTS: FINAL REPORT CSV & ATTENDANCE CSV
// ==========================================
if (isset($_GET['export']) && $selected_club_id > 0) {
    $export_type = $_GET['export'];

    if ($export_type === 'final_report_csv' && $can_manage_selected_club) {
        while (ob_get_level()) {
            ob_end_clean();
        }
        $slug = preg_replace('/[^a-z0-9]+/i', '_', strtolower($selected_club_name));
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="final_report_' . $slug . '_' . date('Y-m-d') . '.csv"');
        header('Cache-Control: max-age=0');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");

        $fr_stmt = $pdo->prepare("
            SELECT fr.*, u.first_name, u.last_name, u.username
            FROM club_final_reports fr
            LEFT JOIN users u ON fr.prepared_by = u.id
            WHERE fr.club_id = ?
            LIMIT 1
        ");
        $fr_stmt->execute([$selected_club_id]);
        $fr = $fr_stmt->fetch(PDO::FETCH_ASSOC);

        fputcsv($out, ['Club Name', $selected_club_name]);
        fputcsv($out, ['Report Title', $fr['report_title'] ?? ($selected_club_name . ' - End of Term Report')]);
        fputcsv($out, ['Status', $fr['status'] ?? 'Draft']);
        fputcsv($out, ['Prepared By', $fr ? trim(($fr['first_name'] ?? '') . ' ' . ($fr['last_name'] ?? '')) : 'N/A']);
        fputcsv($out, ['Last Updated', $fr['updated_at'] ?? 'N/A']);
        fputcsv($out, []);
        fputcsv($out, ['Section', 'Details']);
        fputcsv($out, ['Overall Summary & Participation', $fr['summary'] ?? '']);
        fputcsv($out, ['Key Projects & Achievements', $fr['highlights'] ?? '']);
        fputcsv($out, ['Challenges & Recommendations', $fr['challenges'] ?? '']);

        fclose($out);
        exit;
    }

    if ($export_type === 'attendance_csv' && $can_manage_selected_club) {
        while (ob_get_level()) {
            ob_end_clean();
        }
        $filter_date = trim($_GET['att_date'] ?? '');
        $slug = preg_replace('/[^a-z0-9]+/i', '_', strtolower($selected_club_name));
        $suffix = ($filter_date !== '') ? $filter_date : date('Y-m-d');
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="club_attendance_' . $slug . '_' . $suffix . '.csv"');
        header('Cache-Control: max-age=0');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Club Name', 'Date', 'Member Name', 'Username', 'Role', 'Status', 'Remarks']);

        $sql = "
            SELECT ca.attendance_date, ca.member_role, ca.status, ca.remarks,
                   u.first_name, u.last_name, u.username
            FROM club_attendance ca
            JOIN users u ON ca.user_id = u.id
            WHERE ca.club_id = ?
        ";
        $params = [$selected_club_id];
        if ($filter_date !== '') {
            $sql .= " AND ca.attendance_date = ?";
            $params[] = $filter_date;
        }
        $sql .= " ORDER BY ca.attendance_date DESC, FIELD(ca.member_role, 'teacher', 'student'), u.first_name ASC";

        $att_exp = $pdo->prepare($sql);
        $att_exp->execute($params);
        foreach ($att_exp->fetchAll(PDO::FETCH_ASSOC) as $r) {
            fputcsv($out, [
                $selected_club_name,
                $r['attendance_date'],
                trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')),
                $r['username'] ?? '',
                ucfirst($r['member_role']),
                $r['status'],
                $r['remarks'] ?? '',
            ]);
        }

        fclose($out);
        exit;
    }
}

$msg = '';
$error = '';

// Helper for safe file upload
function handleClubFileUpload(array $file, string &$err): ?string {
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $err = "File upload failed (error code {$file['error']}).";
        return null;
    }
    $max_bytes = 10 * 1024 * 1024; // 10 MB
    if (($file['size'] ?? 0) > $max_bytes) {
        $err = "File size must be 10 MB or less.";
        return null;
    }
    $allowed_ext = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'txt', 'zip', 'png', 'jpg', 'jpeg'];
    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed_ext, true)) {
        $err = "Unsupported file type (.{$ext}). Allowed: PDF, Word, PowerPoint, Excel, TXT, ZIP, or images.";
        return null;
    }
    $upload_dir = __DIR__ . '/uploads/clubs';
    if (!is_dir($upload_dir) && !mkdir($upload_dir, 0755, true)) {
        $err = "Could not create upload directory.";
        return null;
    }
    $safe_name = 'club_' . time() . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    $dest_path = $upload_dir . '/' . $safe_name;
    if (!move_uploaded_file($file['tmp_name'], $dest_path)) {
        $err = "Failed to save uploaded file.";
        return null;
    }
    return 'uploads/clubs/' . $safe_name;
}

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        die("CSRF verification failed.");
    }

    $action = $_POST['action'] ?? '';
    $post_club_id = (int)($_POST['club_id'] ?? $selected_club_id);
    $selected_club_id = $post_club_id;
    $can_manage_selected_club = $is_admin_or_mgmt || in_array($selected_club_id, $led_club_ids, true);
    foreach ($clubs as $c) {
        if ((int)$c['id'] === $selected_club_id) {
            $selected_club_name = $c['club_name'];
            break;
        }
    }

    // 1. Teacher or Student uploads Report or Project
    if ($action === 'upload_work') {
        if (!$can_submit_work) {
            $error = "You do not have permission to upload club work.";
        } elseif ($selected_club_id <= 0) {
            $error = "Please select a valid club.";
        } else {
            $sub_type = in_array($_POST['submission_type'] ?? '', ['report', 'project'], true) ? $_POST['submission_type'] : 'report';
            $title = trim($_POST['title'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $upload_err = '';
            $file_path = handleClubFileUpload($_FILES['work_file'] ?? [], $upload_err);

            if ($upload_err !== '') {
                $error = $upload_err;
            } elseif ($title === '') {
                $error = "Please provide a title for your {$sub_type}.";
            } else {
                try {
                    $m_role = ($role_name === 'teacher') ? 'teacher' : (($role_name === 'club_leader') ? 'leader' : 'student');
                    $mem_stmt = $pdo->prepare("
                        INSERT IGNORE INTO club_members (club_id, user_id, member_role)
                        VALUES (?, ?, ?)
                    ");
                    $mem_stmt->execute([$selected_club_id, $current_user_id, $m_role]);

                    $ins = $pdo->prepare("
                        INSERT INTO club_submissions (club_id, user_id, author_role, submission_type, title, description, file_path)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");
                    $ins->execute([$selected_club_id, $current_user_id, $role_name, $sub_type, $title, $description, $file_path]);
                    $msg = ucfirst($sub_type) . " uploaded successfully.";
                } catch (PDOException $e) {
                    $error = "Failed to save submission: " . $e->getMessage();
                }
            }
        }
    }

    // 2. Club Leader adds a member (student or teacher) to the club roster
    if ($action === 'add_member') {
        if (!$can_manage_selected_club) {
            $error = "Only the assigned Club Leader or Administrator can add club members.";
        } else {
            $member_user_id = (int)($_POST['member_user_id'] ?? 0);
            $member_role = in_array($_POST['member_role'] ?? '', ['student', 'teacher'], true) ? $_POST['member_role'] : 'student';
            if ($selected_club_id > 0 && $member_user_id > 0) {
                try {
                    $stmt = $pdo->prepare("
                        INSERT INTO club_members (club_id, user_id, member_role)
                        VALUES (?, ?, ?)
                        ON DUPLICATE KEY UPDATE member_role = VALUES(member_role)
                    ");
                    $stmt->execute([$selected_club_id, $member_user_id, $member_role]);
                    $msg = "Club member added/updated.";
                } catch (PDOException $e) {
                    $error = "Failed to add member: " . $e->getMessage();
                }
            } else {
                $error = "Please choose a club and a person.";
            }
        }
    }

    // 3. Club Leader takes attendance of students and teachers
    if ($action === 'save_attendance') {
        if (!$can_manage_selected_club) {
            $error = "Only the assigned Club Leader or Administrator can record attendance.";
        } else {
            $att_date = $_POST['attendance_date'] ?? date('Y-m-d');
            $statuses = $_POST['att_status'] ?? [];
            $roles_map = $_POST['att_role'] ?? [];
            $remarks_map = $_POST['att_remarks'] ?? [];

            if ($selected_club_id > 0 && !empty($statuses)) {
                try {
                    $pdo->beginTransaction();
                    $att_stmt = $pdo->prepare("
                        INSERT INTO club_attendance (club_id, user_id, member_role, attendance_date, status, remarks, recorded_by)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE
                            member_role = VALUES(member_role),
                            status = VALUES(status),
                            remarks = VALUES(remarks),
                            recorded_by = VALUES(recorded_by)
                    ");
                    $saved_count = 0;
                    foreach ($statuses as $uid => $st) {
                        $uid_int = (int)$uid;
                        $st_clean = in_array($st, ['Present', 'Absent', 'Late', 'Excused'], true) ? $st : 'Present';
                        $r_clean = in_array($roles_map[$uid] ?? '', ['teacher', 'student'], true) ? $roles_map[$uid] : 'student';
                        $rem_clean = trim($remarks_map[$uid] ?? '');
                        $att_stmt->execute([$selected_club_id, $uid_int, $r_clean, $att_date, $st_clean, $rem_clean, $current_user_id]);
                        $saved_count++;
                    }
                    $pdo->commit();
                    $msg = "Attendance recorded for {$saved_count} members on {$att_date}.";
                } catch (Exception $e) {
                    $pdo->rollBack();
                    $error = "Failed to save attendance: " . $e->getMessage();
                }
            } else {
                $error = "No attendance records to save.";
            }
        }
    }

    // 4. Club Leader prepares final report to the school
    if ($action === 'save_final_report') {
        if (!$can_manage_selected_club) {
            $error = "Only the assigned Club Leader or Administrator can prepare the final school report.";
        } else {
            $report_title = trim($_POST['report_title'] ?? '');
            $summary = trim($_POST['summary'] ?? '');
            $highlights = trim($_POST['highlights'] ?? '');
            $challenges = trim($_POST['challenges'] ?? '');
            $rep_status = (($_POST['report_action'] ?? 'submit') === 'draft') ? 'Draft' : 'Submitted to School';

            if ($selected_club_id > 0 && $report_title !== '' && $summary !== '') {
                try {
                    $rep_stmt = $pdo->prepare("
                        INSERT INTO club_final_reports (club_id, prepared_by, report_title, summary, highlights, challenges, status)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE
                            prepared_by = VALUES(prepared_by),
                            report_title = VALUES(report_title),
                            summary = VALUES(summary),
                            highlights = VALUES(highlights),
                            challenges = VALUES(challenges),
                            status = VALUES(status)
                    ");
                    $rep_stmt->execute([$selected_club_id, $current_user_id, $report_title, $summary, $highlights, $challenges, $rep_status]);
                    $msg = ($rep_status === 'Draft')
                        ? "Final school report saved as draft."
                        : "Final club report submitted to the school.";
                } catch (PDOException $e) {
                    $error = "Failed to save final report: " . $e->getMessage();
                }
            } else {
                $error = "Please enter both a report title and summary.";
            }
        }
    }
}

// Fetch submissions for the selected club
$submissions = [];
if ($selected_club_id > 0) {
    try {
        $sub_q = $pdo->prepare("
            SELECT cs.*, u.first_name, u.last_name, u.username
            FROM club_submissions cs
            JOIN users u ON cs.user_id = u.id
            WHERE cs.club_id = ?
            ORDER BY cs.created_at DESC
        ");
        $sub_q->execute([$selected_club_id]);
        $submissions = $sub_q->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
}

// Fetch club members (teachers & students)
$club_members = [];
if ($selected_club_id > 0) {
    try {
        $mem_q = $pdo->prepare("
            SELECT cm.user_id, cm.member_role, u.first_name, u.last_name, u.username
            FROM club_members cm
            JOIN users u ON cm.user_id = u.id
            WHERE cm.club_id = ?
            ORDER BY FIELD(cm.member_role, 'teacher', 'student'), u.first_name ASC, u.last_name ASC
        ");
        $mem_q->execute([$selected_club_id]);
        $club_members = $mem_q->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
}

// All teachers and students
$all_teachers_students = [];
try {
    $all_teachers_students = $pdo->query("
        SELECT u.id, u.first_name, u.last_name, u.username, LOWER(COALESCE(r.role_name, 'student')) AS role_name
        FROM users u
        LEFT JOIN roles r ON u.role_id = r.id
        WHERE LOWER(COALESCE(r.role_name, '')) IN ('teacher', 'student')
        ORDER BY role_name ASC, u.first_name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Attendance date & existing records
$attendance_date = $_GET['att_date'] ?? date('Y-m-d');
$attendance_by_user = [];
$attendance_history = [];
if ($selected_club_id > 0) {
    try {
        $att_d_stmt = $pdo->prepare("SELECT * FROM club_attendance WHERE club_id = ? AND attendance_date = ?");
        $att_d_stmt->execute([$selected_club_id, $attendance_date]);
        foreach ($att_d_stmt->fetchAll(PDO::FETCH_ASSOC) as $a_row) {
            $attendance_by_user[(int)$a_row['user_id']] = $a_row;
        }

        $att_h_stmt = $pdo->prepare("
            SELECT ca.*, u.first_name, u.last_name
            FROM club_attendance ca
            JOIN users u ON ca.user_id = u.id
            WHERE ca.club_id = ?
            ORDER BY ca.attendance_date DESC, FIELD(ca.member_role, 'teacher', 'student'), u.first_name ASC
            LIMIT 100
        ");
        $att_h_stmt->execute([$selected_club_id]);
        $attendance_history = $att_h_stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {}
}

// Fetch existing final report for selected club
$final_report = null;
if ($selected_club_id > 0) {
    try {
        $fr_stmt = $pdo->prepare("
            SELECT fr.*, u.first_name, u.last_name
            FROM club_final_reports fr
            LEFT JOIN users u ON fr.prepared_by = u.id
            WHERE fr.club_id = ?
            LIMIT 1
        ");
        $fr_stmt->execute([$selected_club_id]);
        $final_report = $fr_stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (PDOException $e) {}
}

$active_tab = $_GET['tab'] ?? ($can_manage_selected_club ? 'leader_review' : 'work');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Club Management - Reports, Projects, Attendance & Final Report</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 25px; background: #f4f6f9; color: #222; }
        .card { background: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.06); margin-bottom: 20px; }
        .grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 16px; }
        .form-group { display: flex; flex-direction: column; gap: 5px; margin-bottom: 12px; }
        label { font-weight: 600; font-size: 0.9rem; color: #444; }
        input[type="text"], input[type="date"], input[type="file"], select, textarea {
            padding: 8px 10px; border: 1px solid #ccc; border-radius: 4px; font-size: 0.92rem; font-family: inherit;
        }
        textarea { min-height: 90px; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; font-size: 0.9rem; }
        th, td { border: 1px solid #e5e7eb; padding: 9px 11px; text-align: left; }
        th { background: #f1f5f9; color: #334155; }
        .btn { padding: 8px 14px; border: none; border-radius: 4px; color: #fff; cursor: pointer; font-weight: 600; font-size: 0.88rem; text-decoration: none; display: inline-block; }
        .btn-primary { background: #0066cc; }
        .btn-success { background: #198754; }
        .btn-secondary { background: #6c757d; }
        .btn-dark { background: #334155; }
        .toolbar { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
        .tabs { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 18px; border-bottom: 2px solid #dee2e6; padding-bottom: 10px; }
        .tab-link { padding: 8px 14px; border-radius: 4px; text-decoration: none; font-weight: 600; background: #e9ecef; color: #333; font-size: 0.9rem; }
        .tab-link.active { background: #0066cc; color: #fff; }
        .badge { padding: 3px 8px; border-radius: 4px; font-size: 0.78rem; font-weight: 700; background: #e2e8f0; color: #1e293b; }
        .badge-report { background: #dbeafe; color: #1e40af; }
        .badge-project { background: #dcfce7; color: #166534; }
        .alert-ok { background: #d1e7dd; color: #0f5132; padding: 12px; border-radius: 5px; margin-bottom: 16px; font-weight: 600; }
        .alert-err { background: #f8d7da; color: #842029; padding: 12px; border-radius: 5px; margin-bottom: 16px; font-weight: 600; }
        .print-sheet { border: 1px solid #cbd5e1; border-radius: 6px; padding: 18px; margin-top: 16px; background: #fcfcfd; }
        .print-only-header { display: none; }

        @media print {
            body { margin: 0; background: #fff; color: #000; font-size: 11pt; }
            .no-print { display: none !important; }
            .card { box-shadow: none; border: none; padding: 0; margin-bottom: 12px; }
            .print-sheet { border: none; padding: 0; background: #fff; }
            .print-only-header { display: block; border-bottom: 2px solid #000; padding-bottom: 8px; margin-bottom: 14px; }
            table, th, td { border-color: #444 !important; }
            thead { display: table-header-group; }
            tr { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <a href="dashboard.php" style="text-decoration: none; font-weight: bold; color: #0066cc;">&larr; Back to Dashboard</a>
        <h2 style="margin-top: 12px;">Club Management: <?= htmlspecialchars($selected_club_name) ?></h2>
        <p style="color: #666; margin-top: -6px;">
            Signed in as <strong><?= htmlspecialchars(($current_user['first_name'] ?? '') . ' ' . ($current_user['last_name'] ?? '')) ?></strong>
            (<span class="badge"><?= htmlspecialchars($role_name) ?></span>)
        </p>

        <?php if ($msg): ?><div class="alert-ok"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert-err"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <!-- Club Switcher -->
        <div class="card">
            <form method="GET" style="display: flex; gap: 12px; align-items: center; flex-wrap: wrap;">
                <input type="hidden" name="tab" value="<?= htmlspecialchars($active_tab) ?>">
                <label for="club_id"><strong>Select Club:</strong></label>
                <select name="club_id" id="club_id" onchange="this.form.submit()">
                    <?php if (empty($available_clubs)): ?>
                        <option value="0">No clubs available</option>
                    <?php else: ?>
                        <?php foreach ($available_clubs as $c): ?>
                            <option value="<?= (int)$c['id'] ?>" <?= ((int)$c['id'] === $selected_club_id) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($c['club_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </form>
        </div>

        <!-- Navigation Tabs -->
        <div class="tabs">
            <a href="?club_id=<?= $selected_club_id ?>&tab=work" class="tab-link <?= $active_tab === 'work' ? 'active' : '' ?>">
                Upload & View Work (Reports & Projects)
            </a>
            <?php if ($can_manage_selected_club): ?>
                <a href="?club_id=<?= $selected_club_id ?>&tab=leader_review" class="tab-link <?= $active_tab === 'leader_review' ? 'active' : '' ?>">
                    Leader: Member Reports & Projects
                </a>
                <a href="?club_id=<?= $selected_club_id ?>&tab=attendance" class="tab-link <?= $active_tab === 'attendance' ? 'active' : '' ?>">
                    Leader: Take Attendance (Students & Teachers)
                </a>
                <a href="?club_id=<?= $selected_club_id ?>&tab=final_report" class="tab-link <?= $active_tab === 'final_report' ? 'active' : '' ?>">
                    Leader: Final Report to School
                </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($active_tab === 'work' || !$can_manage_selected_club): ?>
        <div class="grid-2">
            <?php if ($can_submit_work): ?>
                <div class="card no-print">
                    <h3>Upload Report or Project</h3>
                    <form method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="upload_work">
                        <input type="hidden" name="club_id" value="<?= $selected_club_id ?>">

                        <div class="form-group">
                            <label for="submission_type">Submission Type</label>
                            <select name="submission_type" id="submission_type" required>
                                <option value="report">Report</option>
                                <option value="project">Project</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="title">Title</label>
                            <input type="text" name="title" id="title" placeholder="e.g. Term 1 Science Fair Project" required>
                        </div>

                        <div class="form-group">
                            <label for="description">Notes / Description</label>
                            <textarea name="description" id="description" placeholder="Summarize your report or project..."></textarea>
                        </div>

                        <div class="form-group">
                            <label for="work_file">Attachment (PDF, DOC, PPT, ZIP, Image — max 10MB)</label>
                            <input type="file" name="work_file" id="work_file">
                        </div>

                        <button type="submit" class="btn btn-primary">Submit Work</button>
                    </form>
                </div>
            <?php endif; ?>

            <div class="card" style="<?= $can_submit_work ? '' : 'grid-column: 1 / -1;' ?>">
                <h3>Club Members' Work (Reports & Projects)</h3>
                <?php if (empty($submissions)): ?>
                    <p style="color: #666;">No reports or projects have been uploaded for this club yet.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Type</th>
                                <th>Title & Notes</th>
                                <th>Uploaded By</th>
                                <th class="no-print">File</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($submissions as $s): ?>
                                <tr>
                                    <td>
                                        <span class="badge <?= $s['submission_type'] === 'project' ? 'badge-project' : 'badge-report' ?>">
                                            <?= htmlspecialchars(ucfirst($s['submission_type'])) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <strong><?= htmlspecialchars($s['title']) ?></strong>
                                        <?php if (!empty($s['description'])): ?>
                                            <div style="color: #555; font-size: 0.85rem; margin-top: 3px;"><?= nl2br(htmlspecialchars($s['description'])) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?= htmlspecialchars($s['first_name'] . ' ' . $s['last_name']) ?>
                                        <br><span class="badge"><?= htmlspecialchars($s['author_role']) ?></span>
                                    </td>
                                    <td class="no-print">
                                        <?php if (!empty($s['file_path'])): ?>
                                            <a href="<?= htmlspecialchars($s['file_path']) ?>" target="_blank" class="btn btn-secondary" style="padding: 4px 9px; font-size: 0.8rem;">Download</a>
                                        <?php else: ?>
                                            <span style="color: #888;">No file</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars(date('M d, Y', strtotime($s['created_at']))) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>

    <?php elseif ($active_tab === 'leader_review' && $can_manage_selected_club): ?>
        <div class="card">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                <h3 style="margin: 0;">Reports & Projects from Club Members (Teachers & Students)</h3>
                <button type="button" onclick="window.print()" class="btn btn-dark no-print">Print Submissions List</button>
            </div>
            <?php if (empty($submissions)): ?>
                <p style="color: #666; margin-top: 12px;">No submissions found for this club yet.</p>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Member</th>
                            <th>Role</th>
                            <th>Type</th>
                            <th>Title & Description</th>
                            <th class="no-print">Attachment</th>
                            <th>Submitted</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $idx = 1; foreach ($submissions as $s): ?>
                            <tr>
                                <td><?= $idx++ ?></td>
                                <td><strong><?= htmlspecialchars($s['first_name'] . ' ' . $s['last_name']) ?></strong></td>
                                <td><span class="badge"><?= htmlspecialchars(ucfirst($s['author_role'])) ?></span></td>
                                <td>
                                    <span class="badge <?= $s['submission_type'] === 'project' ? 'badge-project' : 'badge-report' ?>">
                                        <?= htmlspecialchars(ucfirst($s['submission_type'])) ?>
                                    </span>
                                </td>
                                <td>
                                    <strong><?= htmlspecialchars($s['title']) ?></strong>
                                    <?php if (!empty($s['description'])): ?>
                                        <div style="color: #555; font-size: 0.85rem; margin-top: 3px;"><?= nl2br(htmlspecialchars($s['description'])) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="no-print">
                                    <?php if (!empty($s['file_path'])): ?>
                                        <a href="<?= htmlspecialchars($s['file_path']) ?>" target="_blank" class="btn btn-primary" style="padding: 4px 9px; font-size: 0.8rem;">View / Download</a>
                                    <?php else: ?>
                                        <span style="color: #888;">Text only</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars(date('M d, Y H:i', strtotime($s['created_at']))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

    <?php elseif ($active_tab === 'attendance' && $can_manage_selected_club): ?>
        <div class="card no-print">
            <h3>Add Teacher or Student to Club Roster</h3>
            <form method="POST" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: flex-end;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="add_member">
                <input type="hidden" name="club_id" value="<?= $selected_club_id ?>">

                <div class="form-group" style="margin-bottom: 0;">
                    <label for="member_user_id">Person</label>
                    <select name="member_user_id" id="member_user_id" required>
                        <option value="">-- Select Teacher or Student --</option>
                        <?php foreach ($all_teachers_students as $person): ?>
                            <option value="<?= (int)$person['id'] ?>">
                                <?= htmlspecialchars($person['first_name'] . ' ' . $person['last_name'] . ' (' . $person['role_name'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group" style="margin-bottom: 0;">
                    <label for="member_role">Club Role</label>
                    <select name="member_role" id="member_role">
                        <option value="student">Student</option>
                        <option value="teacher">Teacher</option>
                    </select>
                </div>

                <button type="submit" class="btn btn-secondary">Add to Club</button>
            </form>
        </div>

        <div class="card">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                <h3 style="margin: 0;">Club Attendance (Students & Teachers)</h3>
                <div class="toolbar no-print">
                    <a href="?club_id=<?= $selected_club_id ?>&export=attendance_csv&att_date=<?= urlencode($attendance_date) ?>" class="btn btn-success">
                        Export Date CSV
                    </a>
                    <a href="?club_id=<?= $selected_club_id ?>&export=attendance_csv" class="btn btn-primary">
                        Export All Attendance CSV
                    </a>
                    <button type="button" onclick="window.print()" class="btn btn-dark">Print Attendance</button>
                </div>
            </div>

            <div class="print-only-header">
                <h2 style="margin: 0;">Club Attendance Sheet — <?= htmlspecialchars($selected_club_name) ?></h2>
                <p style="margin: 4px 0 0;">Date: <?= htmlspecialchars($attendance_date) ?></p>
            </div>

            <form method="GET" class="no-print" style="display: flex; gap: 10px; align-items: flex-end; margin-top: 14px; margin-bottom: 14px;">
                <input type="hidden" name="club_id" value="<?= $selected_club_id ?>">
                <input type="hidden" name="tab" value="attendance">
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="att_date">Attendance Date</label>
                    <input type="date" name="att_date" id="att_date" value="<?= htmlspecialchars($attendance_date) ?>" onchange="this.form.submit()">
                </div>
            </form>

            <?php if (empty($club_members)): ?>
                <p style="color: #666;">No club members in the roster yet. Add teachers or students above first.</p>
            <?php else: ?>
                <form method="POST" class="no-print">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="save_attendance">
                    <input type="hidden" name="club_id" value="<?= $selected_club_id ?>">
                    <input type="hidden" name="attendance_date" value="<?= htmlspecialchars($attendance_date) ?>">

                    <table>
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Role</th>
                                <th>Status (<?= htmlspecialchars($attendance_date) ?>)</th>
                                <th>Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($club_members as $m):
                                $uid = (int)$m['user_id'];
                                $existing = $attendance_by_user[$uid]['status'] ?? 'Present';
                                $existing_rem = $attendance_by_user[$uid]['remarks'] ?? '';
                                $m_role = ($m['member_role'] === 'teacher') ? 'teacher' : 'student';
                            ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($m['first_name'] . ' ' . $m['last_name']) ?></strong></td>
                                    <td><span class="badge"><?= htmlspecialchars(ucfirst($m_role)) ?></span></td>
                                    <td>
                                        <input type="hidden" name="att_role[<?= $uid ?>]" value="<?= $m_role ?>">
                                        <select name="att_status[<?= $uid ?>]">
                                            <?php foreach (['Present', 'Absent', 'Late', 'Excused'] as $st_opt): ?>
                                                <option value="<?= $st_opt ?>" <?= ($existing === $st_opt) ? 'selected' : '' ?>><?= $st_opt ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td>
                                        <input type="text" name="att_remarks[<?= $uid ?>]" value="<?= htmlspecialchars($existing_rem) ?>" placeholder="Optional note">
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <div style="margin-top: 14px;">
                        <button type="submit" class="btn btn-success">Save Attendance</button>
                    </div>
                </form>
            <?php endif; ?>

            <?php if (!empty($attendance_history)): ?>
                <h4 style="margin-top: 24px;">Attendance History Log</h4>
                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Member</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($attendance_history as $ah): ?>
                            <tr>
                                <td><?= htmlspecialchars($ah['attendance_date']) ?></td>
                                <td><?= htmlspecialchars($ah['first_name'] . ' ' . $ah['last_name']) ?></td>
                                <td><?= htmlspecialchars(ucfirst($ah['member_role'])) ?></td>
                                <td><strong><?= htmlspecialchars($ah['status']) ?></strong></td>
                                <td><?= htmlspecialchars($ah['remarks'] ?: '-') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

    <?php elseif ($active_tab === 'final_report' && $can_manage_selected_club): ?>
        <div class="card">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                <h3 style="margin: 0;">Prepare Final Club Report to the School</h3>
                <div class="toolbar no-print">
                    <a href="?club_id=<?= $selected_club_id ?>&export=final_report_csv" class="btn btn-success">
                        Export Final Report CSV
                    </a>
                    <button type="button" onclick="window.print()" class="btn btn-dark">Print Final Report</button>
                </div>
            </div>

            <form method="POST" class="no-print" style="margin-top: 14px;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="save_final_report">
                <input type="hidden" name="club_id" value="<?= $selected_club_id ?>">

                <div class="form-group">
                    <label for="report_title">Final Report Title</label>
                    <input type="text" name="report_title" id="report_title"
                           value="<?= htmlspecialchars($final_report['report_title'] ?? ($selected_club_name . ' - End of Term Report')) ?>" required>
                </div>

                <div class="form-group">
                    <label for="summary">Overall Club Activities, Member Participation & Attendance Summary</label>
                    <textarea name="summary" id="summary" style="min-height: 130px;" required><?= htmlspecialchars($final_report['summary'] ?? '') ?></textarea>
                </div>

                <div class="form-group">
                    <label for="highlights">Key Projects & Achievements</label>
                    <textarea name="highlights" id="highlights"><?= htmlspecialchars($final_report['highlights'] ?? '') ?></textarea>
                </div>

                <div class="form-group">
                    <label for="challenges">Challenges & Recommendations for the School</label>
                    <textarea name="challenges" id="challenges"><?= htmlspecialchars($final_report['challenges'] ?? '') ?></textarea>
                </div>

                <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                    <button type="submit" name="report_action" value="submit" class="btn btn-success">Submit Final Report to School</button>
                    <button type="submit" name="report_action" value="draft" class="btn btn-secondary">Save as Draft</button>
                </div>
            </form>

            <!-- Clean Printable Final Report Preview -->
            <div class="print-sheet">
                <div class="print-only-header">
                    <h2 style="margin: 0;">Official Club Report to School Administration</h2>
                    <p style="margin: 4px 0 0;">Club: <?= htmlspecialchars($selected_club_name) ?></p>
                </div>

                <h4 style="margin-top: 0;">
                    <?= htmlspecialchars($final_report['report_title'] ?? ($selected_club_name . ' - End of Term Report')) ?>
                </h4>
                <p style="font-size: 0.88rem; color: #475569;">
                    <strong>Club:</strong> <?= htmlspecialchars($selected_club_name) ?> &nbsp;|&nbsp;
                    <strong>Status:</strong> <?= htmlspecialchars($final_report['status'] ?? 'Draft') ?> &nbsp;|&nbsp;
                    <strong>Prepared By:</strong> <?= htmlspecialchars(trim(($final_report['first_name'] ?? '') . ' ' . ($final_report['last_name'] ?? '')) ?: 'Not yet saved') ?> &nbsp;|&nbsp;
                    <strong>Updated:</strong> <?= htmlspecialchars($final_report['updated_at'] ?? 'N/A') ?>
                </p>

                <p><strong>Overall Activities, Participation & Attendance Summary:</strong><br>
                <?= nl2br(htmlspecialchars($final_report['summary'] ?? 'No summary entered yet.')) ?></p>

                <p><strong>Key Projects & Achievements:</strong><br>
                <?= nl2br(htmlspecialchars($final_report['highlights'] ?? 'None recorded.')) ?></p>

                <p style="margin-bottom: 0;"><strong>Challenges & Recommendations for the School:</strong><br>
                <?= nl2br(htmlspecialchars($final_report['challenges'] ?? 'None recorded.')) ?></p>
            </div>
        </div>
    <?php endif; ?>
</body>
</html>