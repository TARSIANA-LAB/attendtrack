<?php
// api/sessions.php
require_once __DIR__ . '/../includes/config.php';
start_session();

$action = $_GET['action'] ?? '';

switch ($action) {

    // --------------------------------------------------------
    // Active sessions — used by students
    // --------------------------------------------------------
    case 'active': {
        $rows = db()->query(
            "SELECT s.id, s.unit_name, s.unit_code, s.room, s.code_type,
                    s.expiry_seconds, s.code_generated_at, s.created_at,
                    l.full_name AS lecturer_name
             FROM sessions s
             JOIN lecturers l ON l.id = s.lecturer_id
             WHERE s.status = 'active'
             ORDER BY s.created_at DESC"
        )->fetchAll();

        foreach ($rows as &$r) {
            $elapsed            = time() - strtotime($r['code_generated_at']);
            $r['seconds_remaining'] = max(0, $r['expiry_seconds'] - $elapsed);
            $r['is_expired']    = $r['seconds_remaining'] === 0;
        }
        json_ok($rows);
    }

    // --------------------------------------------------------
    // Lecturer's own sessions
    // --------------------------------------------------------
    case 'my_sessions': {
        $lecturer = auth_lecturer();
        $stmt = db()->prepare(
            "SELECT s.id, s.unit_name, s.unit_code, s.room, s.status,
                    s.code_type, s.expiry_seconds, s.code_generated_at,
                    s.attend_code, s.created_at, s.ended_at,
                    COUNT(ar.id) AS attendee_count
             FROM sessions s
             LEFT JOIN attendance_records ar ON ar.session_id = s.id
             WHERE s.lecturer_id = ?
             GROUP BY s.id
             ORDER BY s.created_at DESC"
        );
        $stmt->execute([$lecturer['id']]);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            $elapsed            = time() - strtotime($r['code_generated_at']);
            $r['seconds_remaining'] = max(0, $r['expiry_seconds'] - $elapsed);
            $r['is_expired']    = $r['status'] === 'active' && $r['seconds_remaining'] === 0;
        }
        json_ok($rows);
    }

    // --------------------------------------------------------
    // Lecturer's timetable — with today's session status attached
    // --------------------------------------------------------
    case 'my_timetable': {
        $lecturer = auth_lecturer();
        $today    = date('l'); // e.g. "Monday"

        $stmt = db()->prepare(
            "SELECT t.id, t.day_of_week, t.start_time, t.end_time, t.room,
                    t.semester, t.academic_year,
                    u.unit_code, u.unit_name
             FROM timetable t
             JOIN units u ON u.id = t.unit_id
             WHERE t.lecturer_id = ?
             ORDER BY FIELD(t.day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'),
                      t.start_time"
        );
        $stmt->execute([$lecturer['id']]);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$r) {
            $r['is_today'] = ($r['day_of_week'] === $today);
            $r['today_session_id']     = null;
            $r['today_session_status'] = null;

            if ($r['is_today']) {
                // Check if a session was created today from this timetable slot
                $sStmt = db()->prepare(
                    "SELECT id, status FROM sessions
                     WHERE lecturer_id = ? AND timetable_id = ?
                       AND DATE(created_at) = CURDATE()
                     ORDER BY created_at DESC LIMIT 1"
                );
                $sStmt->execute([$lecturer['id'], $r['id']]);
                $sess = $sStmt->fetch();
                if ($sess) {
                    $r['today_session_id']     = $sess['id'];
                    $r['today_session_status'] = $sess['status'];
                }
            }
        }
        json_ok($rows);
    }

    // --------------------------------------------------------
    // Session detail (lecturer only)
    // --------------------------------------------------------
    case 'session_detail': {
        $lecturer   = auth_lecturer();
        $session_id = (int)($_GET['id'] ?? 0);
        if (!$session_id) json_err('Missing session id.');

        $sStmt = db()->prepare(
            "SELECT * FROM sessions WHERE id = ? AND lecturer_id = ? LIMIT 1"
        );
        $sStmt->execute([$session_id, $lecturer['id']]);
        $session = $sStmt->fetch();
        if (!$session) json_err('Session not found.', 404);

        $aStmt = db()->prepare(
            "SELECT ar.id, ar.marked_at, ar.method,
                    st.first_name, st.last_name, st.reg_number, st.course, st.year_of_study
             FROM attendance_records ar
             JOIN students st ON st.id = ar.student_id
             WHERE ar.session_id = ?
             ORDER BY ar.marked_at ASC"
        );
        $aStmt->execute([$session_id]);
        $attendees = $aStmt->fetchAll();

        $elapsed = time() - strtotime($session['code_generated_at']);
        $session['seconds_remaining'] = max(0, $session['expiry_seconds'] - $elapsed);
        $session['is_expired']        = $session['status'] === 'active' && $session['seconds_remaining'] === 0;

        json_ok(['session' => $session, 'attendees' => $attendees]);
    }

    // --------------------------------------------------------
    // Create session manually
    // --------------------------------------------------------
    case 'create': {
        $lecturer = auth_lecturer();
        $b        = body();

        $unit_name = trim($b['unit_name']      ?? '');
        $unit_code = trim($b['unit_code']      ?? '');
        $room      = trim($b['room']           ?? '');
        $code_type = $b['code_type']           ?? 'both';
        $expiry    = (int)($b['expiry_seconds'] ?? 300);

        if (!$unit_name || !$unit_code || !$room) json_err('Unit name, unit code and room are required.');
        if (!in_array($code_type, ['code','qr','both'])) json_err('Invalid code type.');
        if ($expiry < 60 || $expiry > 1800) json_err('Expiry must be between 60 and 1800 seconds.');

        $code = generate_code();
        $stmt = db()->prepare(
            "INSERT INTO sessions (lecturer_id, unit_name, unit_code, room, attend_code, code_type, expiry_seconds, code_generated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())"
        );
        $stmt->execute([$lecturer['id'], $unit_name, $unit_code, $room, $code, $code_type, $expiry]);
        $id = (int) db()->lastInsertId();

        $newStmt = db()->prepare('SELECT * FROM sessions WHERE id = ?');
        $newStmt->execute([$id]);
        $session = $newStmt->fetch();
        $session['seconds_remaining'] = $expiry;
        $session['is_expired']        = false;

        json_ok($session, 'Session created.');
    }

    // --------------------------------------------------------
    // Start session from timetable entry
    // --------------------------------------------------------
    case 'start_from_tt': {
        $lecturer = auth_lecturer();
        $b        = body();

        $tt_id     = (int)($b['timetable_id']  ?? 0);
        $code_type = $b['code_type']            ?? 'both';
        $expiry    = (int)($b['expiry_seconds'] ?? 300);

        if (!$tt_id) json_err('Missing timetable_id.');

        // Verify the timetable entry belongs to this lecturer
        $ttStmt = db()->prepare(
            "SELECT t.*, u.unit_code, u.unit_name
             FROM timetable t
             JOIN units u ON u.id = t.unit_id
             WHERE t.id = ? AND t.lecturer_id = ? LIMIT 1"
        );
        $ttStmt->execute([$tt_id, $lecturer['id']]);
        $tt = $ttStmt->fetch();
        if (!$tt) json_err('Timetable entry not found.');

        // Prevent duplicate active session for same timetable slot today
        $dupCheck = db()->prepare(
            "SELECT id FROM sessions
             WHERE lecturer_id = ? AND timetable_id = ?
               AND DATE(created_at) = CURDATE()
               AND status = 'active'
             LIMIT 1"
        );
        $dupCheck->execute([$lecturer['id'], $tt_id]);
        if ($dupCheck->fetch()) json_err('An active session for this class already exists today.');

        $code = generate_code();
        $stmt = db()->prepare(
            "INSERT INTO sessions (lecturer_id, timetable_id, unit_name, unit_code, room, attend_code, code_type, expiry_seconds, code_generated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())"
        );
        $stmt->execute([
            $lecturer['id'], $tt_id,
            $tt['unit_name'], $tt['unit_code'], $tt['room'],
            $code, $code_type, $expiry
        ]);
        $id = (int) db()->lastInsertId();

        $newStmt = db()->prepare('SELECT * FROM sessions WHERE id = ?');
        $newStmt->execute([$id]);
        $session = $newStmt->fetch();
        $session['seconds_remaining'] = $expiry;
        $session['is_expired']        = false;

        json_ok($session, 'Session started.');
    }

    // --------------------------------------------------------
    // Regenerate code
    // --------------------------------------------------------
    case 'regenerate': {
        $lecturer   = auth_lecturer();
        $session_id = (int)($_GET['id'] ?? 0);
        if (!$session_id) json_err('Missing session id.');

        $check = db()->prepare(
            "SELECT id FROM sessions WHERE id = ? AND lecturer_id = ? AND status = 'active' LIMIT 1"
        );
        $check->execute([$session_id, $lecturer['id']]);
        if (!$check->fetch()) json_err('Active session not found.');

        $code = generate_code();
        db()->prepare("UPDATE sessions SET attend_code = ?, code_generated_at = NOW() WHERE id = ?")
             ->execute([$code, $session_id]);

        json_ok(['code' => $code, 'code_generated_at' => date('Y-m-d H:i:s')], 'Code regenerated.');
    }

    // --------------------------------------------------------
    // End session
    // --------------------------------------------------------
    case 'end': {
        $lecturer   = auth_lecturer();
        $session_id = (int)($_GET['id'] ?? 0);
        if (!$session_id) json_err('Missing session id.');

        $check = db()->prepare(
            "SELECT id FROM sessions WHERE id = ? AND lecturer_id = ? AND status = 'active' LIMIT 1"
        );
        $check->execute([$session_id, $lecturer['id']]);
        if (!$check->fetch()) json_err('Active session not found.');

        db()->prepare("UPDATE sessions SET status = 'ended', ended_at = NOW() WHERE id = ?")
             ->execute([$session_id]);

        json_ok(null, 'Session ended.');
    }

    // --------------------------------------------------------
    default:
        json_err('Unknown action.', 404);
}