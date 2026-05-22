<?php
// api/auth.php
require_once __DIR__ . '/../includes/config.php';
start_session();

$action = $_GET['action'] ?? '';

switch ($action) {

    // --------------------------------------------------------
    // STUDENT LOGIN
    // --------------------------------------------------------
    case 'login_student': {
        $b        = body();
        $email    = trim($b['email']    ?? '');
        $password =      $b['password'] ?? '';
        if (!$email || !$password) json_err('Email and password are required.');

        $stmt = db()->prepare('SELECT * FROM students WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password'])) {
            json_err('Invalid email or password.');
        }
        if ($user['status'] === 'suspended') {
            json_err('Your account has been suspended. Contact the administrator.');
        }

        $_SESSION['student_id']  = $user['id'];
        $_SESSION['lecturer_id'] = null;
        $_SESSION['admin_id']    = null;
        unset($user['password']);
        json_ok(['user' => $user, 'role' => 'student']);
    }

    // --------------------------------------------------------
    // LECTURER LOGIN
    // --------------------------------------------------------
    case 'login_lecturer': {
        $b        = body();
        $email    = trim($b['email']    ?? '');
        $password =      $b['password'] ?? '';
        if (!$email || !$password) json_err('Email and password are required.');

        $stmt = db()->prepare('SELECT * FROM lecturers WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password'])) {
            json_err('Invalid email or password.');
        }
        if ($user['status'] === 'pending') {
            json_err('Your account is awaiting admin approval. You will be notified once approved.');
        }
        if ($user['status'] === 'suspended') {
            json_err('Your account has been suspended. Contact the administrator.');
        }

        $_SESSION['lecturer_id'] = $user['id'];
        $_SESSION['student_id']  = null;
        $_SESSION['admin_id']    = null;
        unset($user['password']);
        json_ok(['user' => $user, 'role' => 'lecturer']);
    }

    // --------------------------------------------------------
    // ADMIN LOGIN
    // --------------------------------------------------------
    case 'login_admin': {
        $b        = body();
        $email    = trim($b['email']    ?? '');
        $password =      $b['password'] ?? '';
        if (!$email || !$password) json_err('Email and password are required.');

        $stmt = db()->prepare('SELECT * FROM admins WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password'])) {
            json_err('Invalid email or password.');
        }

        $_SESSION['admin_id']    = $user['id'];
        $_SESSION['lecturer_id'] = null;
        $_SESSION['student_id']  = null;
        unset($user['password']);
        json_ok(['user' => $user, 'role' => 'admin']);
    }

    // --------------------------------------------------------
    // STUDENT REGISTRATION
    // --------------------------------------------------------
    case 'register_student': {
        $b          = body();
        $first_name = trim($b['first_name']     ?? '');
        $last_name  = trim($b['last_name']      ?? '');
        $email      = trim($b['email']          ?? '');
        $password   =      $b['password']       ?? '';
        $reg_number = trim($b['reg_number']     ?? '');
        $course     = trim($b['course']         ?? '');
        $year       = (int)($b['year_of_study'] ?? 0);

        if (!$first_name || !$last_name || !$email || !$password || !$reg_number || !$course || !$year) {
            json_err('All fields are required.');
        }
        if (strlen($password) < 6)  json_err('Password must be at least 6 characters.');
        if ($year < 1 || $year > 6) json_err('Year of study must be between 1 and 6.');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_err('Invalid email address.');

        $chk = db()->prepare('SELECT id FROM students WHERE email = ? OR reg_number = ? LIMIT 1');
        $chk->execute([$email, $reg_number]);
        if ($chk->fetch()) json_err('An account with that email or registration number already exists.');

        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
        $ins  = db()->prepare(
            'INSERT INTO students (first_name, last_name, email, password, reg_number, course, year_of_study)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([$first_name, $last_name, $email, $hash, $reg_number, $course, $year]);
        $id = (int) db()->lastInsertId();

        $_SESSION['student_id']  = $id;
        $_SESSION['lecturer_id'] = null;
        $_SESSION['admin_id']    = null;

        json_ok([
            'user' => compact('id','first_name','last_name','email','reg_number','course','year'),
            'role' => 'student'
        ], 'Account created successfully.');
    }

    // --------------------------------------------------------
    // LECTURER REGISTRATION (requires admin approval before login)
    // --------------------------------------------------------
    case 'register_lecturer': {
        $b          = body();
        $full_name  = trim($b['full_name']  ?? '');
        $email      = trim($b['email']      ?? '');
        $department = trim($b['department'] ?? '');
        $phone      = trim($b['phone']      ?? '');
        $password   =      $b['password']   ?? '';

        if (!$full_name || !$email || !$password) {
            json_err('Full name, email, and password are required.');
        }
        if (strlen($password) < 6) json_err('Password must be at least 6 characters.');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_err('Invalid email address.');

        $chk = db()->prepare('SELECT id FROM lecturers WHERE email = ? LIMIT 1');
        $chk->execute([$email]);
        if ($chk->fetch()) json_err('An account with that email already exists.');

        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
        $ins  = db()->prepare(
            'INSERT INTO lecturers (full_name, email, password, department, phone, status)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        // status = 'pending' by default — admin must approve before this lecturer can log in
        $ins->execute([$full_name, $email, $hash, $department, $phone, 'pending']);

        json_ok(null, 'Registration submitted. An administrator will review and approve your account before you can log in.');
    }

    // --------------------------------------------------------
    // LOGOUT
    // --------------------------------------------------------
    case 'logout': {
        session_destroy();
        json_ok(null, 'Logged out.');
    }

    // --------------------------------------------------------
    // WHO AM I (auto-login check on page load)
    // --------------------------------------------------------
    case 'me': {
        if (!empty($_SESSION['student_id'])) {
            $user = auth_student();
            json_ok(['user' => $user, 'role' => 'student']);
        } elseif (!empty($_SESSION['lecturer_id'])) {
            $user = auth_lecturer();
            json_ok(['user' => $user, 'role' => 'lecturer']);
        } elseif (!empty($_SESSION['admin_id'])) {
            $user = auth_admin();
            json_ok(['user' => $user, 'role' => 'admin']);
        } else {
            json_err('Not authenticated.', 401);
        }
    }

    // --------------------------------------------------------
    // REQUEST PASSWORD RESET TOKEN
    // --------------------------------------------------------
    case 'request_reset': {
        $b         = body();
        $email     = trim($b['email']     ?? '');
        $user_type = trim($b['user_type'] ?? '');

        if (!$email || !in_array($user_type, ['student','lecturer','admin'])) {
            json_err('Email and account type are required.');
        }

        $table = $user_type === 'student' ? 'students'
               : ($user_type === 'lecturer' ? 'lecturers' : 'admins');

        $stmt = db()->prepare("SELECT id FROM {$table} WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        // Don't reveal whether the email exists (security best practice)
        // but in demo mode we return the token directly
        if (!$user) {
            json_err('No account found with that email address.');
        }

        // Delete any existing unused tokens for this user
        $del = db()->prepare('DELETE FROM password_resets WHERE user_type = ? AND user_id = ?');
        $del->execute([$user_type, $user['id']]);

        $token     = bin2hex(random_bytes(24)); // 48-char hex token
        $expiresAt = date('Y-m-d H:i:s', strtotime('+1 hour'));

        $ins = db()->prepare(
            'INSERT INTO password_resets (user_type, user_id, token, expires_at)
             VALUES (?, ?, ?, ?)'
        );
        $ins->execute([$user_type, $user['id'], $token, $expiresAt]);

        // In production: email this token. In demo: return it directly.
        json_ok(['token' => $token], 'Reset token generated. In production this would be emailed to you.');
    }

    // --------------------------------------------------------
    // RESET PASSWORD USING TOKEN
    // --------------------------------------------------------
    case 'reset_password': {
        $b        = body();
        $token    = trim($b['token']    ?? '');
        $password = trim($b['password'] ?? '');
        $confirm  = trim($b['confirm']  ?? '');

        if (!$token || !$password) json_err('Token and new password are required.');
        if ($password !== $confirm) json_err('Passwords do not match.');
        if (strlen($password) < 6)  json_err('Password must be at least 6 characters.');

        $stmt = db()->prepare(
            'SELECT * FROM password_resets
             WHERE token = ? AND used = 0 AND expires_at > NOW()
             LIMIT 1'
        );
        $stmt->execute([$token]);
        $reset = $stmt->fetch();

        if (!$reset) json_err('This reset token is invalid or has expired.');

        $table = $reset['user_type'] === 'student' ? 'students'
               : ($reset['user_type'] === 'lecturer' ? 'lecturers' : 'admins');

        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
        $upd  = db()->prepare("UPDATE {$table} SET password = ? WHERE id = ?");
        $upd->execute([$hash, $reset['user_id']]);

        // Mark token as used
        $mark = db()->prepare('UPDATE password_resets SET used = 1 WHERE id = ?');
        $mark->execute([$reset['id']]);

        json_ok(null, 'Password reset successfully. You can now log in with your new password.');
    }

    // --------------------------------------------------------
    default:
        json_err('Unknown action.', 404);
}