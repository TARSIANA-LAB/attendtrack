<?php
// api/attendance.php
require_once __DIR__ . '/../includes/config.php';
start_session();

$action = $_GET['action'] ?? '';

switch ($action) {

    // --------------------------------------------------------
    // Mark attendance
    // --------------------------------------------------------
    case 'mark': {
        $student    = auth_student();
        $b          = body();
        $session_id = (int)($b['session_id'] ?? 0);
        $code       = strtoupper(trim($b['code'] ?? ''));
        $method     = in_array($b['method'] ?? '', ['code','qr']) ? $b['method'] : 'code';

        if (!$session_id) json_err('Missing session_id.');

        $stmt = db()->prepare("SELECT * FROM sessions WHERE id = ? LIMIT 1");
        $stmt->execute([$session_id]);
        $session = $stmt->fetch();

        if (!$session)                       json_err('Session does not exist.');
        if ($session['status'] !== 'active') json_err('This session has ended.');

        $elapsed = time() - strtotime($session['code_generated_at']);
        if ($elapsed > $session['expiry_seconds']) {
            json_err('The attendance code has expired. Ask your lecturer to regenerate it.');
        }

        if ($method === 'code') {
            if (!$code) json_err('Attendance code is required.');
            if ($code !== $session['attend_code']) json_err('Incorrect attendance code. Please try again.');
        }

        $dup = db()->prepare(
            "SELECT id FROM attendance_records WHERE session_id = ? AND student_id = ? LIMIT 1"
        );
        $dup->execute([$session_id, $student['id']]);
        if ($dup->fetch()) json_err('You have already marked attendance for this session.');

        db()->prepare(
            "INSERT INTO attendance_records (session_id, student_id, method) VALUES (?, ?, ?)"
        )->execute([$session_id, $student['id'], $method]);

        json_ok([
            'session_unit' => $session['unit_name'],
            'marked_at'    => date('Y-m-d H:i:s'),
        ], 'Attendance marked successfully.');
    }

    // --------------------------------------------------------
    // Student attendance history
    // --------------------------------------------------------
    case 'my_history': {
        $student = auth_student();
        $stmt = db()->prepare(
            "SELECT ar.id, ar.marked_at, ar.method,
                    s.unit_name, s.unit_code, s.room,
                    l.full_name AS lecturer_name
             FROM attendance_records ar
             JOIN sessions  s ON s.id = ar.session_id
             JOIN lecturers l ON l.id = s.lecturer_id
             WHERE ar.student_id = ?
             ORDER BY ar.marked_at DESC"
        );
        $stmt->execute([$student['id']]);
        json_ok($stmt->fetchAll());
    }

    // --------------------------------------------------------
    // Student dashboard stats
    // --------------------------------------------------------
    case 'student_stats': {
        $student = auth_student();
        $sid     = $student['id'];

        // Total ended sessions (ones student could have attended)
        $totalStmt = db()->query("SELECT COUNT(*) FROM sessions WHERE status = 'ended'");
        $total     = (int) $totalStmt->fetchColumn();

        // Sessions this student actually attended
        $attStmt = db()->prepare("SELECT COUNT(*) FROM attendance_records WHERE student_id = ?");
        $attStmt->execute([$sid]);
        $attended = (int) $attStmt->fetchColumn();

        $rate   = $total > 0 ? round(($attended / $total) * 100, 1) : 0;
        $active = (int) db()->query("SELECT COUNT(*) FROM sessions WHERE status = 'active'")->fetchColumn();

        // Chart: attendance per unit
        $unitStmt = db()->prepare(
            "SELECT s.unit_code, s.unit_name, COUNT(*) AS count
             FROM attendance_records ar
             JOIN sessions s ON s.id = ar.session_id
             WHERE ar.student_id = ?
             GROUP BY s.unit_code, s.unit_name
             ORDER BY count DESC
             LIMIT 8"
        );
        $unitStmt->execute([$sid]);
        $by_unit = $unitStmt->fetchAll();

        // Chart: attendance per week (last 8 weeks)
        $weekStmt = db()->prepare(
            "SELECT DATE_FORMAT(ar.marked_at, '%Y-%u') AS week_key,
                    MIN(DATE(ar.marked_at)) AS week_start,
                    COUNT(*) AS count
             FROM attendance_records ar
             WHERE ar.student_id = ?
               AND ar.marked_at >= DATE_SUB(NOW(), INTERVAL 8 WEEK)
             GROUP BY week_key
             ORDER BY week_key ASC"
        );
        $weekStmt->execute([$sid]);
        $by_week = $weekStmt->fetchAll();

        json_ok(compact('total','attended','rate','active','by_unit','by_week'));
    }

    // --------------------------------------------------------
    // Lecturer dashboard stats
    // --------------------------------------------------------
    case 'lecturer_stats': {
        $lecturer = auth_lecturer();
        $lid      = $lecturer['id'];

        $tsStmt = db()->prepare("SELECT COUNT(*) FROM sessions WHERE lecturer_id = ?");
        $tsStmt->execute([$lid]);
        $total_sessions = (int) $tsStmt->fetchColumn();

        $asStmt = db()->prepare("SELECT COUNT(*) FROM sessions WHERE lecturer_id = ? AND status = 'active'");
        $asStmt->execute([$lid]);
        $active_sessions = (int) $asStmt->fetchColumn();

        $taStmt = db()->prepare(
            "SELECT COUNT(*) FROM attendance_records ar
             JOIN sessions s ON s.id = ar.session_id
             WHERE s.lecturer_id = ?"
        );
        $taStmt->execute([$lid]);
        $total_attendance = (int) $taStmt->fetchColumn();

        // Chart: attendance per session (last 10)
        $psStmt = db()->prepare(
            "SELECT s.id, s.unit_code, s.unit_name,
                    DATE(s.created_at) AS session_date,
                    COUNT(ar.id) AS count
             FROM sessions s
             LEFT JOIN attendance_records ar ON ar.session_id = s.id
             WHERE s.lecturer_id = ?
             GROUP BY s.id
             ORDER BY s.created_at DESC
             LIMIT 10"
        );
        $psStmt->execute([$lid]);
        $per_session = array_reverse($psStmt->fetchAll());

        // Chart: attendances per day (last 14 days)
        $dStmt = db()->prepare(
            "SELECT DATE(ar.marked_at) AS day, COUNT(*) AS count
             FROM attendance_records ar
             JOIN sessions s ON s.id = ar.session_id
             WHERE s.lecturer_id = ?
               AND ar.marked_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)
             GROUP BY day
             ORDER BY day ASC"
        );
        $dStmt->execute([$lid]);
        $daily = $dStmt->fetchAll();

        json_ok(compact('total_sessions','active_sessions','total_attendance','per_session','daily'));
    }

    // --------------------------------------------------------
    // Full session report (lecturer)
    // --------------------------------------------------------
    case 'session_report': {
        $lecturer   = auth_lecturer();
        $session_id = (int)($_GET['id'] ?? 0);
        if (!$session_id) json_err('Missing session id.');

        $sStmt = db()->prepare(
            "SELECT s.*, l.full_name AS lecturer_name
             FROM sessions s
             JOIN lecturers l ON l.id = s.lecturer_id
             WHERE s.id = ? AND s.lecturer_id = ?
             LIMIT 1"
        );
        $sStmt->execute([$session_id, $lecturer['id']]);
        $session = $sStmt->fetch();
        if (!$session) json_err('Session not found.', 404);

        $aStmt = db()->prepare(
            "SELECT ar.marked_at, ar.method,
                    st.first_name, st.last_name, st.reg_number, st.course, st.year_of_study
             FROM attendance_records ar
             JOIN students st ON st.id = ar.student_id
             WHERE ar.session_id = ?
             ORDER BY ar.marked_at ASC"
        );
        $aStmt->execute([$session_id]);
        $attendees = $aStmt->fetchAll();

        json_ok(['session' => $session, 'attendees' => $attendees]);
    }

    // --------------------------------------------------------
    default:
        json_err('Unknown action.', 404);
}