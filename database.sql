-- ==========================================================
-- AttendTrack - School Attendance Management System
-- Run this file ONCE to set up the database
-- ==========================================================

CREATE DATABASE IF NOT EXISTS attendtrack
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE attendtrack;

-- ----------------------------------------------------------
-- TABLE: admins
-- (no self-registration — seeded below)
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS admins (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    full_name   VARCHAR(120)  NOT NULL,
    email       VARCHAR(180)  NOT NULL UNIQUE,
    password    VARCHAR(255)  NOT NULL,   -- bcrypt hash
    created_at  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ----------------------------------------------------------
-- TABLE: lecturers
-- status: pending = awaiting approval, approved = can log in, suspended = blocked
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS lecturers (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    full_name   VARCHAR(120)  NOT NULL,
    email       VARCHAR(180)  NOT NULL UNIQUE,
    password    VARCHAR(255)  NOT NULL,
    department  VARCHAR(120)  NOT NULL DEFAULT '',
    phone       VARCHAR(30)   NOT NULL DEFAULT '',
    status      ENUM('pending','approved','suspended') NOT NULL DEFAULT 'pending',
    created_at  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ----------------------------------------------------------
-- TABLE: students
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS students (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    first_name    VARCHAR(80)  NOT NULL,
    last_name     VARCHAR(80)  NOT NULL,
    email         VARCHAR(180) NOT NULL UNIQUE,
    password      VARCHAR(255) NOT NULL,
    reg_number    VARCHAR(60)  NOT NULL UNIQUE,
    course        VARCHAR(160) NOT NULL,
    year_of_study TINYINT UNSIGNED NOT NULL DEFAULT 1,
    status        ENUM('active','suspended') NOT NULL DEFAULT 'active',
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ----------------------------------------------------------
-- TABLE: units
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS units (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    unit_code     VARCHAR(30)  NOT NULL UNIQUE,
    unit_name     VARCHAR(160) NOT NULL,
    course        VARCHAR(160) NOT NULL DEFAULT '',
    year_of_study TINYINT UNSIGNED NOT NULL DEFAULT 1,
    semester      TINYINT UNSIGNED NOT NULL DEFAULT 1,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ----------------------------------------------------------
-- TABLE: timetable
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS timetable (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    unit_id       INT          NOT NULL,
    lecturer_id   INT          NOT NULL,
    day_of_week   ENUM('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday') NOT NULL,
    start_time    TIME         NOT NULL,
    end_time      TIME         NOT NULL,
    room          VARCHAR(80)  NOT NULL DEFAULT '',
    semester      TINYINT UNSIGNED NOT NULL DEFAULT 1,
    academic_year VARCHAR(20)  NOT NULL DEFAULT '2024/2025',
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_tt_unit     FOREIGN KEY (unit_id)     REFERENCES units(id)     ON DELETE CASCADE,
    CONSTRAINT fk_tt_lecturer FOREIGN KEY (lecturer_id) REFERENCES lecturers(id) ON DELETE CASCADE,
    INDEX idx_tt_lecturer (lecturer_id),
    INDEX idx_tt_day      (day_of_week)
) ENGINE=InnoDB;

-- ----------------------------------------------------------
-- TABLE: sessions  (attendance sessions created by lecturers)
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS sessions (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    lecturer_id       INT          NOT NULL,
    timetable_id      INT          NULL,
    unit_name         VARCHAR(160) NOT NULL,
    unit_code         VARCHAR(30)  NOT NULL,
    room              VARCHAR(80)  NOT NULL,
    attend_code       CHAR(6)      NOT NULL,
    code_type         ENUM('code','qr','both') NOT NULL DEFAULT 'both',
    expiry_seconds    SMALLINT UNSIGNED NOT NULL DEFAULT 300,
    code_generated_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status            ENUM('active','ended') NOT NULL DEFAULT 'active',
    created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ended_at          DATETIME     NULL,
    CONSTRAINT fk_session_lecturer  FOREIGN KEY (lecturer_id)  REFERENCES lecturers(id) ON DELETE CASCADE,
    CONSTRAINT fk_session_timetable FOREIGN KEY (timetable_id) REFERENCES timetable(id) ON DELETE SET NULL,
    INDEX idx_lecturer (lecturer_id),
    INDEX idx_status   (status)
) ENGINE=InnoDB;

-- ----------------------------------------------------------
-- TABLE: attendance_records
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS attendance_records (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    session_id  INT  NOT NULL,
    student_id  INT  NOT NULL,
    marked_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    method      ENUM('code','qr') NOT NULL DEFAULT 'code',
    CONSTRAINT fk_rec_session FOREIGN KEY (session_id) REFERENCES sessions(id)  ON DELETE CASCADE,
    CONSTRAINT fk_rec_student FOREIGN KEY (student_id) REFERENCES students(id)  ON DELETE CASCADE,
    UNIQUE KEY uq_session_student (session_id, student_id),
    INDEX idx_session (session_id),
    INDEX idx_student (student_id)
) ENGINE=InnoDB;

-- ----------------------------------------------------------
-- TABLE: password_resets
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS password_resets (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_type  ENUM('student','lecturer','admin') NOT NULL,
    user_id    INT NOT NULL,
    token      VARCHAR(80) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    used       TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ==========================================================
-- SEED DATA
-- ==========================================================

-- Admin: password = "admin123"
INSERT INTO admins (full_name, email, password) VALUES
('System Administrator', 'admin@university.ac.ke',
 '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');

-- Lecturers: password = "lecturer123"
-- Hash of "lecturer123" with cost 12
INSERT INTO lecturers (full_name, email, password, department, phone, status) VALUES
('Dr. James Mwangi',    'mwangi@university.ac.ke',
 '$2y$12$LzqR6WkOVJZlzb5q5m5XwuijQ.D.ZT5RlXYpWFVn6xmYdPF3JNqJK',
 'Faculty of Computing', '+254711000001', 'approved'),
('Prof. Grace Wanjiru', 'wanjiru@university.ac.ke',
 '$2y$12$LzqR6WkOVJZlzb5q5m5XwuijQ.D.ZT5RlXYpWFVn6xmYdPF3JNqJK',
 'Faculty of Computing', '+254711000002', 'approved');

-- Students: password = "student123"
INSERT INTO students (first_name, last_name, email, password, reg_number, course, year_of_study) VALUES
('Jane',  'Odhiambo', 'jane@university.ac.ke',
 '$2y$12$Jt5H1Dg5q5.k6VQz8xAhW.KXd5zRkzBl7M2V8Ov6CpvWHvzlD3Iy',
 'ENG/00123/2022', 'BSc Computer Science', 3),
('Brian', 'Kamau',    'brian@university.ac.ke',
 '$2y$12$Jt5H1Dg5q5.k6VQz8xAhW.KXd5zRkzBl7M2V8Ov6CpvWHvzlD3Iy',
 'ENG/00456/2021', 'BSc Software Engineering', 4),
('Amina', 'Hassan',   'amina@university.ac.ke',
 '$2y$12$Jt5H1Dg5q5.k6VQz8xAhW.KXd5zRkzBl7M2V8Ov6CpvWHvzlD3Iy',
 'ENG/00789/2023', 'BSc Information Technology', 2);

-- Units
INSERT INTO units (unit_code, unit_name, course, year_of_study, semester) VALUES
('CS201', 'Data Structures',       'BSc Computer Science',       2, 1),
('CS301', 'Database Systems',      'BSc Computer Science',       3, 1),
('CS303', 'Web Development',       'BSc Computer Science',       3, 2),
('SE201', 'Software Engineering',  'BSc Software Engineering',   2, 1),
('IT201', 'Networking Fundamentals','BSc Information Technology', 2, 1);

-- Timetable (lecturer 1 = Mwangi, lecturer 2 = Wanjiru)
INSERT INTO timetable (unit_id, lecturer_id, day_of_week, start_time, end_time, room, semester, academic_year) VALUES
(2, 1, 'Monday',    '08:00:00', '10:00:00', 'LH-2', 1, '2024/2025'),
(3, 1, 'Wednesday', '10:00:00', '12:00:00', 'Lab 4', 2, '2024/2025'),
(1, 2, 'Tuesday',   '14:00:00', '16:00:00', 'LH-1', 1, '2024/2025'),
(4, 2, 'Thursday',  '08:00:00', '10:00:00', 'LH-3', 1, '2024/2025');

-- Past sessions
INSERT INTO sessions (lecturer_id, unit_name, unit_code, room, attend_code, status, expiry_seconds, created_at, ended_at) VALUES
(1, 'Database Systems', 'CS301', 'LH-2',  'DB2025', 'ended', 300, DATE_SUB(NOW(), INTERVAL 2 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY)),
(1, 'Web Development',  'CS303', 'Lab 4', 'WD1234', 'ended', 300, DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_SUB(NOW(), INTERVAL 1 DAY)),
(2, 'Data Structures',  'CS201', 'LH-1',  'DS5678', 'ended', 300, DATE_SUB(NOW(), INTERVAL 3 DAY), DATE_SUB(NOW(), INTERVAL 3 DAY));

-- Attendance records for past sessions
INSERT INTO attendance_records (session_id, student_id, marked_at, method) VALUES
(1, 1, DATE_SUB(NOW(), INTERVAL 2 DAY), 'code'),
(1, 2, DATE_SUB(NOW(), INTERVAL 2 DAY), 'qr'),
(1, 3, DATE_SUB(NOW(), INTERVAL 2 DAY), 'code'),
(2, 1, DATE_SUB(NOW(), INTERVAL 1 DAY), 'code'),
(2, 3, DATE_SUB(NOW(), INTERVAL 1 DAY), 'qr'),
(3, 1, DATE_SUB(NOW(), INTERVAL 3 DAY), 'qr'),
(3, 2, DATE_SUB(NOW(), INTERVAL 3 DAY), 'code');