-- ============================================================
-- CRAD MIGRATION: USER TYPES, SECURITY, AUDIT LOGS, DEFENSE DB
-- Safe to run on an existing student_management database.
-- Run once (phpMyAdmin > SQL, or: mysql -uroot student_management < this file)
-- ============================================================

USE student_management;

-- ------------------------------------------------------------
-- 1. USER TYPES
--    Legacy -> new mapping:
--      CRAD Official -> Coordinator
--      Adviser       -> Panelist
--      Teacher       -> Acad Officer
--    The built-in "admin" account becomes the Super Admin.
-- ------------------------------------------------------------

ALTER TABLE users MODIFY role ENUM(
    'Student', 'Teacher', 'Adviser', 'Admin', 'CRAD Official', 'Panelist',
    'Super Admin', 'Staff', 'Coordinator', 'Acad Officer'
) NOT NULL DEFAULT 'Student';

UPDATE users SET role = 'Coordinator'  WHERE role = 'CRAD Official';
UPDATE users SET role = 'Panelist'     WHERE role = 'Adviser';
UPDATE users SET role = 'Acad Officer' WHERE role = 'Teacher';
UPDATE users SET role = 'Super Admin'  WHERE username = 'admin';

ALTER TABLE users MODIFY role ENUM(
    'Super Admin', 'Admin', 'Staff', 'Coordinator', 'Acad Officer', 'Student', 'Panelist'
) NOT NULL DEFAULT 'Student';

-- Login tracking (ignore "Duplicate column" errors if re-run)
ALTER TABLE users ADD COLUMN last_login_at DATETIME DEFAULT NULL;
ALTER TABLE users ADD COLUMN last_login_ip VARCHAR(45) DEFAULT NULL;

-- ------------------------------------------------------------
-- 2. AUDIT LOGS (logins, logouts, timeouts, OTP, changes, exports)
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED DEFAULT NULL,
    username VARCHAR(150) DEFAULT NULL,
    role VARCHAR(50) DEFAULT NULL,
    action VARCHAR(80) NOT NULL,
    module VARCHAR(80) DEFAULT NULL,
    details TEXT DEFAULT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    user_agent VARCHAR(255) DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_audit_user (user_id),
    INDEX idx_audit_action (action),
    INDEX idx_audit_module (module),
    INDEX idx_audit_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 3. DEFENSE SCHEDULING (moved from browser storage to database)
-- ------------------------------------------------------------

ALTER TABLE defense_schedules ADD COLUMN adviser_name VARCHAR(200) DEFAULT NULL;
ALTER TABLE defense_schedules ADD COLUMN semester VARCHAR(50) DEFAULT NULL;
ALTER TABLE defense_schedules ADD COLUMN defense_mode VARCHAR(50) DEFAULT NULL;
