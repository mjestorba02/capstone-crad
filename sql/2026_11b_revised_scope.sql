-- =====================================================================
-- CRAD Research Management System – Revised System Scope (Nov 2026)
-- Source: CRADRevised.pdf (six core modules, two supporting services,
-- three AI-based capabilities, seven user roles).
--
-- Safe to run more than once (MariaDB 10.4+ syntax: IF NOT EXISTS).
-- Run AFTER database.sql / 2026_11_roles_security_migration.sql.
-- Data backfill (group members, document versions, milestones) is done by
--   php sql/upgrade.php
-- which also runs this file.
-- =====================================================================

SET NAMES utf8mb4;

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
