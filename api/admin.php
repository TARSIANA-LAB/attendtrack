<?php
// api/admin.php
require_once __DIR__ . '/../includes/config.php';
start_session();

$action = $_GET['action'] ?? '';

// All admin endpoints require admin auth
$admin = auth_admin();

switch ($action) {

    // --------------------------------------------------------
    // DASHBOARD STATS
    // --------------------------------------------------------
    case 'stats': {
        $total_students  = (int) db()->query("SELECT COUNT(*) FROM students")->fetchColumn();
        $total_lecturers = (int) db()->query("SELECT COUNT(*) FROM lecturers WHERE status = 'approved'")->fetchColumn();
        $pending_lecturers = (int) db()->query("SELECT COUNT(*) FROM lecturers WHERE status = 'pending'")->fetchColumn();
        $total_sessions  = (int) db()->query("SELECT COUNT(*) FROM sessions")->fetchColumn();
        $active_sessions = (int) db()->query("SELECT COUNT(*) FROM sessions WHERE status = 'active'")->fetchColumn();
        $total_attendance = (int) db()->query("SELECT COUNT(*) FROM attendance_records")->fetchColumn();

        // Recent sessions
        $recent = db()->query(
            "SELECT s.id, s.unit_name, s.unit_code, s.status,
                    l.full_name AS lecturer_name,
                    COUNT(ar.id) AS attendee_count
             FROM sessions s
             JOIN lecturers l ON l.id = s.lecturer_id
             LEFT JOIN attendance_records ar ON ar.session_id = s.id
             GROUP BY s.id
             ORDER BY s.created_at DESC
             LIMIT 5"
        )->fetchAll();

        // Daily attendance last 7 days
        $daily = db()->query(
            "SELECT DATE(marked_at) AS day, COUNT(*) AS count
             FROM attendance_records
             WHERE marked_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             GROUP BY day
             ORDER BY day ASC"
        )->fetchAll();

        json_ok(compact(
            'total_students','total_lecturers','pending_lecturers',
            'total_sessions','active_sessions','total_attendance',
        ) + ['recent_sessions' => $recent, 'daily_attendance' => $daily]);
    }

    // --------------------------------------------------------
    // LECTURERS
    // --------------------------------------------------------
    case 'lecturers': {
        $rows = db()->query(
            "SELECT id, full_name, email, department, phone, status, created_at
             FROM lecturers ORDER BY created_at DESC"
        )->fetchAll();
        json_ok($rows);
    }

    case 'approve_lecturer': {
        $b      = body();
        $id     = (int)($b['id'] ?? 0);
        $status = $b['status'] ?? '';
        if (!$id || !in_array($status, ['approved','pending','suspended']))
            json_err('Invalid request.');
        db()->prepare("UPDATE lecturers SET status = ? WHERE id = ?")->execute([$status, $id]);
        json_ok(null, 'Lecturer status updated.');
    }

    case 'edit_lecturer': {
        $b = body();
        $id = (int)($b['id'] ?? 0);
        if (!$id) json_err('Missing id.');
        db()->prepare(
            "UPDATE lecturers SET full_name=?, email=?, department=?, phone=?, status=? WHERE id=?"
        )->execute([
            $b['full_name'] ?? '', $b['email'] ?? '',
            $b['department'] ?? '', $b['phone'] ?? '',
            $b['status'] ?? 'approved', $id
        ]);
        json_ok(null, 'Lecturer updated.');
    }

    case 'delete_lecturer': {
        $id = (int)(body()['id'] ?? 0);
        if (!$id) json_err('Missing id.');
        db()->prepare("DELETE FROM lecturers WHERE id = ?")->execute([$id]);
        json_ok(null, 'Lecturer deleted.');
    }

    case 'add_lecturer': {
        $b = body();
        $full_name  = trim($b['full_name']  ?? '');
        $email      = trim($b['email']      ?? '');
        $department = trim($b['department'] ?? '');
        $phone      = trim($b['phone']      ?? '');
        $password   = $b['password'] ?? 'lecturer123';

        if (!$full_name || !$email) json_err('Name and email are required.');

        $chk = db()->prepare("SELECT id FROM lecturers WHERE email = ? LIMIT 1");
        $chk->execute([$email]);
        if ($chk->fetch()) json_err('A lecturer with that email already exists.');

        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
        db()->prepare(
            "INSERT INTO lecturers (full_name, email, password, department, phone, status)
             VALUES (?, ?, ?, ?, ?, 'approved')"
        )->execute([$full_name, $email, $hash, $department, $phone]);

        json_ok(null, 'Lecturer added and approved.');
    }

    case 'reset_lecturer_pw': {
        $b  = body();
        $id = (int)($b['id'] ?? 0);
        $pw = $b['password'] ?? '';
        if (!$id || !$pw) json_err('ID and password required.');
        if (strlen($pw) < 6) json_err('Password must be at least 6 characters.');
        $hash = password_hash($pw, PASSWORD_BCRYPT, ['cost' => 12]);
        db()->prepare("UPDATE lecturers SET password = ? WHERE id = ?")->execute([$hash, $id]);
        json_ok(null, 'Password reset.');
    }

    // --------------------------------------------------------
    // STUDENTS
    // --------------------------------------------------------
    case 'students': {
        $rows = db()->query(
            "SELECT id, first_name, last_name, email, reg_number, course, year_of_study, status, created_at
             FROM students ORDER BY created_at DESC"
        )->fetchAll();
        json_ok($rows);
    }

    case 'edit_student': {
        $b  = body();
        $id = (int)($b['id'] ?? 0);
        if (!$id) json_err('Missing id.');
        $status = in_array($b['status'] ?? '', ['active','suspended']) ? $b['status'] : 'active';
        db()->prepare("UPDATE students SET status = ? WHERE id = ?")->execute([$status, $id]);
        json_ok(null, 'Student updated.');
    }

    case 'delete_student': {
        $id = (int)(body()['id'] ?? 0);
        if (!$id) json_err('Missing id.');
        db()->prepare("DELETE FROM students WHERE id = ?")->execute([$id]);
        json_ok(null, 'Student deleted.');
    }

    case 'reset_student_pw': {
        $b  = body();
        $id = (int)($b['id'] ?? 0);
        $pw = $b['password'] ?? '';
        if (!$id || !$pw) json_err('ID and password required.');
        if (strlen($pw) < 6) json_err('Password must be at least 6 characters.');
        $hash = password_hash($pw, PASSWORD_BCRYPT, ['cost' => 12]);
        db()->prepare("UPDATE students SET password = ? WHERE id = ?")->execute([$hash, $id]);
        json_ok(null, 'Password reset.');
    }

    // --------------------------------------------------------
    // UNITS
    // --------------------------------------------------------
    case 'units': {
        $rows = db()->query(
            "SELECT id, unit_code, unit_name, course, year_of_study, semester
             FROM units ORDER BY course, year_of_study, unit_code"
        )->fetchAll();
        json_ok($rows);
    }

    case 'add_unit': {
        $b = body();
        $code = trim($b['unit_code'] ?? '');
        $name = trim($b['unit_name'] ?? '');
        if (!$code || !$name) json_err('Unit code and name are required.');

        $chk = db()->prepare("SELECT id FROM units WHERE unit_code = ? LIMIT 1");
        $chk->execute([$code]);
        if ($chk->fetch()) json_err('A unit with that code already exists.');

        db()->prepare(
            "INSERT INTO units (unit_code, unit_name, course, year_of_study, semester)
             VALUES (?, ?, ?, ?, ?)"
        )->execute([$code, $name, $b['course'] ?? '', (int)($b['year_of_study'] ?? 1), (int)($b['semester'] ?? 1)]);
        json_ok(null, 'Unit added.');
    }

    case 'edit_unit': {
        $b  = body();
        $id = (int)($b['id'] ?? 0);
        if (!$id) json_err('Missing id.');
        db()->prepare(
            "UPDATE units SET unit_code=?, unit_name=?, course=?, year_of_study=?, semester=? WHERE id=?"
        )->execute([
            $b['unit_code'] ?? '', $b['unit_name'] ?? '',
            $b['course'] ?? '', (int)($b['year_of_study'] ?? 1),
            (int)($b['semester'] ?? 1), $id
        ]);
        json_ok(null, 'Unit updated.');
    }

    case 'delete_unit': {
        $id = (int)(body()['id'] ?? 0);
        if (!$id) json_err('Missing id.');
        db()->prepare("DELETE FROM units WHERE id = ?")->execute([$id]);
        json_ok(null, 'Unit deleted.');
    }

    // --------------------------------------------------------
    // TIMETABLE
    // --------------------------------------------------------
    case 'timetable': {
        $rows = db()->query(
            "SELECT t.id, t.day_of_week, t.start_time, t.end_time, t.room,
                    t.semester, t.academic_year, t.unit_id, t.lecturer_id,
                    u.unit_code, u.unit_name,
                    l.full_name AS lecturer_name
             FROM timetable t
             JOIN units u    ON u.id = t.unit_id
             JOIN lecturers l ON l.id = t.lecturer_id
             ORDER BY FIELD(t.day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'),
                      t.start_time"
        )->fetchAll();
        json_ok($rows);
    }

    case 'add_timetable': {
        $b = body();
        db()->prepare(
            "INSERT INTO timetable (unit_id, lecturer_id, day_of_week, start_time, end_time, room, semester, academic_year)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        )->execute([
            (int)($b['unit_id'] ?? 0), (int)($b['lecturer_id'] ?? 0),
            $b['day_of_week'] ?? 'Monday',
            $b['start_time']  ?? '08:00',
            $b['end_time']    ?? '10:00',
            $b['room']        ?? '',
            (int)($b['semester'] ?? 1),
            $b['academic_year'] ?? '2024/2025'
        ]);
        json_ok(null, 'Timetable entry added.');
    }

    case 'edit_timetable': {
        $b  = body();
        $id = (int)($b['id'] ?? 0);
        if (!$id) json_err('Missing id.');
        db()->prepare(
            "UPDATE timetable SET unit_id=?, lecturer_id=?, day_of_week=?, start_time=?,
             end_time=?, room=?, semester=?, academic_year=? WHERE id=?"
        )->execute([
            (int)($b['unit_id'] ?? 0), (int)($b['lecturer_id'] ?? 0),
            $b['day_of_week'] ?? 'Monday',
            $b['start_time']  ?? '08:00',
            $b['end_time']    ?? '10:00',
            $b['room']        ?? '',
            (int)($b['semester'] ?? 1),
            $b['academic_year'] ?? '2024/2025',
            $id
        ]);
        json_ok(null, 'Timetable entry updated.');
    }

    case 'delete_timetable': {
        $id = (int)(body()['id'] ?? 0);
        if (!$id) json_err('Missing id.');
        db()->prepare("DELETE FROM timetable WHERE id = ?")->execute([$id]);
        json_ok(null, 'Entry deleted.');
    }

    // --------------------------------------------------------
    // ALL SESSIONS
    // --------------------------------------------------------
    case 'all_sessions': {
        $rows = db()->query(
            "SELECT s.id, s.unit_name, s.unit_code, s.room, s.status,
                    s.created_at, s.ended_at,
                    l.full_name AS lecturer_name,
                    COUNT(ar.id) AS attendee_count
             FROM sessions s
             JOIN lecturers l ON l.id = s.lecturer_id
             LEFT JOIN attendance_records ar ON ar.session_id = s.id
             GROUP BY s.id
             ORDER BY s.created_at DESC"
        )->fetchAll();
        json_ok($rows);
    }

    case 'end_session': {
        $id = (int)(body()['id'] ?? 0);
        if (!$id) json_err('Missing id.');
        db()->prepare("UPDATE sessions SET status='ended', ended_at=NOW() WHERE id=?")->execute([$id]);
        json_ok(null, 'Session ended.');
    }

    case 'delete_session': {
        $id = (int)(body()['id'] ?? 0);
        if (!$id) json_err('Missing id.');
        db()->prepare("DELETE FROM sessions WHERE id = ?")->execute([$id]);
        json_ok(null, 'Session deleted.');
    }

    // --------------------------------------------------------
    default:
        json_err('Unknown action.', 404);
}
