-- Unified Schema for the Complete University Club Management Portal (Features 1-9)
-- Database: club_management_db
-- Engine: InnoDB (transactions + foreign keys + row-level locking)
-- Charset: utf8mb4 / utf8mb4_unicode_ci
-- Safe for fresh installs AND re-running: uses CREATE DATABASE/TABLE IF NOT EXISTS.
-- NOTE: Contains ZERO fictional demo data (use database/demo_seed.php via CLI for demo data).

CREATE DATABASE IF NOT EXISTS club_management_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE club_management_db;

-- 1. Clubs
CREATE TABLE IF NOT EXISTS Club (
  club_id INT AUTO_INCREMENT PRIMARY KEY,
  club_name VARCHAR(150) NOT NULL UNIQUE,
  description TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Users & Club Members (shared auth & membership table across F1-F9)
CREATE TABLE IF NOT EXISTS Person (
  person_id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(80) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name VARCHAR(150) NOT NULL,
  email VARCHAR(150) NULL,
  role ENUM('CLUB_MEMBER', 'OCA_STAFF') NOT NULL DEFAULT 'CLUB_MEMBER',
  club_id INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_schema_person_club
    FOREIGN KEY (club_id) REFERENCES Club(club_id)
    ON DELETE SET NULL,
  INDEX idx_person_club_role (club_id, role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Events & Event Proposals (F1, F2, F3, F4, F5, F6, F7, F8)
CREATE TABLE IF NOT EXISTS Event (
  event_id INT AUTO_INCREMENT PRIMARY KEY,
  club_id INT NOT NULL,
  submitted_by INT NULL,
  title VARCHAR(200) NOT NULL,
  description TEXT NULL,
  event_date DATE NOT NULL,
  start_time TIME NULL,
  end_time TIME NULL,
  venue VARCHAR(150) NULL,
  expected_attendees INT NULL,
  status VARCHAR(40) NOT NULL DEFAULT 'Pending',
  oca_note TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_schema_event_club
    FOREIGN KEY (club_id) REFERENCES Club(club_id)
    ON DELETE CASCADE,
  CONSTRAINT fk_schema_event_submitter
    FOREIGN KEY (submitted_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  INDEX idx_event_club_status (club_id, status),
  INDEX idx_event_date (event_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Budget Requests (F2 & F8)
CREATE TABLE IF NOT EXISTS Budget_Request (
  budget_id INT AUTO_INCREMENT PRIMARY KEY,
  event_id INT NOT NULL UNIQUE,
  submitted_by INT NULL,
  reviewed_by INT NULL,
  requested_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  allocated_amount DECIMAL(12,2) NULL DEFAULT NULL,
  justification TEXT NULL,
  decision_notes TEXT NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'Draft',
  submitted_at DATETIME NULL,
  reviewed_at DATETIME NULL,
  updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_schema_budget_event
    FOREIGN KEY (event_id) REFERENCES Event(event_id)
    ON DELETE CASCADE,
  CONSTRAINT fk_schema_budget_submitter
    FOREIGN KEY (submitted_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  CONSTRAINT fk_schema_budget_reviewer
    FOREIGN KEY (reviewed_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  INDEX idx_budget_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Budget Request Decision & Edit History (F2)
CREATE TABLE IF NOT EXISTS Budget_Request_History (
  history_id INT AUTO_INCREMENT PRIMARY KEY,
  budget_id INT NOT NULL,
  changed_by INT NOT NULL,
  actor_role VARCHAR(20) NOT NULL,
  action_type VARCHAR(40) NOT NULL,
  old_status VARCHAR(30) NULL,
  new_status VARCHAR(30) NOT NULL,
  requested_amount_snapshot DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  allocated_amount_snapshot DECIMAL(12,2) NULL,
  comment TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_schema_bhist_budget
    FOREIGN KEY (budget_id) REFERENCES Budget_Request(budget_id)
    ON DELETE CASCADE,
  CONSTRAINT fk_schema_bhist_person
    FOREIGN KEY (changed_by) REFERENCES Person(person_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Expense (F2 stores PLANNED line items; F8 stores ACTUAL expenses + receipts)
CREATE TABLE IF NOT EXISTS Expense (
  expense_id INT AUTO_INCREMENT PRIMARY KEY,
  budget_id INT NOT NULL,
  expense_no INT NOT NULL DEFAULT 0,
  entry_type ENUM('PLANNED', 'ACTUAL') NOT NULL DEFAULT 'PLANNED',
  expense_title VARCHAR(180) NULL,
  category VARCHAR(100) NOT NULL DEFAULT 'General',
  description VARCHAR(500) NOT NULL,
  quantity INT NOT NULL DEFAULT 1,
  unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  vendor_name VARCHAR(150) NULL,
  notes TEXT NULL,
  receipt_file VARCHAR(255) NULL,
  receipt_original_name VARCHAR(255) NULL,
  receipt_stored_name VARCHAR(255) NULL,
  receipt_mime_type VARCHAR(100) NULL,
  receipt_size INT UNSIGNED NULL,
  receipt_uploaded_at DATETIME NULL,
  receipt_uploaded_by INT NULL,
  expense_date DATE NULL,
  is_voided TINYINT(1) NOT NULL DEFAULT 0,
  voided_reason VARCHAR(500) NULL,
  voided_at DATETIME NULL,
  voided_by INT NULL,
  created_by INT NULL,
  updated_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_schema_expense_budget
    FOREIGN KEY (budget_id) REFERENCES Budget_Request(budget_id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_schema_expense_created_by
    FOREIGN KEY (created_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  CONSTRAINT fk_schema_expense_updated_by
    FOREIGN KEY (updated_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  CONSTRAINT fk_schema_expense_voided_by
    FOREIGN KEY (voided_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  CONSTRAINT fk_schema_expense_receipt_by
    FOREIGN KEY (receipt_uploaded_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  INDEX idx_expense_budget (budget_id),
  INDEX idx_expense_budget_actual (budget_id, entry_type, is_voided),
  INDEX idx_expense_date (expense_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Expense Audit Log (F8)
CREATE TABLE IF NOT EXISTS Expense_Audit_Log (
  audit_id INT AUTO_INCREMENT PRIMARY KEY,
  expense_id INT NOT NULL,
  changed_by INT NOT NULL,
  action_type ENUM('CREATED', 'UPDATED', 'RECEIPT_REPLACED', 'RECEIPT_REMOVED', 'VOIDED') NOT NULL,
  old_title VARCHAR(180) NULL,
  new_title VARCHAR(180) NULL,
  old_amount DECIMAL(12,2) NULL,
  new_amount DECIMAL(12,2) NULL,
  old_date DATE NULL,
  new_date DATE NULL,
  note VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_schema_exp_audit_expense
    FOREIGN KEY (expense_id) REFERENCES Expense(expense_id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_schema_exp_audit_person
    FOREIGN KEY (changed_by) REFERENCES Person(person_id)
    ON DELETE RESTRICT,
  INDEX idx_exp_audit_expense (expense_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Sponsors (F4)
CREATE TABLE IF NOT EXISTS Sponsor (
  sponsor_id INT AUTO_INCREMENT PRIMARY KEY,
  club_id INT NOT NULL,
  sponsor_name VARCHAR(150) NOT NULL,
  contact_person VARCHAR(150) NULL,
  contact_email VARCHAR(150) NULL,
  contact_phone VARCHAR(50) NULL,
  website_url VARCHAR(255) NULL,
  sponsorship_coverage TEXT NOT NULL,
  notes TEXT NULL,
  created_by INT NULL,
  updated_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_schema_sponsor_club
    FOREIGN KEY (club_id) REFERENCES Club(club_id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_schema_sponsor_created_by
    FOREIGN KEY (created_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  CONSTRAINT fk_schema_sponsor_updated_by
    FOREIGN KEY (updated_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  INDEX idx_sponsor_club_name (club_id, sponsor_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Event <-> Sponsor Many-to-Many (F4)
CREATE TABLE IF NOT EXISTS Event_Sponsor (
  event_id INT NOT NULL,
  sponsor_id INT NOT NULL,
  linked_by INT NULL,
  linked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (event_id, sponsor_id),
  CONSTRAINT fk_schema_es_event
    FOREIGN KEY (event_id) REFERENCES Event(event_id)
    ON DELETE CASCADE,
  CONSTRAINT fk_schema_es_sponsor
    FOREIGN KEY (sponsor_id) REFERENCES Sponsor(sponsor_id)
    ON DELETE CASCADE,
  CONSTRAINT fk_schema_es_linked_by
    FOREIGN KEY (linked_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  INDEX idx_es_sponsor (sponsor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Post-Event Reports (F5)
CREATE TABLE IF NOT EXISTS Post_Event_Report (
  report_id INT AUTO_INCREMENT PRIMARY KEY,
  event_id INT NOT NULL UNIQUE,
  club_id INT NOT NULL,
  submitted_by INT NOT NULL,
  report_title VARCHAR(200) NOT NULL,
  written_report TEXT NOT NULL,
  outcomes_achievements TEXT NOT NULL,
  attendance_info VARCHAR(255) NULL,
  challenges_encountered TEXT NULL,
  additional_comments TEXT NULL,
  status ENUM('Draft', 'Submitted', 'Accepted', 'Declined') NOT NULL DEFAULT 'Submitted',
  oca_comments TEXT NULL,
  reviewed_by INT NULL,
  submitted_at DATETIME NULL,
  reviewed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_schema_report_event
    FOREIGN KEY (event_id) REFERENCES Event(event_id)
    ON DELETE CASCADE,
  CONSTRAINT fk_schema_report_club
    FOREIGN KEY (club_id) REFERENCES Club(club_id)
    ON DELETE CASCADE,
  CONSTRAINT fk_schema_report_submitter
    FOREIGN KEY (submitted_by) REFERENCES Person(person_id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_schema_report_reviewer
    FOREIGN KEY (reviewed_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  INDEX idx_report_club_status (club_id, status),
  INDEX idx_report_status_submitted (status, submitted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Post-Event Report Attachments (F5)
CREATE TABLE IF NOT EXISTS Post_Event_Report_Attachment (
  attachment_id INT AUTO_INCREMENT PRIMARY KEY,
  report_id INT NOT NULL,
  original_filename VARCHAR(255) NOT NULL,
  stored_filename VARCHAR(255) NOT NULL UNIQUE,
  mime_type VARCHAR(100) NOT NULL,
  file_size INT UNSIGNED NOT NULL,
  uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_schema_attachment_report
    FOREIGN KEY (report_id) REFERENCES Post_Event_Report(report_id)
    ON DELETE CASCADE,
  INDEX idx_attachment_report (report_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Member Attendance (F6)
CREATE TABLE IF NOT EXISTS Attendance (
  event_id INT NOT NULL,
  person_id INT NOT NULL,
  marked_by INT NULL,
  marked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (event_id, person_id),
  CONSTRAINT fk_schema_att_event
    FOREIGN KEY (event_id) REFERENCES Event(event_id)
    ON DELETE CASCADE,
  CONSTRAINT fk_schema_att_person
    FOREIGN KEY (person_id) REFERENCES Person(person_id)
    ON DELETE CASCADE,
  CONSTRAINT fk_schema_att_marked_by
    FOREIGN KEY (marked_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  INDEX idx_att_person (person_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. Shared Equipment & Resource Inventory (F7)
CREATE TABLE IF NOT EXISTS Resource (
  resource_id INT AUTO_INCREMENT PRIMARY KEY,
  resource_name VARCHAR(150) NOT NULL UNIQUE,
  category VARCHAR(100) NOT NULL DEFAULT 'General',
  description TEXT NULL,
  total_quantity INT UNSIGNED NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT chk_schema_resource_qty_positive CHECK (total_quantity >= 1),
  INDEX idx_resource_active_cat (is_active, category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. Resource Bookings (F7)
CREATE TABLE IF NOT EXISTS Event_Resource (
  booking_id INT AUTO_INCREMENT PRIMARY KEY,
  event_id INT NOT NULL,
  resource_id INT NOT NULL,
  requested_by INT NOT NULL,
  requested_quantity INT UNSIGNED NOT NULL,
  start_datetime DATETIME NOT NULL,
  end_datetime DATETIME NOT NULL,
  notes TEXT NULL,
  status ENUM('Pending', 'Approved', 'Rejected', 'Cancelled') NOT NULL DEFAULT 'Pending',
  oca_comments TEXT NULL,
  reviewed_by INT NULL,
  requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT chk_schema_er_qty_positive CHECK (requested_quantity >= 1),
  CONSTRAINT chk_schema_er_time_range CHECK (end_datetime > start_datetime),
  CONSTRAINT fk_schema_er_event
    FOREIGN KEY (event_id) REFERENCES Event(event_id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_schema_er_resource
    FOREIGN KEY (resource_id) REFERENCES Resource(resource_id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_schema_er_requester
    FOREIGN KEY (requested_by) REFERENCES Person(person_id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_schema_er_reviewer
    FOREIGN KEY (reviewed_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  INDEX idx_er_conflict_check (resource_id, status, start_datetime, end_datetime),
  INDEX idx_er_event (event_id),
  INDEX idx_er_status_req (status, requested_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. Executive Panel & Role History (F9)
CREATE TABLE IF NOT EXISTS Panel_History (
  panel_id INT AUTO_INCREMENT PRIMARY KEY,
  club_id INT NOT NULL,
  person_id INT NOT NULL,
  role_title ENUM('President', 'General Secretary', 'Treasurer') NOT NULL,
  term_label VARCHAR(60) NOT NULL,
  term_start DATE NOT NULL,
  term_end DATE NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  notes VARCHAR(500) NULL,
  recorded_by INT NULL,
  updated_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT chk_schema_panel_term_dates CHECK (term_end >= term_start),
  CONSTRAINT fk_schema_panel_club
    FOREIGN KEY (club_id) REFERENCES Club(club_id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_schema_panel_person
    FOREIGN KEY (person_id) REFERENCES Person(person_id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_schema_panel_recorded_by
    FOREIGN KEY (recorded_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  CONSTRAINT fk_schema_panel_updated_by
    FOREIGN KEY (updated_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  UNIQUE KEY uq_club_person_role_term (club_id, person_id, role_title, term_label),
  INDEX idx_panel_club_term (club_id, term_label),
  INDEX idx_panel_role_dates (club_id, role_title, term_start, term_end),
  INDEX idx_panel_person (person_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16. Executive Panel Audit Log (F9)
CREATE TABLE IF NOT EXISTS Panel_History_Log (
  log_id INT AUTO_INCREMENT PRIMARY KEY,
  panel_id INT NOT NULL,
  changed_by INT NOT NULL,
  action_type ENUM('CREATED', 'UPDATED', 'ENDED') NOT NULL,
  old_person_id INT NULL,
  new_person_id INT NULL,
  old_role_title VARCHAR(40) NULL,
  new_role_title VARCHAR(40) NULL,
  old_term_label VARCHAR(60) NULL,
  new_term_label VARCHAR(60) NULL,
  old_term_start DATE NULL,
  new_term_start DATE NULL,
  old_term_end DATE NULL,
  new_term_end DATE NULL,
  reason VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_schema_plog_panel
    FOREIGN KEY (panel_id) REFERENCES Panel_History(panel_id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_schema_plog_actor
    FOREIGN KEY (changed_by) REFERENCES Person(person_id)
    ON DELETE RESTRICT,
  INDEX idx_plog_panel (panel_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
