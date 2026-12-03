-- ============================================================
-- STUDENT MANAGEMENT SYSTEM + CRAD RESEARCH DEFENSE SYSTEM
-- COMPLETE CLEAN DATABASE
-- ============================================================

CREATE DATABASE IF NOT EXISTS student_management
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE student_management;

SET FOREIGN_KEY_CHECKS = 0;


-- ============================================================
-- DROP EXISTING TABLES
-- DROP CHILD TABLES FIRST
-- ============================================================

DROP VIEW IF EXISTS vw_defense_statistics;
DROP VIEW IF EXISTS vw_upcoming_defenses;
DROP VIEW IF EXISTS vw_defense_calendar;
DROP VIEW IF EXISTS vw_defense_panelists;
DROP VIEW IF EXISTS vw_defense_schedules;

DROP TABLE IF EXISTS defense_notifications;
DROP TABLE IF EXISTS defense_panelists;
DROP TABLE IF EXISTS defense_schedules;
DROP TABLE IF EXISTS defense_panels;

DROP TABLE IF EXISTS student_documents;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS student_scholarships;
DROP TABLE IF EXISTS scholarships;
DROP TABLE IF EXISTS account_statements;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS research_proposal_panelists;
DROP TABLE IF EXISTS research_proposal_advisers;
DROP TABLE IF EXISTS attendance;
DROP TABLE IF EXISTS grades;
DROP TABLE IF EXISTS subject_enrollments;
DROP TABLE IF EXISTS enrollment_subjects;
DROP TABLE IF EXISTS enrollments;
DROP TABLE IF EXISTS class_schedules;
DROP TABLE IF EXISTS subjects;
DROP TABLE IF EXISTS announcements;
DROP TABLE IF EXISTS faculty;
DROP TABLE IF EXISTS advisers;
DROP TABLE IF EXISTS student_profiles;
DROP TABLE IF EXISTS academic_terms;
DROP TABLE IF EXISTS research_proposal_submissions;
DROP TABLE IF EXISTS users;

SET FOREIGN_KEY_CHECKS = 1;


-- ============================================================
-- 1. USERS
-- ============================================================

CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    username VARCHAR(100) NOT NULL UNIQUE,

    password VARCHAR(255) NOT NULL,

    full_name VARCHAR(150) NOT NULL,

    email VARCHAR(150) DEFAULT NULL,

    course VARCHAR(150) DEFAULT NULL,

    admission_type VARCHAR(100) DEFAULT NULL,

    student_id VARCHAR(50) DEFAULT NULL UNIQUE,

    year_level VARCHAR(100) DEFAULT NULL,

    avatar_initials VARCHAR(10) DEFAULT NULL,

    role ENUM(
        'Super Admin',
        'Admin',
        'Staff',
        'Coordinator',
        'Academic Staff',
        'Student',
        'Panelist'
    ) NOT NULL DEFAULT 'Student',

    last_login_at DATETIME DEFAULT NULL,

    last_login_ip VARCHAR(45) DEFAULT NULL,

    status ENUM(
        'Active',
        'Inactive',
        'Suspended'
    ) NOT NULL DEFAULT 'Active',

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_users_role (role),
    INDEX idx_users_status (status),
    INDEX idx_users_course (course)

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 1B. RESEARCH PROPOSAL SUBMISSIONS
-- ============================================================

CREATE TABLE research_proposal_submissions (

    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,

    user_id INT UNSIGNED NOT NULL,

    project_title VARCHAR(255) NOT NULL,

    principal_investigator VARCHAR(150) NOT NULL,

    category VARCHAR(100) NOT NULL,

    research_team VARCHAR(1000) DEFAULT NULL,

    abstract TEXT NOT NULL,

    original_filename VARCHAR(255) NOT NULL,

    stored_filename CHAR(36) NOT NULL,

    status ENUM(
        'Submitted',
        'In Review',
        'Approved',
        'Rejected'
    ) NOT NULL DEFAULT 'Submitted',

    review_notes TEXT DEFAULT NULL,

    reviewed_by INT UNSIGNED DEFAULT NULL,

    reviewed_at DATETIME DEFAULT NULL,

    submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_research_proposals_user (user_id),
    INDEX idx_research_proposals_status (status),

    CONSTRAINT fk_research_proposal_user
        FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE CASCADE

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 2. STUDENT PROFILES
-- ============================================================

CREATE TABLE student_profiles (

    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    user_id INT UNSIGNED DEFAULT NULL,

    student_id VARCHAR(50) NOT NULL UNIQUE,

    first_name VARCHAR(100) NOT NULL,

    middle_name VARCHAR(100) DEFAULT NULL,

    last_name VARCHAR(100) NOT NULL,

    suffix VARCHAR(20) DEFAULT NULL,

    date_of_birth DATE DEFAULT NULL,

    place_of_birth VARCHAR(150) DEFAULT NULL,

    sex VARCHAR(30) DEFAULT NULL,

    civil_status VARCHAR(30) DEFAULT NULL,

    nationality VARCHAR(80) DEFAULT 'Filipino',

    religion VARCHAR(80) DEFAULT NULL,

    student_type VARCHAR(40) DEFAULT 'Regular',

    student_status VARCHAR(40) DEFAULT 'Active',

    photo_path VARCHAR(255) DEFAULT NULL,

    mobile_number VARCHAR(40) DEFAULT NULL,

    email VARCHAR(150) DEFAULT NULL,

    current_address TEXT DEFAULT NULL,

    permanent_address TEXT DEFAULT NULL,

    city_municipality VARCHAR(100) DEFAULT NULL,

    province VARCHAR(100) DEFAULT NULL,

    academic_program VARCHAR(150) DEFAULT NULL,

    year_level VARCHAR(50) DEFAULT NULL,

    section_name VARCHAR(100) DEFAULT NULL,

    emergency_contact_name VARCHAR(150) DEFAULT NULL,

    emergency_contact_number VARCHAR(50) DEFAULT NULL,

    emergency_contact_relationship VARCHAR(80) DEFAULT NULL,

    guardian_name VARCHAR(150) DEFAULT NULL,

    guardian_contact VARCHAR(50) DEFAULT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_profile_user (user_id),

    CONSTRAINT fk_student_profile_user
        FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 3. ADVISERS
-- ============================================================

CREATE TABLE advisers (

    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    user_id INT UNSIGNED DEFAULT NULL,

    name VARCHAR(150) NOT NULL,

    faculty_code VARCHAR(20) DEFAULT NULL,

    first_name VARCHAR(80) DEFAULT NULL,

    middle_name VARCHAR(80) DEFAULT NULL,

    last_name VARCHAR(80) DEFAULT NULL,

    email VARCHAR(150) DEFAULT NULL,

    contact_number VARCHAR(50) DEFAULT NULL,

    department VARCHAR(150) DEFAULT NULL,

    position VARCHAR(100) DEFAULT NULL,

    section_name VARCHAR(100) DEFAULT NULL,

    academic_program VARCHAR(150) DEFAULT NULL,

    expertise VARCHAR(500) DEFAULT NULL,

    specialization VARCHAR(200) DEFAULT NULL,

    years_experience TINYINT UNSIGNED DEFAULT NULL,

    employment_type VARCHAR(50) DEFAULT NULL,

    hire_date DATE DEFAULT NULL,

    photo_path VARCHAR(255) DEFAULT NULL,

    status ENUM(
        'Active',
        'Inactive'
    ) DEFAULT 'Active',

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_adviser_user (user_id),
    INDEX idx_adviser_status (status),
    UNIQUE KEY unique_adviser_faculty_code (faculty_code),

    CONSTRAINT fk_adviser_user
        FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;

CREATE TABLE faculty (

    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    faculty_id VARCHAR(50) NOT NULL UNIQUE,

    first_name VARCHAR(100) NOT NULL,

    middle_name VARCHAR(100) DEFAULT NULL,

    last_name VARCHAR(100) NOT NULL,

    email VARCHAR(150) NOT NULL UNIQUE,

    contact_number VARCHAR(50) DEFAULT NULL,

    department VARCHAR(150) DEFAULT NULL,

    position VARCHAR(100) DEFAULT NULL,

    specialization VARCHAR(200) DEFAULT NULL,

    employment_type VARCHAR(50) DEFAULT NULL,

    date_hired DATE DEFAULT NULL,

    status ENUM(
        'Active',
        'Inactive'
    ) NOT NULL DEFAULT 'Active',

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_faculty_department (department),
    INDEX idx_faculty_status (status)

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;

INSERT INTO faculty
(
    faculty_id,
    first_name,
    middle_name,
    last_name,
    email,
    contact_number,
    department,
    position,
    specialization,
    employment_type,
    date_hired,
    status
)
VALUES
(
    'FAC-001', 'Juan', 'Dela', 'Cruz', 'juan.delacruz@example.test', '09XX XXX 0001',
    'IT', 'Professor', 'Computer Science, Web Development', 'Full-time', '2018-06-01', 'Active'
),
(
    'FAC-002', 'Maria', NULL, 'Santos', 'maria.santos@example.test', '09XX XXX 0002',
    'Business', 'Instructor', 'Business Administration', 'Full-time', '2020-08-15', 'Active'
),
(
    'FAC-003', 'Pedro', NULL, 'Reyes', 'pedro.reyes@example.test', '09XX XXX 0003',
    'Education', 'Assistant Professor', 'Curriculum Development', 'Full-time', '2017-06-01', 'Inactive'
),
(
    'FAC-004', 'Liza', NULL, 'Moreno', 'liza.moreno@example.test', '09XX XXX 0004',
    'Nursing', 'Instructor', 'Clinical Nursing', 'Full-time', '2021-01-10', 'Active'
),
(
    'FAC-005', 'Carlos', NULL, 'Ramirez', 'carlos.ramirez@example.test', '09XX XXX 0005',
    'Engineering', 'Professor', 'Civil Engineering', 'Full-time', '2016-06-01', 'Active'
),
(
    'FAC-006', 'Angela', NULL, 'Garcia', 'angela.garcia@example.test', '09XX XXX 0006',
    'IT', 'Instructor', 'Database Systems', 'Full-time', '2022-08-01', 'Active'
),
(
    'FAC-007', 'Daniel', NULL, 'Cruz', 'daniel.cruz@example.test', '09XX XXX 0007',
    'Business', 'Assistant Professor', 'Finance', 'Full-time', '2019-06-01', 'Active'
),
(
    'FAC-008', 'Theresa', NULL, 'Lopez', 'theresa.lopez@example.test', '09XX XXX 0008',
    'Arts & Design', 'Instructor', 'Graphic Design', 'Part-time', '2020-08-15', 'Inactive'
),
(
    'FAC-009', 'Rafael', NULL, 'Santos', 'rafael.santos@example.test', '09XX XXX 0009',
    'Engineering', 'Professor', 'Electrical Engineering', 'Full-time', '2015-06-01', 'Active'
),
(
    'FAC-010', 'Patricia', NULL, 'Villanueva', 'patricia.villanueva@example.test', '09XX XXX 0010',
    'Education', 'Instructor', 'Early Childhood Education', 'Full-time', '2023-01-10', 'Active'
),
(
    'FAC-011', 'Miguel', NULL, 'Bautista', 'miguel.bautista@example.test', '09XX XXX 0011',
    'Nursing', 'Associate Professor', 'Community Health', 'Full-time', '2018-08-01', 'Active'
),
(
    'FAC-012', 'Sofia', NULL, 'Mendoza', 'sofia.mendoza@example.test', '09XX XXX 0012',
    'Arts & Design', 'Instructor', 'Multimedia Arts', 'Part-time', '2024-01-10', 'Active'
);

CREATE TABLE research_proposal_advisers (

    proposal_id INT UNSIGNED NOT NULL PRIMARY KEY,

    adviser_id INT UNSIGNED NOT NULL,

    assigned_by INT UNSIGNED DEFAULT NULL,

    assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_proposal_adviser (adviser_id),

    CONSTRAINT fk_proposal_adviser_proposal
        FOREIGN KEY (proposal_id)
        REFERENCES research_proposal_submissions(id)
        ON DELETE CASCADE,

    CONSTRAINT fk_proposal_adviser_adviser
        FOREIGN KEY (adviser_id)
        REFERENCES advisers(id)
        ON DELETE RESTRICT,

    CONSTRAINT fk_proposal_adviser_assigner
        FOREIGN KEY (assigned_by)
        REFERENCES users(id)
        ON DELETE SET NULL

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


CREATE TABLE research_proposal_panelists (

    proposal_id INT UNSIGNED NOT NULL,

    adviser_id INT UNSIGNED NOT NULL,

    assigned_by INT UNSIGNED DEFAULT NULL,

    assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (proposal_id, adviser_id),

    INDEX idx_research_proposal_panelist_adviser (adviser_id),

    CONSTRAINT fk_research_proposal_panelist_proposal
        FOREIGN KEY (proposal_id)
        REFERENCES research_proposal_submissions(id)
        ON DELETE CASCADE,

    CONSTRAINT fk_research_proposal_panelist_adviser
        FOREIGN KEY (adviser_id)
        REFERENCES advisers(id)
        ON DELETE RESTRICT,

    CONSTRAINT fk_research_proposal_panelist_assigner
        FOREIGN KEY (assigned_by)
        REFERENCES users(id)
        ON DELETE SET NULL

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 4. ACADEMIC TERMS
-- ============================================================

CREATE TABLE academic_terms (

    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    academic_year VARCHAR(30) NOT NULL,

    semester ENUM(
        'First Semester',
        'Second Semester',
        'Summer'
    ) NOT NULL,

    start_date DATE DEFAULT NULL,

    end_date DATE DEFAULT NULL,

    status ENUM(
        'Upcoming',
        'Active',
        'Completed'
    ) DEFAULT 'Upcoming',

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY unique_term (
        academic_year,
        semester
    ),

    CONSTRAINT chk_term_dates
        CHECK (
            end_date IS NULL
            OR start_date IS NULL
            OR end_date >= start_date
        ),

    INDEX idx_term_status (status)

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 5. SUBJECTS
-- ============================================================

CREATE TABLE subjects (

    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    code VARCHAR(30) NOT NULL UNIQUE,

    name VARCHAR(200) NOT NULL,

    description TEXT DEFAULT NULL,

    units DECIMAL(3,1) DEFAULT 3.0,

    lecture_hours DECIMAL(5,2) DEFAULT NULL,

    laboratory_hours DECIMAL(5,2) DEFAULT NULL,

    instructor VARCHAR(150) DEFAULT NULL,

    department VARCHAR(150) DEFAULT NULL,

    year_level VARCHAR(50) DEFAULT NULL,

    semester VARCHAR(50) DEFAULT NULL,

    prerequisite VARCHAR(200) DEFAULT NULL,

    status ENUM(
        'Active',
        'Inactive'
    ) DEFAULT 'Active',

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_subject_year (year_level),
    INDEX idx_subject_semester (semester)

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 6. CLASS SCHEDULES
-- ============================================================

CREATE TABLE class_schedules (

    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    subject_id INT UNSIGNED NOT NULL,

    academic_term_id INT UNSIGNED NOT NULL,

    instructor VARCHAR(150) DEFAULT NULL,

    room VARCHAR(100) DEFAULT NULL,

    day VARCHAR(30) DEFAULT NULL,

    start_time TIME DEFAULT NULL,

    end_time TIME DEFAULT NULL,

    section_name VARCHAR(100) DEFAULT NULL,

    status ENUM(
        'Active',
        'Inactive'
    ) DEFAULT 'Active',

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_schedule_subject
        FOREIGN KEY (subject_id)
        REFERENCES subjects(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT fk_schedule_term
        FOREIGN KEY (academic_term_id)
        REFERENCES academic_terms(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 7. ENROLLMENTS
-- ============================================================

CREATE TABLE enrollments (

    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    user_id INT UNSIGNED NOT NULL,

    academic_term_id INT UNSIGNED DEFAULT NULL,

    academic_year VARCHAR(30) DEFAULT NULL,

    semester VARCHAR(50) DEFAULT NULL,

    year_level VARCHAR(50) DEFAULT NULL,

    section_name VARCHAR(100) DEFAULT NULL,

    status ENUM(
        'Pending',
        'Enrolled',
        'Approved',
        'Dropped',
        'Completed',
        'Cancelled'
    ) DEFAULT 'Pending',

    enrolled_at DATE DEFAULT NULL,

    approved_at DATE DEFAULT NULL,

    remarks TEXT DEFAULT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_enrollment_user (user_id),
    INDEX idx_enrollment_term (academic_term_id),

    CONSTRAINT fk_enrollment_user
        FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT fk_enrollment_term
        FOREIGN KEY (academic_term_id)
        REFERENCES academic_terms(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 8. ENROLLMENT SUBJECTS
-- ============================================================

CREATE TABLE enrollment_subjects (

    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    enrollment_id INT UNSIGNED NOT NULL,

    subject_id INT UNSIGNED NOT NULL,

    schedule_id INT UNSIGNED DEFAULT NULL,

    status ENUM(
        'Enrolled',
        'Dropped',
        'Completed'
    ) DEFAULT 'Enrolled',

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_es_enrollment
        FOREIGN KEY (enrollment_id)
        REFERENCES enrollments(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT fk_es_subject
        FOREIGN KEY (subject_id)
        REFERENCES subjects(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT fk_es_schedule
        FOREIGN KEY (schedule_id)
        REFERENCES class_schedules(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,

    UNIQUE KEY unique_enrollment_subject (
        enrollment_id,
        subject_id
    )

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 9. SUBJECT ENROLLMENTS
-- ============================================================

CREATE TABLE subject_enrollments (

    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    user_id INT UNSIGNED NOT NULL,

    subject_id INT UNSIGNED NOT NULL,

    academic_year VARCHAR(30) DEFAULT NULL,

    semester VARCHAR(50) DEFAULT NULL,

    section_name VARCHAR(100) DEFAULT NULL,

    status ENUM(
        'Enrolled',
        'Dropped',
        'Completed'
    ) DEFAULT 'Enrolled',

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_se_user
        FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT fk_se_subject
        FOREIGN KEY (subject_id)
        REFERENCES subjects(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 10. GRADES
-- ============================================================

CREATE TABLE grades (

    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    user_id INT UNSIGNED NOT NULL,

    subject_id INT UNSIGNED NOT NULL,

    academic_term_id INT UNSIGNED DEFAULT NULL,

    academic_year VARCHAR(30) DEFAULT NULL,

    semester VARCHAR(50) DEFAULT NULL,

    prelim DECIMAL(5,2) DEFAULT NULL,

    midterm DECIMAL(5,2) DEFAULT NULL,

    prefinal DECIMAL(5,2) DEFAULT NULL,

    final DECIMAL(5,2) DEFAULT NULL,

    final_grade DECIMAL(5,2) DEFAULT NULL,

    equivalent VARCHAR(20) DEFAULT NULL,

    remarks VARCHAR(100) DEFAULT NULL,

    instructor VARCHAR(150) DEFAULT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_grade_user (user_id),
    INDEX idx_grade_subject (subject_id),
    INDEX idx_grade_term (academic_term_id),

    CONSTRAINT fk_grade_user
        FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT fk_grade_subject
        FOREIGN KEY (subject_id)
        REFERENCES subjects(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT fk_grade_term
        FOREIGN KEY (academic_term_id)
        REFERENCES academic_terms(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 11. ATTENDANCE
-- ============================================================

CREATE TABLE attendance (

    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    user_id INT UNSIGNED NOT NULL,

    subject_id INT UNSIGNED NOT NULL,

    attendance_date DATE NOT NULL,

    status ENUM(
        'Present',
        'Absent',
        'Late',
        'Excused'
    ) NOT NULL DEFAULT 'Present',

    remarks VARCHAR(255) DEFAULT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_attendance_user (user_id),
    INDEX idx_attendance_subject (subject_id),
    INDEX idx_attendance_date (attendance_date),

    CONSTRAINT fk_attendance_user
        FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT fk_attendance_subject
        FOREIGN KEY (subject_id)
        REFERENCES subjects(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 12. ACCOUNT STATEMENTS
-- ============================================================

CREATE TABLE account_statements (

    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    user_id INT UNSIGNED NOT NULL,

    description VARCHAR(200) DEFAULT NULL,

    transaction_type ENUM(
        'Charge',
        'Payment',
        'Refund',
        'Adjustment',
        'Scholarship'
    ) DEFAULT 'Charge',

    amount DECIMAL(12,2) DEFAULT 0.00,

    transaction_date DATE DEFAULT NULL,

    reference_number VARCHAR(100) DEFAULT NULL,

    status ENUM(
        'Pending',
        'Posted',
        'Paid',
        'Cancelled'
    ) DEFAULT 'Posted',

    remarks TEXT DEFAULT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_account_user (user_id),

    CONSTRAINT fk_account_statement_user
        FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payments (

    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    payment_date DATE NOT NULL,

    student_name VARCHAR(150) NOT NULL,

    student_id VARCHAR(50) NOT NULL,

    payment_type VARCHAR(100) NOT NULL DEFAULT 'Other',

    amount DECIMAL(12,2) NOT NULL,

    reference_no VARCHAR(100) DEFAULT NULL UNIQUE,

    status VARCHAR(30) NOT NULL DEFAULT 'Paid',

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_payments_student_id (student_id),
    INDEX idx_payments_payment_date (payment_date),
    INDEX idx_payments_status (status)

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;

INSERT INTO payments
(
    payment_date,
    student_name,
    student_id,
    payment_type,
    amount,
    reference_no,
    status
)
VALUES
(
    DATE_SUB(CURRENT_DATE, INTERVAL 15 DAY),
    'Juan Dela Cruz',
    '2024-00001',
    'Tuition Fee',
    5000.00,
    'REF-20261001',
    'Paid'
),
(
    DATE_SUB(CURRENT_DATE, INTERVAL 17 DAY),
    'Maria Santos',
    '2024-00145',
    'Miscellaneous',
    1000.00,
    'REF-20261002',
    'Paid'
),
(
    DATE_SUB(CURRENT_DATE, INTERVAL 20 DAY),
    'Carlos Reyes',
    '2024-00217',
    'Laboratory Fee',
    2500.00,
    'REF-20261003',
    'Paid'
),
(
    DATE_SUB(CURRENT_DATE, INTERVAL 25 DAY),
    'Ana Lopez',
    '2024-00234',
    'Tuition Fee',
    5000.00,
    'REF-20261004',
    'Paid'
),
(
    DATE_SUB(CURRENT_DATE, INTERVAL 30 DAY),
    'Renz Antonio',
    '2024-00312',
    'Registration Fee',
    500.00,
    'REF-20261005',
    'Paid'
),
(
    DATE_SUB(CURRENT_DATE, INTERVAL 35 DAY),
    'Jessa Villanueva',
    '2024-00345',
    'Tuition Fee',
    2500.00,
    'REF-20261006',
    'Pending'
),
(
    DATE_SUB(CURRENT_DATE, INTERVAL 40 DAY),
    'Mark Dela Torre',
    '2024-00401',
    'Miscellaneous',
    800.00,
    'REF-20261007',
    'Paid'
),
(
    DATE_SUB(CURRENT_DATE, INTERVAL 65 DAY),
    'Juan Dela Cruz',
    '2024-00001',
    'Tuition Fee',
    5000.00,
    'REF-20260901',
    'Paid'
),
(
    DATE_SUB(CURRENT_DATE, INTERVAL 95 DAY),
    'Maria Santos',
    '2024-00145',
    'Laboratory Fee',
    2500.00,
    'REF-20260801',
    'Paid'
),
(
    DATE_SUB(CURRENT_DATE, INTERVAL 125 DAY),
    'Pedro Reyes',
    '2024-00512',
    'Tuition Fee',
    5000.00,
    'REF-20260701',
    'Paid'
),
(
    DATE_SUB(CURRENT_DATE, INTERVAL 155 DAY),
    'Ana Lopez',
    '2024-00234',
    'Registration Fee',
    500.00,
    'REF-20260601',
    'Failed'
),
(
    DATE_SUB(CURRENT_DATE, INTERVAL 175 DAY),
    'Carlos Reyes',
    '2024-00217',
    'Miscellaneous',
    1200.00,
    'REF-20260501',
    'Paid'
);


-- ============================================================
-- 13. SCHOLARSHIPS
-- ============================================================

CREATE TABLE scholarships (

    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    name VARCHAR(150) NOT NULL,

    description TEXT DEFAULT NULL,

    provider VARCHAR(150) DEFAULT NULL,

    amount DECIMAL(12,2) DEFAULT NULL,

    deadline DATE DEFAULT NULL,

    requirements TEXT DEFAULT NULL,

    status ENUM(
        'Open',
        'Closed',
        'Upcoming'
    ) DEFAULT 'Open',

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 14. STUDENT SCHOLARSHIPS
-- ============================================================

CREATE TABLE student_scholarships (

    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    user_id INT UNSIGNED NOT NULL,

    scholarship_id INT UNSIGNED NOT NULL,

    application_date DATE DEFAULT NULL,

    approval_date DATE DEFAULT NULL,

    status ENUM(
        'Pending',
        'Approved',
        'Rejected',
        'Active',
        'Completed'
    ) DEFAULT 'Pending',

    amount_awarded DECIMAL(12,2) DEFAULT NULL,

    remarks TEXT DEFAULT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_student_scholarship_user
        FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT fk_student_scholarship
        FOREIGN KEY (scholarship_id)
        REFERENCES scholarships(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 15. ANNOUNCEMENTS
-- ============================================================

CREATE TABLE announcements (

    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    title VARCHAR(200) NOT NULL,

    body TEXT NOT NULL,

    category VARCHAR(100) DEFAULT 'General',

    priority ENUM(
        'Normal',
        'Important',
        'Urgent'
    ) DEFAULT 'Normal',

    published_by VARCHAR(150) DEFAULT NULL,

    publish_date DATE DEFAULT NULL,

    expiry_date DATE DEFAULT NULL,

    status ENUM(
        'Draft',
        'Published',
        'Archived'
    ) DEFAULT 'Published',

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 16. NOTIFICATIONS
-- ============================================================

CREATE TABLE notifications (

    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    user_id INT UNSIGNED NOT NULL,

    title VARCHAR(200) NOT NULL,

    message TEXT NOT NULL,

    notification_type VARCHAR(50) DEFAULT 'General',

    reference_id INT UNSIGNED DEFAULT NULL,

    is_read TINYINT(1) DEFAULT 0,

    notification_date DATETIME DEFAULT CURRENT_TIMESTAMP,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_notification_user (user_id),
    INDEX idx_notification_read (is_read),

    CONSTRAINT fk_notification_user
        FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 17. STUDENT DOCUMENTS
-- ============================================================

CREATE TABLE student_documents (

    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    user_id INT UNSIGNED NOT NULL,

    document_type VARCHAR(100) NOT NULL,

    document_name VARCHAR(200) DEFAULT NULL,

    file_path VARCHAR(500) DEFAULT NULL,

    original_file_name VARCHAR(255) DEFAULT NULL,

    file_type VARCHAR(100) DEFAULT NULL,

    file_size INT UNSIGNED DEFAULT NULL,

    status ENUM(
        'Pending',
        'Submitted',
        'Verified',
        'Rejected',
        'Archived'
    ) DEFAULT 'Pending',

    remarks TEXT DEFAULT NULL,

    uploaded_at DATETIME DEFAULT CURRENT_TIMESTAMP,

    verified_by INT UNSIGNED DEFAULT NULL,

    verified_at DATETIME DEFAULT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_document_user (user_id),
    INDEX idx_document_type (document_type),
    INDEX idx_document_status (status),

    CONSTRAINT fk_document_user
        FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT fk_document_verifier
        FOREIGN KEY (verified_by)
        REFERENCES users(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- ============================================================
-- CRAD RESEARCH DEFENSE SCHEDULING SYSTEM
-- ============================================================
-- ============================================================


-- ============================================================
-- 18. DEFENSE PANELS
-- ============================================================

CREATE TABLE defense_panels (

    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    panel_name VARCHAR(150) NOT NULL,

    chairperson VARCHAR(150) NOT NULL,

    department VARCHAR(150) DEFAULT NULL,

    description TEXT DEFAULT NULL,

    status ENUM(
        'Active',
        'Inactive'
    ) DEFAULT 'Active',

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_panel_name (panel_name),
    INDEX idx_panel_status (status)

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 19. DEFENSE SCHEDULES
-- ============================================================

CREATE TABLE defense_schedules (

    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    -- Student / Researcher
    user_id INT UNSIGNED DEFAULT NULL,

    -- Academic term
    academic_term_id INT UNSIGNED DEFAULT NULL,

    -- Assigned panel
    panel_id INT UNSIGNED DEFAULT NULL,

    -- Compatibility panel text used by the scheduling/calendar PHP page
    panel TEXT DEFAULT NULL,

    -- Research information
    research_title VARCHAR(500) NOT NULL,

    researcher_name VARCHAR(200) NOT NULL,

    -- Compatibility fields used by the scheduling/calendar PHP page
    -- research_title/researcher_name remain available for the richer CRAD module.
    research_proposal VARCHAR(500) DEFAULT NULL,

    researcher VARCHAR(200) DEFAULT NULL,

    course VARCHAR(150) DEFAULT NULL,

    year_level VARCHAR(50) DEFAULT NULL,

    section_name VARCHAR(100) DEFAULT NULL,

    -- Defense type
    defense_type ENUM(
        'Proposal',
        'Final',
        'Proposal Defense',
        'Final Defense'
    ) NOT NULL DEFAULT 'Proposal',

    -- Schedule
    defense_date DATE NOT NULL,

    start_time TIME NOT NULL,

    end_time TIME NOT NULL,

    defense_room VARCHAR(150) NOT NULL,

    -- Online defense
    meeting_link VARCHAR(500) DEFAULT NULL,

    -- Description
    defense_description TEXT DEFAULT NULL,

    remarks TEXT DEFAULT NULL,

    -- Status
    status ENUM(
        'Pending',
        'Scheduled',
        'Confirmed',
        'Completed',
        'Cancelled',
        'Rescheduled'
    ) NOT NULL DEFAULT 'Pending',

    -- Uploaded defense document
    defense_document VARCHAR(500) DEFAULT NULL,

    defense_document_name VARCHAR(255) DEFAULT NULL,

    defense_document_type VARCHAR(100) DEFAULT NULL,

    defense_document_size INT UNSIGNED DEFAULT NULL,

    document_uploaded_at DATETIME DEFAULT NULL,

    -- Scheduler
    scheduled_by INT UNSIGNED DEFAULT NULL,

    scheduled_at DATETIME DEFAULT CURRENT_TIMESTAMP,

    -- Confirmation
    confirmed_at DATETIME DEFAULT NULL,

    -- Completion
    completed_at DATETIME DEFAULT NULL,

    -- Cancellation
    cancelled_at DATETIME DEFAULT NULL,

    cancellation_reason TEXT DEFAULT NULL,

    -- Rescheduling
    previous_defense_date DATE DEFAULT NULL,

    previous_start_time TIME DEFAULT NULL,

    previous_end_time TIME DEFAULT NULL,

    reschedule_reason TEXT DEFAULT NULL,

    -- Reminder
    reminder_sent TINYINT(1) NOT NULL DEFAULT 0,

    reminder_date DATETIME DEFAULT NULL,

    -- Audit
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    -- Indexes
    INDEX idx_defense_user (user_id),

    INDEX idx_defense_term (academic_term_id),

    INDEX idx_defense_panel (panel_id),

    INDEX idx_defense_date (defense_date),

    INDEX idx_defense_datetime (
        defense_date,
        start_time,
        end_time
    ),

    INDEX idx_defense_type (defense_type),

    INDEX idx_defense_status (status),

    INDEX idx_defense_room (defense_room),

    INDEX idx_defense_researcher (researcher_name),

    INDEX idx_defense_researcher_compat (researcher),

    INDEX idx_defense_research_proposal (research_proposal),

    INDEX idx_defense_reminder (
        reminder_date,
        reminder_sent
    ),

    CONSTRAINT chk_defense_time
        CHECK (end_time > start_time),

    -- Foreign keys
    CONSTRAINT fk_defense_user
        FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,

    CONSTRAINT fk_defense_term
        FOREIGN KEY (academic_term_id)
        REFERENCES academic_terms(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,

    CONSTRAINT fk_defense_panel
        FOREIGN KEY (panel_id)
        REFERENCES defense_panels(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,

    CONSTRAINT fk_defense_scheduler
        FOREIGN KEY (scheduled_by)
        REFERENCES users(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 20. DEFENSE PANELISTS
-- ============================================================

CREATE TABLE defense_panelists (

    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    defense_id INT UNSIGNED NOT NULL,

    panelist_name VARCHAR(150) NOT NULL,

    panelist_role ENUM(
        'Panel Chair',
        'Panel Member',
        'Adviser',
        'External Panelist'
    ) DEFAULT 'Panel Member',

    email VARCHAR(150) DEFAULT NULL,

    contact_number VARCHAR(30) DEFAULT NULL,

    availability_status ENUM(
        'Available',
        'Busy',
        'Checking',
        'Confirmed',
        'Declined'
    ) DEFAULT 'Checking',

    response_date DATETIME DEFAULT NULL,

    remarks TEXT DEFAULT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_panelist_defense (defense_id),

    INDEX idx_panelist_status (
        availability_status
    ),

    INDEX idx_panelist_name (
        panelist_name
    ),

    CONSTRAINT fk_panelist_defense
        FOREIGN KEY (defense_id)
        REFERENCES defense_schedules(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 21. DEFENSE NOTIFICATIONS
-- ============================================================

CREATE TABLE defense_notifications (

    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    defense_id INT UNSIGNED NOT NULL,

    user_id INT UNSIGNED DEFAULT NULL,

    notification_type ENUM(
        'Schedule Created',
        'Schedule Updated',
        'Confirmed',
        'Rescheduled',
        'Cancelled',
        'Reminder',
        'Panel Confirmation',
        'Document Uploaded',
        'Defense Completed'
    ) NOT NULL,

    title VARCHAR(255) NOT NULL,

    message TEXT NOT NULL,

    notification_date DATETIME DEFAULT CURRENT_TIMESTAMP,

    is_read TINYINT(1) DEFAULT 0,

    sent_at DATETIME DEFAULT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_defense_notification_defense (
        defense_id
    ),

    INDEX idx_defense_notification_user (
        user_id
    ),

    INDEX idx_defense_notification_read (
        is_read
    ),

    INDEX idx_defense_notification_date (
        notification_date
    ),

    CONSTRAINT fk_defense_notification_defense
        FOREIGN KEY (defense_id)
        REFERENCES defense_schedules(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT fk_defense_notification_user
        FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- SAMPLE USERS
-- ============================================================

INSERT INTO users
(
    username,
    password,
    full_name,
    email,
    course,
    admission_type,
    student_id,
    year_level,
    avatar_initials,
    role,
    status
)
VALUES

(
    's2212364',
    '$2y$10$QAXKWxeugXGv3yXSSj1IRufodFTrNEljbPyreYAAlQc663SF3Iexi',
    'CRAD Student',
    NULL,
    NULL,
    NULL,
    NULL,
    NULL,
    'CS',
    'Student',
    'Active'
),

(
    'student',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC2XbG1y0Qm3wQj7W',
    'Juan Dela Cruz',
    'student@example.com',
    'Bachelor of Science in Information Technology',
    'Regular',
    '2024-00001',
    '4th Year',
    'JD',
    'Student',
    'Active'
),

(
    'admin',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC2XbG1y0Qm3wQj7W',
    'CRAD Admin',
    'crad@example.com',
    NULL,
    NULL,
    'CRAD-ADMIN',
    NULL,
    'CA',
    'Super Admin',
    'Active'
),

(
    'panelist1',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC2XbG1y0Qm3wQj7W',
    'Dr. Maria Santos',
    'maria.santos@example.com',
    NULL,
    NULL,
    NULL,
    NULL,
    'MS',
    'Panelist',
    'Active'
),

(
    'panelist2',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC2XbG1y0Qm3wQj7W',
    'Prof. Carlo Ramirez',
    'carlo.ramirez@example.com',
    NULL,
    NULL,
    NULL,
    NULL,
    'CR',
    'Panelist',
    'Active'
),

(
    'panelist3',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC2XbG1y0Qm3wQj7W',
    'Dr. Ana Reyes',
    'ana.reyes@example.com',
    NULL,
    NULL,
    NULL,
    NULL,
    'AR',
    'Panelist',
    'Active'
),

(
    'sample_anna',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC2XbG1y0Qm3wQj7W',
    'Anna Reyes',
    'anna.reyes@example.com',
    'Bachelor of Science in Information Technology',
    'Regular',
    NULL,
    '4th Year',
    'AR',
    'Student',
    'Active'
),

(
    'sample_john',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC2XbG1y0Qm3wQj7W',
    'John Villanueva',
    'john.villanueva@example.com',
    'Bachelor of Science in Information Technology',
    'Regular',
    NULL,
    '4th Year',
    'JV',
    'Student',
    'Active'
),

(
    'sample_kyle',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC2XbG1y0Qm3wQj7W',
    'Kyle Tan',
    'kyle.tan@example.com',
    'Bachelor of Science in Information Systems',
    'Regular',
    NULL,
    '4th Year',
    'KT',
    'Student',
    'Active'
),

(
    'sample_patricia',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC2XbG1y0Qm3wQj7W',
    'Patricia Gomez',
    'patricia.gomez@example.com',
    'Bachelor of Science in Computer Science',
    'Regular',
    NULL,
    '4th Year',
    'PG',
    'Student',
    'Active'
);


-- ============================================================
-- SAMPLE STUDENT PROFILE
-- ============================================================

INSERT INTO student_profiles
(
    user_id,
    student_id,
    first_name,
    middle_name,
    last_name,
    suffix,
    date_of_birth,
    place_of_birth,
    sex,
    civil_status,
    nationality,
    student_type,
    student_status,
    mobile_number,
    email,
    current_address,
    permanent_address,
    city_municipality,
    province,
    academic_program,
    year_level,
    section_name
)
SELECT
    id,
    '2024-00001',
    'Juan',
    'Santos',
    'Dela Cruz',
    '',
    '2003-05-15',
    'Manila',
    'Male',
    'Single',
    'Filipino',
    'Regular',
    'Active',
    '09171234567',
    'student@example.com',
    'Manila, Philippines',
    'Manila, Philippines',
    'Manila',
    'Metro Manila',
    'Bachelor of Science in Information Technology',
    '4th Year',
    'BSIT-4A'
FROM users
WHERE username = 'student'
LIMIT 1;


-- ============================================================
-- ADVISERS
-- ============================================================

INSERT INTO advisers
(
    user_id,
    name,
    faculty_code,
    first_name,
    last_name,
    email,
    contact_number,
    department,
    position,
    section_name,
    academic_program,
    expertise,
    specialization,
    years_experience,
    employment_type,
    hire_date,
    status
)
SELECT
    u.id,
    'Dr. Maria Santos',
    'FAC-001',
    'Maria',
    'Santos',
    'maria.santos@example.com',
    '09170000001',
    'Information Technology',
    'Research Adviser',
    'BSIT-4A',
    'Bachelor of Science in Information Technology',
    'Information systems, artificial intelligence, mobile applications',
    'Information Systems and Research',
    12,
    'Full-time',
    NULL,
    'Active'
FROM users u
WHERE u.username = 'panelist1'
LIMIT 1;

INSERT INTO advisers
(
    user_id,
    name,
    faculty_code,
    first_name,
    last_name,
    email,
    department,
    position,
    academic_program,
    expertise,
    specialization,
    years_experience,
    employment_type,
    status
)
SELECT
    u.id,
    'Prof. Carlo Ramirez',
    'FAC-002',
    'Carlo',
    'Ramirez',
    'carlo.ramirez@example.com',
    'Information Technology',
    'Research Panelist',
    'Bachelor of Science in Information Technology',
    'Library systems, database design, web development',
    'Database Systems',
    15,
    'Full-time',
    'Active'
FROM users u
WHERE u.username = 'panelist2'
LIMIT 1;

INSERT INTO advisers
(
    user_id,
    name,
    faculty_code,
    first_name,
    last_name,
    email,
    department,
    position,
    academic_program,
    expertise,
    specialization,
    years_experience,
    employment_type,
    status
)
SELECT
    u.id,
    'Dr. Ana Reyes',
    'FAC-003',
    'Ana',
    'Reyes',
    'ana.reyes@example.com',
    'Computer Science',
    'Research Adviser',
    'Bachelor of Science in Computer Science',
    'Artificial intelligence, student support, machine learning',
    'Artificial Intelligence',
    10,
    'Full-time',
    'Active'
FROM users u
WHERE u.username = 'panelist3'
LIMIT 1;

INSERT INTO advisers
(
    name,
    faculty_code,
    first_name,
    last_name,
    email,
    department,
    position,
    academic_program,
    expertise,
    specialization,
    years_experience,
    employment_type,
    status
)
VALUES
(
    'Dr. John Villanueva',
    'FAC-004',
    'John',
    'Villanueva',
    'john.villanueva@example.test',
    'Information Technology',
    'Research Panelist',
    'Bachelor of Science in Information Technology',
    'E-commerce, business systems, user experience',
    'Information Systems',
    8,
    'Full-time',
    'Active'
);

INSERT INTO advisers
(
    name,
    faculty_code,
    first_name,
    last_name,
    email,
    department,
    position,
    academic_program,
    expertise,
    specialization,
    years_experience,
    employment_type,
    status
)
VALUES
(
    'Dr. Lena Cruz',
    'FAC-005',
    'Lena',
    'Cruz',
    'lena.cruz@example.test',
    'Computer Science',
    'Research Adviser',
    'Bachelor of Science in Computer Science',
    'Cybersecurity, network security, phishing detection, secure web applications',
    'Cybersecurity',
    9,
    'Full-time',
    'Active'
),
(
    'Prof. Rafael Mendoza',
    'FAC-006',
    'Rafael',
    'Mendoza',
    'rafael.mendoza@example.test',
    'Information Technology',
    'Research Adviser',
    'Bachelor of Science in Information Technology',
    'Data analytics, predictive modeling, machine learning, statistics',
    'Data Analytics',
    11,
    'Full-time',
    'Active'
);

INSERT INTO research_proposal_submissions
(
    user_id,
    project_title,
    principal_investigator,
    category,
    research_team,
    abstract,
    original_filename,
    stored_filename,
    status
)
SELECT
    u.id,
    sample.project_title,
    sample.principal_investigator,
    sample.category,
    sample.research_team,
    sample.abstract,
    sample.original_filename,
    sample.stored_filename,
    sample.status
FROM (
    SELECT
        'student' AS username,
        'Mobile Application for Campus Event Management System' AS project_title,
        'Juan Dela Cruz' AS principal_investigator,
        'Information Technology' AS category,
        'Juan Dela Cruz, Maria Santos, Kyle Tan, Lorraine Pobre' AS research_team,
        'A mobile-first platform for coordinating campus events, registration, announcements, and attendance.' AS abstract,
        'campus-event-management-proposal.pdf' AS original_filename,
        'a1000000000000000000000000000001.pdf' AS stored_filename,
        'Submitted' AS status
    UNION ALL
    SELECT
        'sample_anna',
        'IoT-Based Smart Attendance System',
        'Anna Reyes',
        'Internet of Things',
        'Anna Reyes, Mark Dizon, Rhea Garcia',
        'An IoT-enabled attendance system that records classroom attendance and provides reports for instructors.',
        'iot-smart-attendance-proposal.pdf',
        'a1000000000000000000000000000002.pdf',
        'Submitted'
    UNION ALL
    SELECT
        'sample_john',
        'E-Commerce Website for Local Products',
        'John Villanueva',
        'Information Systems',
        'John Villanueva, Rhea Garcia, Kyle Tan',
        'A secure online marketplace that helps local producers publish products and manage customer orders.',
        'local-products-ecommerce-proposal.pdf',
        'a1000000000000000000000000000003.pdf',
        'In Review'
    UNION ALL
    SELECT
        'sample_kyle',
        'Library Management System with QR Tracking',
        'Kyle Tan',
        'Information Systems',
        'Kyle Tan, Lorraine Pobre',
        'A library circulation system using QR codes to simplify catalog lookup, borrowing, and return monitoring.',
        'library-qr-tracking-proposal.pdf',
        'a1000000000000000000000000000004.pdf',
        'Approved'
    UNION ALL
    SELECT
        'sample_patricia',
        'AI-Powered Chatbot for Student Support',
        'Patricia Gomez',
        'Artificial Intelligence',
        'Patricia Gomez, Miguel Lim, Juan Dela Cruz',
        'A conversational student-support assistant that answers common academic service questions.',
        'student-support-chatbot-proposal.pdf',
        'a1000000000000000000000000000005.pdf',
        'Approved'
    UNION ALL
    SELECT
        'sample_anna',
        'Smart Farming Soil Monitoring Dashboard',
        'Anna Reyes',
        'Internet of Things',
        'Anna Reyes, Mark Dizon, Sofia Ramos',
        'A sensor-based dashboard that tracks soil moisture and environmental conditions to support data-informed crop irrigation.',
        'smart-farming-soil-monitoring-proposal.pdf',
        'a1000000000000000000000000000006.pdf',
        'Submitted'
    UNION ALL
    SELECT
        'sample_john',
        'Cybersecurity Awareness and Phishing Simulation Portal',
        'John Villanueva',
        'Cybersecurity',
        'John Villanueva, Rhea Garcia, Miguel Lim',
        'A learning portal that teaches safe online practices through guided lessons and controlled phishing-awareness simulations.',
        'cybersecurity-awareness-portal-proposal.pdf',
        'a1000000000000000000000000000007.pdf',
        'In Review'
    UNION ALL
    SELECT
        'sample_kyle',
        'Predictive Analytics for Student Enrollment',
        'Kyle Tan',
        'Data Analytics',
        'Kyle Tan, Lorraine Pobre, Patricia Gomez',
        'A predictive analytics tool that studies historical enrollment patterns to help academic offices plan course offerings.',
        'student-enrollment-analytics-proposal.pdf',
        'a1000000000000000000000000000008.pdf',
        'Approved'
    UNION ALL
    SELECT
        'sample_patricia',
        'Accessible Learning Resource Recommendation Portal',
        'Patricia Gomez',
        'Education Technology',
        'Patricia Gomez, Miguel Lim, Anna Reyes',
        'A web portal that recommends accessible learning resources based on course needs and learner preferences.',
        'accessible-learning-resources-proposal.pdf',
        'a1000000000000000000000000000009.pdf',
        'Rejected'
) AS sample
INNER JOIN users u ON u.username = sample.username;

INSERT INTO research_proposal_advisers
(
    proposal_id,
    adviser_id
)
SELECT p.id, a.id
FROM research_proposal_submissions p
INNER JOIN advisers a ON a.name = 'Dr. Maria Santos'
WHERE p.project_title = 'E-Commerce Website for Local Products';

INSERT INTO research_proposal_advisers
(
    proposal_id,
    adviser_id
)
SELECT p.id, a.id
FROM research_proposal_submissions p
INNER JOIN advisers a ON a.name = 'Prof. Carlo Ramirez'
WHERE p.project_title = 'Library Management System with QR Tracking';

INSERT INTO research_proposal_advisers
(
    proposal_id,
    adviser_id
)
SELECT p.id, a.id
FROM research_proposal_submissions p
INNER JOIN advisers a ON a.name = 'Dr. Ana Reyes'
WHERE p.project_title = 'AI-Powered Chatbot for Student Support';

INSERT INTO research_proposal_advisers
(
    proposal_id,
    adviser_id
)
SELECT p.id, a.id
FROM research_proposal_submissions p
INNER JOIN advisers a ON a.name = 'Dr. Lena Cruz'
WHERE p.project_title = 'Cybersecurity Awareness and Phishing Simulation Portal';

INSERT INTO research_proposal_advisers
(
    proposal_id,
    adviser_id
)
SELECT p.id, a.id
FROM research_proposal_submissions p
INNER JOIN advisers a ON a.name = 'Prof. Rafael Mendoza'
WHERE p.project_title = 'Predictive Analytics for Student Enrollment';

INSERT INTO research_proposal_panelists (proposal_id, adviser_id)
SELECT p.id, a.id
FROM research_proposal_submissions p
INNER JOIN advisers a
    ON a.name IN ('Dr. Maria Santos', 'Dr. Ana Reyes', 'Dr. John Villanueva')
WHERE p.project_title = 'Library Management System with QR Tracking';

INSERT INTO research_proposal_panelists (proposal_id, adviser_id)
SELECT p.id, a.id
FROM research_proposal_submissions p
INNER JOIN advisers a
    ON a.name IN ('Prof. Carlo Ramirez', 'Dr. Maria Santos', 'Dr. John Villanueva')
WHERE p.project_title = 'AI-Powered Chatbot for Student Support';

INSERT INTO research_proposal_panelists (proposal_id, adviser_id)
SELECT p.id, a.id
FROM research_proposal_submissions p
INNER JOIN advisers a
    ON a.name IN ('Dr. Maria Santos', 'Prof. Carlo Ramirez')
WHERE p.project_title = 'Cybersecurity Awareness and Phishing Simulation Portal';

INSERT INTO research_proposal_panelists (proposal_id, adviser_id)
SELECT p.id, a.id
FROM research_proposal_submissions p
INNER JOIN advisers a
    ON a.name IN ('Dr. Ana Reyes', 'Dr. John Villanueva')
WHERE p.project_title = 'Predictive Analytics for Student Enrollment';


-- ============================================================
-- ACADEMIC TERMS
-- ============================================================

INSERT INTO academic_terms
(
    academic_year,
    semester,
    start_date,
    end_date,
    status
)
VALUES

(
    '2025-2026',
    'First Semester',
    '2025-08-01',
    '2025-12-20',
    'Completed'
),

(
    '2025-2026',
    'Second Semester',
    '2026-01-05',
    '2026-05-30',
    'Completed'
),

(
    '2026-2027',
    'First Semester',
    '2026-08-01',
    '2026-12-20',
    'Active'
),

(
    '2026-2027',
    'Second Semester',
    '2027-01-05',
    '2027-05-30',
    'Upcoming'
);


-- ============================================================
-- SUBJECTS
-- ============================================================

INSERT INTO subjects
(
    code,
    name,
    description,
    units,
    lecture_hours,
    laboratory_hours,
    instructor,
    department,
    year_level,
    semester,
    status
)
VALUES

(
    'IT401',
    'Web Security',
    'Fundamentals of web application security and secure development.',
    3,
    2,
    2,
    'Faculty Instructor',
    'Information Technology',
    '4th Year',
    'First Semester',
    'Active'
),

(
    'IT402',
    'System Administration and Maintenance',
    'System administration, maintenance, monitoring, and troubleshooting.',
    3,
    2,
    2,
    'Faculty Instructor',
    'Information Technology',
    '4th Year',
    'First Semester',
    'Active'
),

(
    'IAS402',
    'Information Assurance and Security 2',
    'Advanced concepts in information assurance and security.',
    3,
    3,
    0,
    'Faculty Instructor',
    'Information Technology',
    '4th Year',
    'First Semester',
    'Active'
),

(
    'BPM401',
    'Business Process Management in IT',
    'Business process analysis and management using information technology.',
    3,
    3,
    0,
    'Faculty Instructor',
    'Information Technology',
    '4th Year',
    'First Semester',
    'Active'
),

(
    'TE401',
    'Technopreneurship',
    'Technology entrepreneurship and business development.',
    3,
    3,
    0,
    'Faculty Instructor',
    'Information Technology',
    '4th Year',
    'First Semester',
    'Active'
),

(
    'SPI401',
    'Social and Professional Issues',
    'Social, ethical, legal, and professional issues in computing.',
    3,
    3,
    0,
    'Faculty Instructor',
    'Information Technology',
    '4th Year',
    'First Semester',
    'Active'
),

(
    'IT101',
    'Web Development',
    'Introduction to modern web development and application design.',
    3,
    2,
    2,
    'Juan Dela Cruz',
    'IT',
    '1st Year',
    'First Semester',
    'Active'
),

(
    'IT102',
    'Database Systems',
    'Relational database design, SQL, and database application development.',
    3,
    2,
    2,
    'Juan Dela Cruz',
    'IT',
    '1st Year',
    'First Semester',
    'Active'
);

INSERT INTO class_schedules
(
    subject_id,
    academic_term_id,
    instructor,
    room,
    day,
    start_time,
    end_time,
    section_name,
    status
)
SELECT
    s.id,
    t.id,
    'Juan Dela Cruz',
    schedule.room,
    schedule.day,
    schedule.start_time,
    schedule.end_time,
    schedule.section_name,
    'Active'
FROM (
    SELECT 'IT101' AS subject_code, 'IT-101' AS room, 'MWF' AS day,
        '08:00:00' AS start_time, '10:00:00' AS end_time, 'IT-1A' AS section_name
    UNION ALL
    SELECT 'IT102', 'IT-102', 'TTh', '13:00:00', '15:00:00', 'IT-1B'
) AS schedule
INNER JOIN subjects s ON s.code = schedule.subject_code
INNER JOIN academic_terms t
    ON t.academic_year = '2026-2027'
    AND t.semester = 'First Semester';


-- ============================================================
-- ANNOUNCEMENTS
-- ============================================================

INSERT INTO announcements
(
    title,
    body,
    category,
    priority,
    published_by,
    publish_date,
    status
)
VALUES

(
    'Welcome to the Student Management System',
    'Welcome to your student portal. Check this page regularly for important announcements.',
    'General',
    'Normal',
    'CRAD Administrator',
    CURRENT_DATE,
    'Published'
),

(
    'Research Defense Scheduling',
    'Students may now view their research defense schedule, assigned panel, date, time, and room through the CRAD Research Defense Scheduling System.',
    'Research',
    'Important',
    'CRAD Administrator',
    CURRENT_DATE,
    'Published'
),

(
    'Defense Documents',
    'Students are required to upload their required research defense documents before the scheduled defense date.',
    'Research',
    'Important',
    'CRAD Administrator',
    CURRENT_DATE,
    'Published'
);


-- ============================================================
-- SCHOLARSHIPS
-- ============================================================

INSERT INTO scholarships
(
    name,
    description,
    provider,
    amount,
    deadline,
    requirements,
    status
)
VALUES

(
    'Academic Excellence Scholarship',
    'Scholarship for qualified students with excellent academic performance.',
    'CRAD Scholarship Office',
    15000.00,
    '2026-10-30',
    'Must maintain the required academic standing.',
    'Open'
),

(
    'Student Assistance Scholarship',
    'Financial assistance program for qualified students.',
    'Student Affairs Office',
    10000.00,
    '2026-11-15',
    'Submit the required supporting documents.',
    'Open'
);


-- ============================================================
-- SAMPLE ENROLLMENT
-- ============================================================

INSERT INTO enrollments
(
    user_id,
    academic_term_id,
    academic_year,
    semester,
    year_level,
    section_name,
    status,
    enrolled_at
)
SELECT
    u.id,
    t.id,
    t.academic_year,
    t.semester,
    '4th Year',
    'BSIT-4A',
    'Enrolled',
    CURRENT_DATE
FROM users u
JOIN academic_terms t
    ON t.academic_year = '2026-2027'
    AND t.semester = 'First Semester'
WHERE u.username = 'student'
LIMIT 1;


-- ============================================================
-- ACCOUNT STATEMENTS
-- ============================================================

INSERT INTO account_statements
(
    user_id,
    description,
    transaction_type,
    amount,
    transaction_date,
    reference_number,
    status
)
SELECT
    id,
    'Tuition and Miscellaneous Fees',
    'Charge',
    25000.00,
    CURRENT_DATE,
    'CHG-2026-001',
    'Posted'
FROM users
WHERE username = 'student'
LIMIT 1;


INSERT INTO account_statements
(
    user_id,
    description,
    transaction_type,
    amount,
    transaction_date,
    reference_number,
    status
)
SELECT
    id,
    'Enrollment Payment',
    'Payment',
    10000.00,
    CURRENT_DATE,
    'PAY-2026-001',
    'Posted'
FROM users
WHERE username = 'student'
LIMIT 1;


-- ============================================================
-- DEFENSE PANELS
-- ============================================================

INSERT INTO defense_panels
(
    panel_name,
    chairperson,
    department,
    description,
    status
)
VALUES

(
    'Panel A',
    'Dr. Maria Santos',
    'Information Technology',
    'Research defense panel for Information Technology students.',
    'Active'
),

(
    'Panel B',
    'Prof. Carlo Ramirez',
    'Information Technology',
    'Research defense panel specializing in software and systems.',
    'Active'
),

(
    'Panel C',
    'Dr. Ana Reyes',
    'Information Technology',
    'Research defense panel specializing in AI and emerging technologies.',
    'Active'
);


-- ============================================================
-- SAMPLE DEFENSE SCHEDULES
-- ============================================================

INSERT INTO defense_schedules
(
    user_id,
    academic_term_id,
    panel_id,
    research_title,
    researcher_name,
    course,
    year_level,
    section_name,
    defense_type,
    defense_date,
    start_time,
    end_time,
    defense_room,
    meeting_link,
    defense_description,
    remarks,
    status,
    scheduled_by,
    scheduled_at
)
VALUES

(
    1,
    3,
    1,
    'Smart Campus Attendance System',
    'Juan Dela Cruz',
    'Bachelor of Science in Information Technology',
    '4th Year',
    'BSIT-4A',
    'Proposal',
    '2026-09-15',
    '09:00:00',
    '10:00:00',
    'Research Room 101',
    NULL,
    'Proposal defense for the Smart Campus Attendance System.',
    'Bring three printed copies of the proposal.',
    'Confirmed',
    2,
    NOW()
),

(
    NULL,
    3,
    2,
    'AI-Based Student Support System',
    'Patricia Gomez',
    'Bachelor of Science in Computer Science',
    '4th Year',
    'BSCS-4A',
    'Final',
    '2026-09-18',
    '13:00:00',
    '14:30:00',
    'AVR 1',
    NULL,
    'Final defense for the AI-Based Student Support System.',
    'Final manuscript required.',
    'Scheduled',
    2,
    NOW()
),

(
    NULL,
    3,
    3,
    'Online Research Document Management System',
    'Mark Villanueva',
    'Bachelor of Science in Information Technology',
    '4th Year',
    'BSIT-4B',
    'Proposal',
    '2026-09-22',
    '10:00:00',
    '11:00:00',
    'Research Room 102',
    NULL,
    'Proposal defense for a research document management platform.',
    NULL,
    'Pending',
    2,
    NOW()
),

(
    NULL,
    3,
    1,
    'Smart Learning Analytics Platform',
    'Angela Cruz',
    'Bachelor of Science in Information Technology',
    '4th Year',
    'BSIT-4A',
    'Final',
    '2026-09-25',
    '14:00:00',
    '15:30:00',
    'Research Room 101',
    NULL,
    'Final defense for the Smart Learning Analytics Platform.',
    NULL,
    'Scheduled',
    2,
    NOW()
);

-- Keep compatibility fields synchronized for the sample records.
UPDATE defense_schedules
SET
    research_proposal = research_title,
    researcher = researcher_name;

INSERT INTO defense_schedules
(
    user_id,
    research_title,
    researcher_name,
    course,
    year_level,
    section_name,
    defense_type,
    defense_date,
    start_time,
    end_time,
    defense_room,
    defense_description,
    status
)
SELECT
    u.id,
    sample.research_title,
    sample.researcher_name,
    sample.course,
    sample.year_level,
    sample.section_name,
    sample.defense_type,
    sample.defense_date,
    sample.start_time,
    sample.end_time,
    sample.defense_room,
    sample.defense_description,
    sample.status
FROM users u
CROSS JOIN (
    SELECT
        'Library Management System with QR Tracking' AS research_title,
        'Kyle Tan' AS researcher_name,
        'Bachelor of Science in Information Technology' AS course,
        '4th Year' AS year_level,
        'BSIT-4A' AS section_name,
        'Proposal' AS defense_type,
        DATE_ADD(CURRENT_DATE, INTERVAL 15 DAY) AS defense_date,
        '09:00:00' AS start_time,
        '10:00:00' AS end_time,
        'Research Room 102' AS defense_room,
        'Scheduled sample proposal defense.' AS defense_description,
        'Scheduled' AS status
    UNION ALL
    SELECT
        'AI-Powered Chatbot for Student Support',
        'Patricia Gomez',
        'Bachelor of Science in Computer Science',
        '4th Year',
        'BSCS-4A',
        'Final',
        DATE_SUB(CURRENT_DATE, INTERVAL 10 DAY),
        '13:00:00',
        '14:30:00',
        'Research Room 101',
        'Completed sample final defense.',
        'Completed'
) AS sample
WHERE u.username = 'student';

-- ============================================================
-- DEFENSE PANELISTS
-- ============================================================

INSERT INTO defense_panelists
(
    defense_id,
    panelist_name,
    panelist_role,
    email,
    contact_number,
    availability_status,
    response_date,
    remarks
)
VALUES

(
    1,
    'Dr. Maria Santos',
    'Panel Chair',
    'maria.santos@example.com',
    '09170000001',
    'Confirmed',
    NOW(),
    'Confirmed for proposal defense.'
),

(
    1,
    'Prof. Carlo Ramirez',
    'Panel Member',
    'carlo.ramirez@example.com',
    '09170000002',
    'Confirmed',
    NOW(),
    'Available.'
),

(
    1,
    'Dr. Ana Reyes',
    'Panel Member',
    'ana.reyes@example.com',
    '09170000003',
    'Available',
    NULL,
    NULL
),

(
    2,
    'Prof. Carlo Ramirez',
    'Panel Chair',
    'carlo.ramirez@example.com',
    '09170000002',
    'Confirmed',
    NOW(),
    'Confirmed for final defense.'
),

(
    2,
    'Dr. Maria Santos',
    'Panel Member',
    'maria.santos@example.com',
    '09170000001',
    'Available',
    NULL,
    NULL
),

(
    2,
    'Dr. Ana Reyes',
    'Panel Member',
    'ana.reyes@example.com',
    '09170000003',
    'Checking',
    NULL,
    'Waiting for confirmation.'
),

(
    3,
    'Dr. Ana Reyes',
    'Panel Chair',
    'ana.reyes@example.com',
    '09170000003',
    'Checking',
    NULL,
    NULL
),

(
    3,
    'Dr. Maria Santos',
    'Panel Member',
    'maria.santos@example.com',
    '09170000001',
    'Available',
    NULL,
    NULL
),

(
    3,
    'Prof. Carlo Ramirez',
    'Panel Member',
    'carlo.ramirez@example.com',
    '09170000002',
    'Busy',
    NULL,
    'Has another activity at this time.'
),

(
    4,
    'Dr. Maria Santos',
    'Panel Chair',
    'maria.santos@example.com',
    '09170000001',
    'Available',
    NULL,
    NULL
),

(
    4,
    'Prof. Carlo Ramirez',
    'Panel Member',
    'carlo.ramirez@example.com',
    '09170000002',
    'Available',
    NULL,
    NULL
),

(
    4,
    'Dr. Ana Reyes',
    'Panel Member',
    'ana.reyes@example.com',
    '09170000003',
    'Confirmed',
    NOW(),
    NULL
);

UPDATE defense_schedules d
SET panel = COALESCE(
    (SELECT GROUP_CONCAT(dp.panelist_name ORDER BY dp.id SEPARATOR ', ')
     FROM defense_panelists dp
     WHERE dp.defense_id = d.id),
    ''
);

-- ============================================================
-- DEFENSE NOTIFICATIONS
-- ============================================================

INSERT INTO defense_notifications
(
    defense_id,
    user_id,
    notification_type,
    title,
    message,
    notification_date,
    is_read,
    sent_at
)
VALUES

(
    1,
    1,
    'Schedule Created',
    'Defense Scheduled',
    'Your proposal defense has been scheduled for September 15, 2026 at 9:00 AM in Research Room 101.',
    NOW(),
    0,
    NOW()
),

(
    1,
    1,
    'Reminder',
    'Upcoming Proposal Defense',
    'Reminder: Your proposal defense is scheduled on September 15, 2026.',
    '2026-09-14 09:00:00',
    0,
    NULL
),

(
    2,
    NULL,
    'Schedule Created',
    'Final Defense Scheduled',
    'The final defense for AI-Based Student Support System is scheduled on September 18, 2026.',
    NOW(),
    0,
    NOW()
),

(
    3,
    NULL,
    'Panel Confirmation',
    'Panel Confirmation Required',
    'Please confirm your availability for the Online Research Document Management System proposal defense.',
    NOW(),
    0,
    NULL
);


-- ============================================================
-- GENERAL NOTIFICATION
-- ============================================================

INSERT INTO notifications
(
    user_id,
    title,
    message,
    notification_type,
    reference_id,
    is_read
)
VALUES
(
    1,
    'Defense Schedule',
    'Your research proposal defense has been scheduled.',
    'Defense',
    1,
    0
);


-- ============================================================
-- VIEW 1: ALL DEFENSE SCHEDULES
-- ============================================================

CREATE OR REPLACE VIEW vw_defense_schedules AS

SELECT

    d.id,

    d.user_id,

    d.academic_term_id,

    d.panel_id,

    d.research_title,

    d.researcher_name,

    d.research_proposal,

    d.researcher,

    d.panel,

    d.course,

    d.year_level,

    d.section_name,

    d.defense_type,

    d.defense_date,

    d.start_time,

    d.end_time,

    d.defense_room,

    d.meeting_link,

    d.defense_description,

    d.remarks,

    d.status,

    d.defense_document,

    d.defense_document_name,

    d.defense_document_type,

    d.defense_document_size,

    d.document_uploaded_at,

    d.scheduled_by,

    d.scheduled_at,

    d.confirmed_at,

    d.completed_at,

    d.cancelled_at,

    d.cancellation_reason,

    d.previous_defense_date,

    d.previous_start_time,

    d.previous_end_time,

    d.reschedule_reason,

    d.reminder_sent,

    d.reminder_date,

    p.panel_name,

    p.chairperson,

    p.department,

    u.student_id,

    u.email AS student_email,

    t.academic_year,

    t.semester

FROM defense_schedules d

LEFT JOIN defense_panels p
    ON p.id = d.panel_id

LEFT JOIN users u
    ON u.id = d.user_id

LEFT JOIN academic_terms t
    ON t.id = d.academic_term_id;


-- ============================================================
-- VIEW 2: DEFENSE PANELISTS
-- ============================================================

CREATE OR REPLACE VIEW vw_defense_panelists AS

SELECT

    dp.id,

    dp.defense_id,

    dp.panelist_name,

    dp.panelist_role,

    dp.email,

    dp.contact_number,

    dp.availability_status,

    dp.response_date,

    dp.remarks,

    d.research_title,

    d.researcher_name,

    d.defense_type,

    d.defense_date,

    d.start_time,

    d.end_time,

    d.defense_room,

    d.status AS defense_status

FROM defense_panelists dp

INNER JOIN defense_schedules d
    ON d.id = dp.defense_id;


-- ============================================================
-- VIEW 3: DEFENSE CALENDAR
-- ============================================================

CREATE OR REPLACE VIEW vw_defense_calendar AS

SELECT

    d.id,

    d.research_title,

    d.researcher_name,

    d.defense_type,

    d.defense_date,

    d.start_time,

    d.end_time,

    d.defense_room,

    d.status,

    d.defense_document,

    d.defense_document_name,

    p.panel_name,

    p.chairperson

FROM defense_schedules d

LEFT JOIN defense_panels p
    ON p.id = d.panel_id

WHERE d.status <> 'Cancelled';


-- ============================================================
-- VIEW 4: UPCOMING DEFENSES
-- ============================================================

CREATE OR REPLACE VIEW vw_upcoming_defenses AS

SELECT

    d.id,

    d.research_title,

    d.researcher_name,

    d.course,

    d.year_level,

    d.section_name,

    d.defense_type,

    d.defense_date,

    d.start_time,

    d.end_time,

    d.defense_room,

    d.status,

    p.panel_name,

    p.chairperson

FROM defense_schedules d

LEFT JOIN defense_panels p
    ON p.id = d.panel_id

WHERE d.defense_date >= CURDATE()

AND d.status IN (
    'Pending',
    'Scheduled',
    'Confirmed',
    'Rescheduled'
)

ORDER BY
    d.defense_date ASC,
    d.start_time ASC;


-- ============================================================
-- VIEW 5: DEFENSE STATISTICS
-- ============================================================

CREATE OR REPLACE VIEW vw_defense_statistics AS

SELECT

    (
        SELECT COUNT(*)
        FROM defense_schedules
        WHERE status IN (
            'Pending',
            'Scheduled',
            'Confirmed',
            'Rescheduled'
        )
    ) AS scheduled_defenses,

    (
        SELECT COUNT(*)
        FROM defense_schedules
        WHERE defense_date >= CURDATE()
        AND defense_date <= DATE_ADD(
            CURDATE(),
            INTERVAL 7 DAY
        )
        AND status IN (
            'Pending',
            'Scheduled',
            'Confirmed',
            'Rescheduled'
        )
    ) AS upcoming_defenses,

    (
        SELECT COUNT(*)
        FROM defense_schedules
        WHERE status = 'Completed'
    ) AS completed_defenses,

    (
        SELECT COUNT(*)
        FROM defense_schedules
        WHERE status = 'Pending'
    ) AS pending_confirmation;


-- ============================================================
-- AUDIT LOGS + DEFENSE SCHEDULING COLUMNS (CRAD v2)
-- ============================================================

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

ALTER TABLE defense_schedules
    ADD COLUMN adviser_name VARCHAR(200) DEFAULT NULL,
    ADD COLUMN semester VARCHAR(50) DEFAULT NULL,
    ADD COLUMN defense_mode VARCHAR(50) DEFAULT NULL;


-- ============================================================
-- REVISED SYSTEM SCOPE (CRADRevised.pdf) – also in sql/2026_11b_revised_scope.sql
-- Existing databases: run  php sql/upgrade.php  instead.
-- ============================================================


-- ---------------------------------------------------------------------
-- 4.1 User & Access Management: academic configuration
-- ---------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS departments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(20) NOT NULL,
    name VARCHAR(150) NOT NULL,
    status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_department_code (code),
    UNIQUE KEY uq_department_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS academic_programs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(20) NOT NULL,
    name VARCHAR(200) NOT NULL,
    department_id INT UNSIGNED DEFAULT NULL,
    status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_program_code (code),
    UNIQUE KEY uq_program_name (name),
    KEY idx_program_department (department_id),
    CONSTRAINT fk_program_department FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS research_categories (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
    sort_order SMALLINT NOT NULL DEFAULT 0,
    UNIQUE KEY uq_category_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS system_settings (
    setting_key VARCHAR(80) NOT NULL PRIMARY KEY,
    setting_value TEXT DEFAULT NULL,
    updated_by INT UNSIGNED DEFAULT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Research milestones / submission periods per academic term (1.6, 5.2, 6.5)
CREATE TABLE IF NOT EXISTS submission_periods (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    academic_term_id INT UNSIGNED NOT NULL,
    milestone_key VARCHAR(40) NOT NULL,
    label VARCHAR(150) NOT NULL,
    start_date DATE DEFAULT NULL,
    deadline DATE NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_period_term_milestone (academic_term_id, milestone_key),
    CONSTRAINT fk_period_term FOREIGN KEY (academic_term_id) REFERENCES academic_terms(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Roles: "Acad Officer" is renamed "Academic Staff" (PDF section 5).
ALTER TABLE users MODIFY role ENUM('Super Admin','Admin','Staff','Coordinator','Acad Officer','Academic Staff','Student','Panelist') NOT NULL DEFAULT 'Student';
UPDATE users SET role = 'Academic Staff' WHERE role = 'Acad Officer';
ALTER TABLE users MODIFY role ENUM('Super Admin','Admin','Staff','Coordinator','Academic Staff','Student','Panelist') NOT NULL DEFAULT 'Student';
UPDATE audit_logs SET role = 'Academic Staff' WHERE role = 'Acad Officer';

-- Record-level restriction by department / program (5.1)
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS department_id INT UNSIGNED DEFAULT NULL AFTER year_level,
    ADD COLUMN IF NOT EXISTS program_id INT UNSIGNED DEFAULT NULL AFTER department_id,
    ADD INDEX IF NOT EXISTS idx_users_department (department_id),
    ADD INDEX IF NOT EXISTS idx_users_program (program_id),
    ADD CONSTRAINT fk_users_department FOREIGN KEY IF NOT EXISTS (department_id) REFERENCES departments(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_users_program FOREIGN KEY IF NOT EXISTS (program_id) REFERENCES academic_programs(id) ON DELETE SET NULL;

-- Password recovery (4.1)
CREATE TABLE IF NOT EXISTS password_resets (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    code_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    used_at DATETIME DEFAULT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_reset_user (user_id),
    CONSTRAINT fk_reset_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 4.2 Notification & Communication Service
-- ---------------------------------------------------------------------
ALTER TABLE notifications
    ADD COLUMN IF NOT EXISTS module VARCHAR(40) DEFAULT NULL AFTER notification_type,
    ADD COLUMN IF NOT EXISTS link VARCHAR(255) DEFAULT NULL AFTER reference_id,
    ADD COLUMN IF NOT EXISTS read_at DATETIME DEFAULT NULL AFTER is_read,
    ADD COLUMN IF NOT EXISTS dedupe_key VARCHAR(150) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS email_status VARCHAR(20) DEFAULT NULL,
    ADD UNIQUE INDEX IF NOT EXISTS uq_notification_dedupe (dedupe_key),
    ADD INDEX IF NOT EXISTS idx_notification_user_read (user_id, is_read);

-- ---------------------------------------------------------------------
-- MODULE 1: Research Proposal Submission & Tracking
-- ---------------------------------------------------------------------
ALTER TABLE research_proposal_submissions
    MODIFY status ENUM('Draft','Submitted','In Review','Under Review','For Revision','Resubmitted','Approved','Rejected','Completed') NOT NULL DEFAULT 'Draft';
UPDATE research_proposal_submissions SET status = 'Under Review' WHERE status = 'In Review';
-- The revised workflow returns submissions for revision; it never "rejects" them.
UPDATE research_proposal_submissions SET status = 'For Revision' WHERE status = 'Rejected';
ALTER TABLE research_proposal_submissions
    MODIFY status ENUM('Draft','Submitted','Under Review','For Revision','Resubmitted','Approved','Completed') NOT NULL DEFAULT 'Draft',
    MODIFY original_filename VARCHAR(255) DEFAULT NULL,
    MODIFY stored_filename VARCHAR(64) DEFAULT NULL,
    MODIFY submitted_at DATETIME DEFAULT NULL;

ALTER TABLE research_proposal_submissions
    ADD COLUMN IF NOT EXISTS reference_no VARCHAR(30) DEFAULT NULL AFTER id,
    ADD COLUMN IF NOT EXISTS objectives TEXT DEFAULT NULL AFTER abstract,
    ADD COLUMN IF NOT EXISTS keywords VARCHAR(500) DEFAULT NULL AFTER objectives,
    ADD COLUMN IF NOT EXISTS department_id INT UNSIGNED DEFAULT NULL AFTER category,
    ADD COLUMN IF NOT EXISTS program_id INT UNSIGNED DEFAULT NULL AFTER department_id,
    ADD COLUMN IF NOT EXISTS academic_term_id INT UNSIGNED DEFAULT NULL AFTER program_id,
    ADD COLUMN IF NOT EXISTS created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    ADD COLUMN IF NOT EXISTS updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    ADD COLUMN IF NOT EXISTS approved_at DATETIME DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS completed_at DATETIME DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS completion_date DATE DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS final_document_id INT UNSIGNED DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS archived_at DATETIME DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS archived_by INT UNSIGNED DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS last_activity_at DATETIME DEFAULT NULL,
    ADD UNIQUE INDEX IF NOT EXISTS uq_proposal_reference (reference_no),
    ADD INDEX IF NOT EXISTS idx_proposal_department (department_id),
    ADD INDEX IF NOT EXISTS idx_proposal_program (program_id),
    ADD INDEX IF NOT EXISTS idx_proposal_term (academic_term_id);

ALTER TABLE research_proposal_submissions
    ADD CONSTRAINT fk_proposal_department FOREIGN KEY IF NOT EXISTS (department_id) REFERENCES departments(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_proposal_program FOREIGN KEY IF NOT EXISTS (program_id) REFERENCES academic_programs(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_proposal_term FOREIGN KEY IF NOT EXISTS (academic_term_id) REFERENCES academic_terms(id) ON DELETE SET NULL;

-- Existing rows: creation date = submission date.
UPDATE research_proposal_submissions SET created_at = submitted_at WHERE submitted_at IS NOT NULL AND (created_at IS NULL OR created_at > submitted_at);
UPDATE research_proposal_submissions SET last_activity_at = COALESCE(reviewed_at, submitted_at, created_at) WHERE last_activity_at IS NULL;
UPDATE research_proposal_submissions SET approved_at = COALESCE(reviewed_at, submitted_at) WHERE status IN ('Approved','Completed') AND approved_at IS NULL;

-- Research group and members (1.1)
CREATE TABLE IF NOT EXISTS research_group_members (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    proposal_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED DEFAULT NULL,
    member_name VARCHAR(150) NOT NULL,
    student_no VARCHAR(50) DEFAULT NULL,
    email VARCHAR(150) DEFAULT NULL,
    member_role ENUM('Leader','Member') NOT NULL DEFAULT 'Member',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_group_member (proposal_id, member_name),
    KEY idx_group_member_user (user_id),
    CONSTRAINT fk_group_proposal FOREIGN KEY (proposal_id) REFERENCES research_proposal_submissions(id) ON DELETE CASCADE,
    CONSTRAINT fk_group_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Requirement checklist templates (1.4, 3.2, 6.1)
CREATE TABLE IF NOT EXISTS requirement_types (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    description VARCHAR(500) DEFAULT NULL,
    applies_to ENUM('Proposal','Final','Funding') NOT NULL DEFAULT 'Proposal',
    is_required TINYINT(1) NOT NULL DEFAULT 1,
    sort_order SMALLINT NOT NULL DEFAULT 0,
    status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_requirement (applies_to, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Document versions (1.2, 1.4)
CREATE TABLE IF NOT EXISTS proposal_documents (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    proposal_id INT UNSIGNED NOT NULL,
    requirement_type_id INT UNSIGNED DEFAULT NULL,
    title VARCHAR(200) NOT NULL,
    version_no SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    original_filename VARCHAR(255) NOT NULL,
    stored_filename VARCHAR(64) NOT NULL,
    file_size INT UNSIGNED DEFAULT NULL,
    mime_type VARCHAR(100) DEFAULT NULL,
    change_notes VARCHAR(500) DEFAULT NULL,
    revision_id INT UNSIGNED DEFAULT NULL,
    uploaded_by INT UNSIGNED DEFAULT NULL,
    uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_doc_proposal (proposal_id, requirement_type_id),
    CONSTRAINT fk_doc_proposal FOREIGN KEY (proposal_id) REFERENCES research_proposal_submissions(id) ON DELETE CASCADE,
    CONSTRAINT fk_doc_requirement FOREIGN KEY (requirement_type_id) REFERENCES requirement_types(id) ON DELETE SET NULL,
    CONSTRAINT fk_doc_uploader FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Requirement compliance per project (1.4)
CREATE TABLE IF NOT EXISTS proposal_requirements (
    proposal_id INT UNSIGNED NOT NULL,
    requirement_type_id INT UNSIGNED NOT NULL,
    status ENUM('Missing','Submitted','Verified','Needs Revision','Waived') NOT NULL DEFAULT 'Missing',
    remarks VARCHAR(500) DEFAULT NULL,
    verified_by INT UNSIGNED DEFAULT NULL,
    verified_at DATETIME DEFAULT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (proposal_id, requirement_type_id),
    CONSTRAINT fk_req_proposal FOREIGN KEY (proposal_id) REFERENCES research_proposal_submissions(id) ON DELETE CASCADE,
    CONSTRAINT fk_req_type FOREIGN KEY (requirement_type_id) REFERENCES requirement_types(id) ON DELETE CASCADE,
    CONSTRAINT fk_req_verifier FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Status history and authorized decisions (1.3, 1.5)
CREATE TABLE IF NOT EXISTS proposal_status_history (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    proposal_id INT UNSIGNED NOT NULL,
    from_status VARCHAR(30) DEFAULT NULL,
    to_status VARCHAR(30) NOT NULL,
    action VARCHAR(60) NOT NULL,
    remarks TEXT DEFAULT NULL,
    changed_by INT UNSIGNED DEFAULT NULL,
    changed_by_name VARCHAR(150) DEFAULT NULL,
    changed_by_role VARCHAR(50) DEFAULT NULL,
    changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_history_proposal (proposal_id, changed_at),
    CONSTRAINT fk_history_proposal FOREIGN KEY (proposal_id) REFERENCES research_proposal_submissions(id) ON DELETE CASCADE,
    CONSTRAINT fk_history_user FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Review assignments and progress (1.5)
CREATE TABLE IF NOT EXISTS proposal_reviews (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    proposal_id INT UNSIGNED NOT NULL,
    reviewer_id INT UNSIGNED NOT NULL,
    assigned_by INT UNSIGNED DEFAULT NULL,
    assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    due_date DATE DEFAULT NULL,
    status ENUM('Pending','In Progress','Completed','Cancelled') NOT NULL DEFAULT 'Pending',
    recommendation ENUM('Approve','Revise','Clarify') DEFAULT NULL,
    summary TEXT DEFAULT NULL,
    completed_at DATETIME DEFAULT NULL,
    UNIQUE KEY uq_review (proposal_id, reviewer_id),
    KEY idx_review_reviewer (reviewer_id, status),
    CONSTRAINT fk_review_proposal FOREIGN KEY (proposal_id) REFERENCES research_proposal_submissions(id) ON DELETE CASCADE,
    CONSTRAINT fk_review_reviewer FOREIGN KEY (reviewer_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_review_assigner FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Reviewer comments, recommendations, clarification requests (1.4, 1.5)
CREATE TABLE IF NOT EXISTS proposal_comments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    proposal_id INT UNSIGNED NOT NULL,
    review_id INT UNSIGNED DEFAULT NULL,
    author_id INT UNSIGNED DEFAULT NULL,
    author_name VARCHAR(150) NOT NULL,
    author_role VARCHAR(50) DEFAULT NULL,
    comment_type ENUM('Comment','Recommendation','Clarification Request','Response') NOT NULL DEFAULT 'Comment',
    visibility ENUM('Group','Internal') NOT NULL DEFAULT 'Group',
    body TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_comment_proposal (proposal_id, created_at),
    CONSTRAINT fk_comment_proposal FOREIGN KEY (proposal_id) REFERENCES research_proposal_submissions(id) ON DELETE CASCADE,
    CONSTRAINT fk_comment_review FOREIGN KEY (review_id) REFERENCES proposal_reviews(id) ON DELETE SET NULL,
    CONSTRAINT fk_comment_author FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Revision requests, deadlines and completion (1.4, 6.4 forwarding)
CREATE TABLE IF NOT EXISTS proposal_revisions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    proposal_id INT UNSIGNED NOT NULL,
    source ENUM('Review','Defense','Requirement') NOT NULL DEFAULT 'Review',
    source_id INT UNSIGNED DEFAULT NULL,
    title VARCHAR(200) NOT NULL,
    instructions TEXT NOT NULL,
    deadline DATE DEFAULT NULL,
    status ENUM('Open','Submitted','Accepted','Cancelled') NOT NULL DEFAULT 'Open',
    requested_by INT UNSIGNED DEFAULT NULL,
    requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    response_notes TEXT DEFAULT NULL,
    submitted_by INT UNSIGNED DEFAULT NULL,
    submitted_at DATETIME DEFAULT NULL,
    reviewed_by INT UNSIGNED DEFAULT NULL,
    reviewed_at DATETIME DEFAULT NULL,
    review_remarks TEXT DEFAULT NULL,
    KEY idx_revision_proposal (proposal_id, status),
    KEY idx_revision_deadline (status, deadline),
    CONSTRAINT fk_revision_proposal FOREIGN KEY (proposal_id) REFERENCES research_proposal_submissions(id) ON DELETE CASCADE,
    CONSTRAINT fk_revision_requester FOREIGN KEY (requested_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_revision_submitter FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_revision_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Research milestones (1.6)
CREATE TABLE IF NOT EXISTS research_milestones (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    proposal_id INT UNSIGNED NOT NULL,
    milestone_key VARCHAR(40) NOT NULL,
    label VARCHAR(150) NOT NULL,
    sort_order SMALLINT NOT NULL DEFAULT 0,
    due_date DATE DEFAULT NULL,
    completed_at DATETIME DEFAULT NULL,
    completed_by INT UNSIGNED DEFAULT NULL,
    notes VARCHAR(255) DEFAULT NULL,
    UNIQUE KEY uq_milestone (proposal_id, milestone_key),
    CONSTRAINT fk_milestone_proposal FOREIGN KEY (proposal_id) REFERENCES research_proposal_submissions(id) ON DELETE CASCADE,
    CONSTRAINT fk_milestone_user FOREIGN KEY (completed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- MODULE 2: Adviser & Panel Assignment System
-- ---------------------------------------------------------------------
ALTER TABLE advisers
    ADD COLUMN IF NOT EXISTS department_id INT UNSIGNED DEFAULT NULL AFTER department,
    ADD COLUMN IF NOT EXISTS program_id INT UNSIGNED DEFAULT NULL AFTER academic_program,
    ADD COLUMN IF NOT EXISTS research_experience TEXT DEFAULT NULL AFTER years_experience,
    ADD COLUMN IF NOT EXISTS availability_status ENUM('Available','Limited','On Leave','Unavailable') NOT NULL DEFAULT 'Available' AFTER research_experience,
    ADD COLUMN IF NOT EXISTS availability_notes VARCHAR(255) DEFAULT NULL AFTER availability_status,
    ADD COLUMN IF NOT EXISTS max_advisees TINYINT UNSIGNED NOT NULL DEFAULT 5 AFTER availability_notes,
    ADD COLUMN IF NOT EXISTS max_panels TINYINT UNSIGNED NOT NULL DEFAULT 8 AFTER max_advisees,
    ADD INDEX IF NOT EXISTS idx_adviser_department (department_id),
    ADD INDEX IF NOT EXISTS idx_adviser_program (program_id),
    ADD CONSTRAINT fk_adviser_department FOREIGN KEY IF NOT EXISTS (department_id) REFERENCES departments(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_adviser_program FOREIGN KEY IF NOT EXISTS (program_id) REFERENCES academic_programs(id) ON DELETE SET NULL;

ALTER TABLE research_proposal_panelists
    ADD COLUMN IF NOT EXISTS panel_role ENUM('Chairperson','Member') NOT NULL DEFAULT 'Member' AFTER adviser_id;

CREATE TABLE IF NOT EXISTS assignment_history (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    proposal_id INT UNSIGNED NOT NULL,
    adviser_id INT UNSIGNED DEFAULT NULL,
    adviser_name VARCHAR(150) NOT NULL,
    assignment_role ENUM('Adviser','Panel Chairperson','Panel Member') NOT NULL,
    action ENUM('Assigned','Removed','Role Changed') NOT NULL,
    remarks VARCHAR(500) DEFAULT NULL,
    performed_by INT UNSIGNED DEFAULT NULL,
    performed_by_name VARCHAR(150) DEFAULT NULL,
    performed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_assign_hist_proposal (proposal_id, performed_at),
    KEY idx_assign_hist_adviser (adviser_id),
    CONSTRAINT fk_assign_hist_proposal FOREIGN KEY (proposal_id) REFERENCES research_proposal_submissions(id) ON DELETE CASCADE,
    CONSTRAINT fk_assign_hist_adviser FOREIGN KEY (adviser_id) REFERENCES advisers(id) ON DELETE SET NULL,
    CONSTRAINT fk_assign_hist_user FOREIGN KEY (performed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS adviser_unavailability (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    adviser_id INT UNSIGNED NOT NULL,
    date_from DATE NOT NULL,
    date_to DATE NOT NULL,
    reason VARCHAR(255) DEFAULT NULL,
    created_by INT UNSIGNED DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_unavail_adviser (adviser_id, date_from, date_to),
    CONSTRAINT fk_unavail_adviser FOREIGN KEY (adviser_id) REFERENCES advisers(id) ON DELETE CASCADE,
    CONSTRAINT fk_unavail_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- MODULE 3: Research Grants & Funding Assistance
-- (records and monitoring only – no payment processing)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS funding_opportunities (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    sponsor VARCHAR(150) NOT NULL,
    description TEXT DEFAULT NULL,
    guidelines TEXT DEFAULT NULL,
    eligibility TEXT DEFAULT NULL,
    max_amount DECIMAL(12,2) DEFAULT NULL,
    total_budget DECIMAL(14,2) DEFAULT NULL,
    open_date DATE DEFAULT NULL,
    deadline DATE DEFAULT NULL,
    status ENUM('Upcoming','Open','Closed','Archived') NOT NULL DEFAULT 'Open',
    is_sample TINYINT(1) NOT NULL DEFAULT 0,
    created_by INT UNSIGNED DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_opportunity_status (status, deadline),
    CONSTRAINT fk_opportunity_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS funding_applications (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    reference_no VARCHAR(30) NOT NULL,
    opportunity_id INT UNSIGNED NOT NULL,
    proposal_id INT UNSIGNED NOT NULL,
    applicant_id INT UNSIGNED DEFAULT NULL,
    requested_amount DECIMAL(12,2) NOT NULL,
    justification TEXT NOT NULL,
    status ENUM('Draft','Submitted','Under Review','For Compliance','Approved','Not Approved','Withdrawn') NOT NULL DEFAULT 'Draft',
    approved_amount DECIMAL(12,2) DEFAULT NULL,
    decision_remarks TEXT DEFAULT NULL,
    decided_by INT UNSIGNED DEFAULT NULL,
    decided_at DATETIME DEFAULT NULL,
    submitted_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_funding_reference (reference_no),
    KEY idx_funding_status (status),
    KEY idx_funding_proposal (proposal_id),
    CONSTRAINT fk_funding_opportunity FOREIGN KEY (opportunity_id) REFERENCES funding_opportunities(id),
    CONSTRAINT fk_funding_proposal FOREIGN KEY (proposal_id) REFERENCES research_proposal_submissions(id) ON DELETE CASCADE,
    CONSTRAINT fk_funding_applicant FOREIGN KEY (applicant_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_funding_decider FOREIGN KEY (decided_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS funding_application_documents (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    application_id INT UNSIGNED NOT NULL,
    requirement_type_id INT UNSIGNED DEFAULT NULL,
    title VARCHAR(200) NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    stored_filename VARCHAR(64) NOT NULL,
    file_size INT UNSIGNED DEFAULT NULL,
    mime_type VARCHAR(100) DEFAULT NULL,
    uploaded_by INT UNSIGNED DEFAULT NULL,
    uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_funding_doc_app (application_id),
    CONSTRAINT fk_funding_doc_app FOREIGN KEY (application_id) REFERENCES funding_applications(id) ON DELETE CASCADE,
    CONSTRAINT fk_funding_doc_req FOREIGN KEY (requirement_type_id) REFERENCES requirement_types(id) ON DELETE SET NULL,
    CONSTRAINT fk_funding_doc_user FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS funding_status_history (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    application_id INT UNSIGNED NOT NULL,
    from_status VARCHAR(30) DEFAULT NULL,
    to_status VARCHAR(30) NOT NULL,
    remarks TEXT DEFAULT NULL,
    changed_by INT UNSIGNED DEFAULT NULL,
    changed_by_name VARCHAR(150) DEFAULT NULL,
    changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_funding_hist_app (application_id, changed_at),
    CONSTRAINT fk_funding_hist_app FOREIGN KEY (application_id) REFERENCES funding_applications(id) ON DELETE CASCADE,
    CONSTRAINT fk_funding_hist_user FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- MODULE 4: Documentation & Publication Management
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS repository_documents (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    category ENUM('Research Proposal','Final Manuscript','Journal Article','Conference Paper','Poster / Presentation','Dataset','Form / Template','Other') NOT NULL DEFAULT 'Other',
    proposal_id INT UNSIGNED DEFAULT NULL,
    authors VARCHAR(500) DEFAULT NULL,
    abstract TEXT DEFAULT NULL,
    keywords VARCHAR(500) DEFAULT NULL,
    access_level ENUM('Public','Internal','Restricted') NOT NULL DEFAULT 'Internal',
    department_id INT UNSIGNED DEFAULT NULL,
    program_id INT UNSIGNED DEFAULT NULL,
    academic_term_id INT UNSIGNED DEFAULT NULL,
    status ENUM('Active','Archived') NOT NULL DEFAULT 'Active',
    archived_at DATETIME DEFAULT NULL,
    archived_by INT UNSIGNED DEFAULT NULL,
    created_by INT UNSIGNED DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_repo_status (status, category),
    KEY idx_repo_proposal (proposal_id),
    FULLTEXT KEY ft_repo_search (title, authors, abstract, keywords),
    CONSTRAINT fk_repo_proposal FOREIGN KEY (proposal_id) REFERENCES research_proposal_submissions(id) ON DELETE SET NULL,
    CONSTRAINT fk_repo_department FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL,
    CONSTRAINT fk_repo_program FOREIGN KEY (program_id) REFERENCES academic_programs(id) ON DELETE SET NULL,
    CONSTRAINT fk_repo_term FOREIGN KEY (academic_term_id) REFERENCES academic_terms(id) ON DELETE SET NULL,
    CONSTRAINT fk_repo_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_repo_archiver FOREIGN KEY (archived_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS repository_document_versions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    document_id INT UNSIGNED NOT NULL,
    version_no SMALLINT UNSIGNED NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    stored_filename VARCHAR(64) NOT NULL,
    file_size INT UNSIGNED DEFAULT NULL,
    mime_type VARCHAR(100) DEFAULT NULL,
    change_notes VARCHAR(500) DEFAULT NULL,
    uploaded_by INT UNSIGNED DEFAULT NULL,
    uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_repo_version (document_id, version_no),
    CONSTRAINT fk_repo_version_doc FOREIGN KEY (document_id) REFERENCES repository_documents(id) ON DELETE CASCADE,
    CONSTRAINT fk_repo_version_user FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS document_activity (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    document_id INT UNSIGNED NOT NULL,
    action VARCHAR(60) NOT NULL,
    details VARCHAR(500) DEFAULT NULL,
    user_id INT UNSIGNED DEFAULT NULL,
    user_name VARCHAR(150) DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_doc_activity (document_id, created_at),
    CONSTRAINT fk_doc_activity_doc FOREIGN KEY (document_id) REFERENCES repository_documents(id) ON DELETE CASCADE,
    CONSTRAINT fk_doc_activity_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS publications (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    proposal_id INT UNSIGNED DEFAULT NULL,
    document_id INT UNSIGNED DEFAULT NULL,
    title VARCHAR(255) NOT NULL,
    authors VARCHAR(500) NOT NULL,
    venue_type ENUM('Journal','Conference','Book / Chapter','Other') NOT NULL DEFAULT 'Journal',
    venue_name VARCHAR(255) NOT NULL,
    publication_date DATE DEFAULT NULL,
    status ENUM('In Preparation','Submitted','Accepted','Published') NOT NULL DEFAULT 'In Preparation',
    doi_or_link VARCHAR(500) DEFAULT NULL,
    notes VARCHAR(500) DEFAULT NULL,
    created_by INT UNSIGNED DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_publication_status (status),
    CONSTRAINT fk_pub_proposal FOREIGN KEY (proposal_id) REFERENCES research_proposal_submissions(id) ON DELETE SET NULL,
    CONSTRAINT fk_pub_document FOREIGN KEY (document_id) REFERENCES repository_documents(id) ON DELETE SET NULL,
    CONSTRAINT fk_pub_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- MODULE 6: Research Defense Scheduling System
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS defense_venues (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    building VARCHAR(150) DEFAULT NULL,
    capacity SMALLINT UNSIGNED DEFAULT NULL,
    venue_type ENUM('Room','Online','Hybrid') NOT NULL DEFAULT 'Room',
    status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
    notes VARCHAR(255) DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_venue_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS defense_requests (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    reference_no VARCHAR(30) NOT NULL,
    proposal_id INT UNSIGNED NOT NULL,
    defense_type ENUM('Proposal','Final') NOT NULL,
    requested_by INT UNSIGNED DEFAULT NULL,
    preferred_date DATE DEFAULT NULL,
    alternate_date DATE DEFAULT NULL,
    preferred_time VARCHAR(30) DEFAULT NULL,
    notes TEXT DEFAULT NULL,
    eligibility_json TEXT DEFAULT NULL,
    status ENUM('Submitted','Under Evaluation','Approved','Returned','Scheduled','Cancelled') NOT NULL DEFAULT 'Submitted',
    decision_remarks TEXT DEFAULT NULL,
    decided_by INT UNSIGNED DEFAULT NULL,
    decided_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_defense_request_ref (reference_no),
    KEY idx_defense_request_status (status),
    KEY idx_defense_request_proposal (proposal_id),
    CONSTRAINT fk_defense_request_proposal FOREIGN KEY (proposal_id) REFERENCES research_proposal_submissions(id) ON DELETE CASCADE,
    CONSTRAINT fk_defense_request_user FOREIGN KEY (requested_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_defense_request_decider FOREIGN KEY (decided_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

UPDATE defense_schedules SET defense_type = 'Proposal' WHERE defense_type = 'Proposal Defense';
UPDATE defense_schedules SET defense_type = 'Final' WHERE defense_type = 'Final Defense';

ALTER TABLE defense_schedules
    ADD COLUMN IF NOT EXISTS proposal_id INT UNSIGNED DEFAULT NULL AFTER user_id,
    ADD COLUMN IF NOT EXISTS request_id INT UNSIGNED DEFAULT NULL AFTER proposal_id,
    ADD COLUMN IF NOT EXISTS venue_id INT UNSIGNED DEFAULT NULL AFTER defense_room,
    ADD INDEX IF NOT EXISTS idx_defense_proposal (proposal_id),
    ADD INDEX IF NOT EXISTS idx_defense_request (request_id),
    ADD INDEX IF NOT EXISTS idx_defense_venue (venue_id),
    ADD CONSTRAINT fk_defense_proposal FOREIGN KEY IF NOT EXISTS (proposal_id) REFERENCES research_proposal_submissions(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_defense_request FOREIGN KEY IF NOT EXISTS (request_id) REFERENCES defense_requests(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_defense_venue FOREIGN KEY IF NOT EXISTS (venue_id) REFERENCES defense_venues(id) ON DELETE SET NULL;

ALTER TABLE defense_panelists
    ADD COLUMN IF NOT EXISTS adviser_id INT UNSIGNED DEFAULT NULL AFTER defense_id,
    ADD COLUMN IF NOT EXISTS user_id INT UNSIGNED DEFAULT NULL AFTER adviser_id,
    ADD INDEX IF NOT EXISTS idx_panelist_adviser (adviser_id),
    ADD INDEX IF NOT EXISTS idx_panelist_user (user_id),
    ADD CONSTRAINT fk_panelist_adviser FOREIGN KEY IF NOT EXISTS (adviser_id) REFERENCES advisers(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_panelist_user FOREIGN KEY IF NOT EXISTS (user_id) REFERENCES users(id) ON DELETE SET NULL;

CREATE TABLE IF NOT EXISTS defense_schedule_history (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    defense_id INT UNSIGNED NOT NULL,
    change_type VARCHAR(40) NOT NULL,
    details TEXT DEFAULT NULL,
    reason VARCHAR(500) DEFAULT NULL,
    changed_by INT UNSIGNED DEFAULT NULL,
    changed_by_name VARCHAR(150) DEFAULT NULL,
    changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_defense_hist (defense_id, changed_at),
    CONSTRAINT fk_defense_hist_defense FOREIGN KEY (defense_id) REFERENCES defense_schedules(id) ON DELETE CASCADE,
    CONSTRAINT fk_defense_hist_user FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS defense_results (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    defense_id INT UNSIGNED NOT NULL,
    outcome ENUM('Passed','Passed with Minor Revisions','Passed with Major Revisions','Re-defense Required','Deferred') NOT NULL,
    score DECIMAL(5,2) DEFAULT NULL,
    summary TEXT DEFAULT NULL,
    revision_deadline DATE DEFAULT NULL,
    recorded_by INT UNSIGNED DEFAULT NULL,
    recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_defense_result (defense_id),
    CONSTRAINT fk_defense_result_defense FOREIGN KEY (defense_id) REFERENCES defense_schedules(id) ON DELETE CASCADE,
    CONSTRAINT fk_defense_result_user FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS defense_panel_comments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    defense_id INT UNSIGNED NOT NULL,
    author_id INT UNSIGNED DEFAULT NULL,
    author_name VARCHAR(150) NOT NULL,
    author_role VARCHAR(50) DEFAULT NULL,
    comment TEXT NOT NULL,
    recommendation ENUM('Approve','Approve with Revisions','Re-defense','No Recommendation') NOT NULL DEFAULT 'No Recommendation',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_panel_comment_defense (defense_id),
    CONSTRAINT fk_panel_comment_defense FOREIGN KEY (defense_id) REFERENCES defense_schedules(id) ON DELETE CASCADE,
    CONSTRAINT fk_panel_comment_user FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- SEED: configuration values
-- ---------------------------------------------------------------------
INSERT IGNORE INTO departments (code, name) VALUES
    ('IT', 'Information Technology'),
    ('CS', 'Computer Science'),
    ('IS', 'Information Systems');

INSERT IGNORE INTO academic_programs (code, name, department_id) VALUES
    ('BSIT', 'Bachelor of Science in Information Technology', (SELECT id FROM departments WHERE code = 'IT')),
    ('BSCS', 'Bachelor of Science in Computer Science', (SELECT id FROM departments WHERE code = 'CS')),
    ('BSIS', 'Bachelor of Science in Information Systems', (SELECT id FROM departments WHERE code = 'IS'));

INSERT IGNORE INTO research_categories (name, sort_order) VALUES
    ('Information Technology', 1), ('Information Systems', 2), ('Artificial Intelligence', 3),
    ('Data Analytics', 4), ('Internet of Things', 5), ('Cybersecurity', 6),
    ('Education Technology', 7), ('Education', 8), ('Health', 9), ('Environment', 10),
    ('Business', 11), ('Social Sciences', 12);

-- Categories already used by existing records stay selectable.
INSERT IGNORE INTO research_categories (name, sort_order)
    SELECT DISTINCT category, 50 FROM research_proposal_submissions WHERE category IS NOT NULL AND category <> '';

INSERT IGNORE INTO requirement_types (name, description, applies_to, is_required, sort_order) VALUES
    ('Research Proposal Manuscript', 'Complete proposal manuscript (Chapters 1-3) in PDF.', 'Proposal', 1, 1),
    ('Adviser Endorsement Form', 'Signed endorsement from the research adviser.', 'Proposal', 1, 2),
    ('Similarity / Plagiarism Report', 'Similarity check result of the proposal manuscript.', 'Proposal', 1, 3),
    ('Ethics Review Clearance', 'Required when the study involves human participants.', 'Proposal', 0, 4),
    ('Data Collection Instruments', 'Survey questionnaires, interview guides or test instruments.', 'Proposal', 0, 5),
    ('Final Manuscript', 'Complete final research manuscript in PDF.', 'Final', 1, 1),
    ('Approval Sheet', 'Signed approval sheet of the panel and adviser.', 'Final', 1, 2),
    ('Similarity Report (Final)', 'Similarity check result of the final manuscript.', 'Final', 1, 3),
    ('Certificate of Editing', 'Certificate from the language editor / grammarian.', 'Final', 0, 4),
    ('Funding Request Letter', 'Formal request letter addressed to the funding office.', 'Funding', 1, 1),
    ('Detailed Budget Proposal', 'Itemized budget with justification.', 'Funding', 1, 2),
    ('Approved Research Proposal', 'Copy of the approved research proposal.', 'Funding', 1, 3),
    ('Adviser Endorsement for Funding', 'Endorsement from the research adviser.', 'Funding', 0, 4);

INSERT IGNORE INTO system_settings (setting_key, setting_value) VALUES
    ('review_days', '14'),
    ('revision_days', '14'),
    ('delay_grace_days', '0'),
    ('reminder_days_before', '3'),
    ('default_max_advisees', '5'),
    ('default_max_panels', '8'),
    ('email_notifications', '1'),
    ('allow_student_registration_edit', '1');

-- Venues from rooms already used in defense schedules, plus an online venue.
INSERT IGNORE INTO defense_venues (name, venue_type, capacity)
    SELECT DISTINCT TRIM(defense_room), 'Room', 30 FROM defense_schedules WHERE TRIM(defense_room) <> '';
INSERT IGNORE INTO defense_venues (name, venue_type, capacity, notes) VALUES
    ('Online (Video Conference)', 'Online', NULL, 'Meeting link is recorded on each schedule.');
UPDATE defense_schedules ds JOIN defense_venues v ON v.name = TRIM(ds.defense_room)
    SET ds.venue_id = v.id WHERE ds.venue_id IS NULL;

-- Link existing defense schedules to registered research projects by title.
UPDATE defense_schedules ds JOIN research_proposal_submissions p ON LOWER(TRIM(p.project_title)) = LOWER(TRIM(ds.research_title))
    SET ds.proposal_id = p.id WHERE ds.proposal_id IS NULL;

-- Link defense participants to adviser profiles / accounts by name.
UPDATE defense_panelists dp JOIN advisers a ON LOWER(TRIM(a.name)) = LOWER(TRIM(dp.panelist_name))
    SET dp.adviser_id = a.id, dp.user_id = a.user_id WHERE dp.adviser_id IS NULL;

-- Department / program mapping of existing records.
UPDATE users u JOIN academic_programs ap ON ap.name = u.course
    SET u.program_id = ap.id, u.department_id = ap.department_id WHERE u.program_id IS NULL;
UPDATE advisers a JOIN academic_programs ap ON ap.name = a.academic_program
    SET a.program_id = ap.id WHERE a.program_id IS NULL;
UPDATE advisers a JOIN departments d ON d.name = a.department
    SET a.department_id = d.id WHERE a.department_id IS NULL;
UPDATE research_proposal_submissions p JOIN users u ON u.id = p.user_id
    SET p.program_id = u.program_id, p.department_id = u.department_id WHERE p.program_id IS NULL;

-- Academic term of each project = term in which it was created (else the active term).
UPDATE research_proposal_submissions p
    JOIN academic_terms t ON DATE(COALESCE(p.submitted_at, p.created_at)) BETWEEN t.start_date AND t.end_date
    SET p.academic_term_id = t.id WHERE p.academic_term_id IS NULL;
UPDATE research_proposal_submissions p
    SET p.academic_term_id = (SELECT id FROM academic_terms WHERE status = 'Active' ORDER BY start_date DESC LIMIT 1)
    WHERE p.academic_term_id IS NULL;

-- Reference numbers for existing projects.
UPDATE research_proposal_submissions
    SET reference_no = CONCAT('RP-', YEAR(COALESCE(submitted_at, created_at, NOW())), '-', LPAD(id, 4, '0'))
    WHERE reference_no IS NULL;

-- Submission periods / milestone deadlines (editable in System Configuration).
-- Proposal milestones fall in the first semester, final milestones in the second.
INSERT IGNORE INTO submission_periods (academic_term_id, milestone_key, label, start_date, deadline)
    SELECT t.id, m.k, m.l, m.s, m.d FROM academic_terms t
    JOIN (
        SELECT 'proposal_submission' k, 'Proposal submission' l, DATE('2026-08-15') s, DATE('2026-09-12') d UNION ALL
        SELECT 'proposal_approval', 'Proposal review and approval', DATE('2026-09-13'), DATE('2026-10-10') UNION ALL
        SELECT 'proposal_defense', 'Proposal defense', DATE('2026-10-12'), DATE('2026-11-28')
    ) m
    WHERE t.academic_year = '2026-2027' AND t.semester = 'First Semester';

INSERT IGNORE INTO submission_periods (academic_term_id, milestone_key, label, start_date, deadline)
    SELECT t.id, m.k, m.l, m.s, m.d FROM academic_terms t
    JOIN (
        SELECT 'final_manuscript' k, 'Final manuscript submission' l, DATE('2027-03-01') s, DATE('2027-04-10') d UNION ALL
        SELECT 'final_defense', 'Final defense', DATE('2027-04-12'), DATE('2027-05-08') UNION ALL
        SELECT 'completion', 'Research completion and archiving', DATE('2027-05-10'), DATE('2027-05-29')
    ) m
    WHERE t.academic_year = '2026-2027' AND t.semester = 'Second Semester';


-- ============================================================
-- FINAL
-- ============================================================

SET FOREIGN_KEY_CHECKS = 1;

SELECT 'DATABASE INSTALLED SUCCESSFULLY' AS message;

SHOW TABLES;