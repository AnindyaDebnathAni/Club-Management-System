-- Complete Setup SQL for Feature 8: Expense & Receipt Tracking
-- Safe for a fresh database (uses CREATE DATABASE/TABLE IF NOT EXISTS).
-- If you ALREADY imported F2(Budget Requests)/db_budget_request.sql earlier,
-- run migrate_f8_existing_expense.sql as well to add the new columns to Expense.

CREATE DATABASE IF NOT EXISTS club_management_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE club_management_db;

-- Shared portal tables (created only if missing; matches F2, F5, F7)
CREATE TABLE IF NOT EXISTS Club (
  club_id INT AUTO_INCREMENT PRIMARY KEY,
  club_name VARCHAR(150) NOT NULL UNIQUE,
  description TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Person (
  person_id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(80) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name VARCHAR(150) NOT NULL,
  email VARCHAR(150) NULL,
  role ENUM('CLUB_MEMBER', 'OCA_STAFF') NOT NULL DEFAULT 'CLUB_MEMBER',
  club_id INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_f8_person_club
    FOREIGN KEY (club_id) REFERENCES Club(club_id)
    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Event (
  event_id INT AUTO_INCREMENT PRIMARY KEY,
  club_id INT NOT NULL,
  title VARCHAR(200) NOT NULL,
  description TEXT NULL,
  event_date DATE NOT NULL,
  start_time TIME NULL,
  end_time TIME NULL,
  venue VARCHAR(150) NULL,
  status VARCHAR(40) NOT NULL DEFAULT 'Pending',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_f8_event_club
    FOREIGN KEY (club_id) REFERENCES Club(club_id)
    ON DELETE CASCADE,
  INDEX idx_event_club_status (club_id, status),
  INDEX idx_event_date (event_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
  CONSTRAINT fk_f8_budget_event
    FOREIGN KEY (event_id) REFERENCES Event(event_id)
    ON DELETE CASCADE,
  INDEX idx_budget_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Extended Expense table (reuses F2's existing table name and keys).
-- entry_type = 'PLANNED' preserves F2 budget line items;
-- entry_type = 'ACTUAL' identifies real expenses tracked by Feature 8.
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
  CONSTRAINT fk_expense_budget
    FOREIGN KEY (budget_id) REFERENCES Budget_Request(budget_id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_expense_created_by
    FOREIGN KEY (created_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  CONSTRAINT fk_expense_updated_by
    FOREIGN KEY (updated_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  CONSTRAINT fk_expense_voided_by
    FOREIGN KEY (voided_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  CONSTRAINT fk_expense_receipt_by
    FOREIGN KEY (receipt_uploaded_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  INDEX idx_expense_budget (budget_id),
  INDEX idx_expense_budget_actual (budget_id, entry_type, is_voided),
  INDEX idx_expense_date (expense_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Lightweight edit/correction history for actual expense records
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
  CONSTRAINT fk_exp_audit_expense
    FOREIGN KEY (expense_id) REFERENCES Expense(expense_id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_exp_audit_person
    FOREIGN KEY (changed_by) REFERENCES Person(person_id)
    ON DELETE RESTRICT,
  INDEX idx_exp_audit_expense (expense_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
