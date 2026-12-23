-- Migration SQL for databases that ALREADY imported F2(Budget Requests)/db_budget_request.sql
-- Run this ONCE on your existing club_management_db after backing up the database.
-- All existing Expense rows from F2 are preserved automatically with entry_type = 'PLANNED'.

USE club_management_db;

ALTER TABLE Expense
  ADD COLUMN entry_type ENUM('PLANNED', 'ACTUAL') NOT NULL DEFAULT 'PLANNED' AFTER expense_no,
  ADD COLUMN expense_title VARCHAR(180) NULL AFTER entry_type,
  MODIFY COLUMN description VARCHAR(500) NOT NULL,
  ADD COLUMN vendor_name VARCHAR(150) NULL AFTER amount,
  ADD COLUMN notes TEXT NULL AFTER vendor_name,
  ADD COLUMN receipt_original_name VARCHAR(255) NULL AFTER receipt_file,
  ADD COLUMN receipt_stored_name VARCHAR(255) NULL AFTER receipt_original_name,
  ADD COLUMN receipt_mime_type VARCHAR(100) NULL AFTER receipt_stored_name,
  ADD COLUMN receipt_size INT UNSIGNED NULL AFTER receipt_mime_type,
  ADD COLUMN receipt_uploaded_at DATETIME NULL AFTER receipt_size,
  ADD COLUMN receipt_uploaded_by INT NULL AFTER receipt_uploaded_at,
  ADD COLUMN is_voided TINYINT(1) NOT NULL DEFAULT 0 AFTER expense_date,
  ADD COLUMN voided_reason VARCHAR(500) NULL AFTER is_voided,
  ADD COLUMN voided_at DATETIME NULL AFTER voided_reason,
  ADD COLUMN voided_by INT NULL AFTER voided_at,
  ADD COLUMN created_by INT NULL AFTER voided_by,
  ADD COLUMN updated_by INT NULL AFTER created_by,
  ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER updated_by,
  ADD COLUMN updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at,
  ADD INDEX idx_expense_budget_actual (budget_id, entry_type, is_voided),
  ADD INDEX idx_expense_date (expense_date);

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
