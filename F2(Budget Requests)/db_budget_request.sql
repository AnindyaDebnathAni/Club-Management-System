-- Complete SQL Setup for Feature 2: Budget Requests
-- Safe to run on a fresh database (uses CREATE DATABASE/TABLE IF NOT EXISTS).

CREATE DATABASE IF NOT EXISTS club_management_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE club_management_db;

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
  CONSTRAINT fk_person_club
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
  CONSTRAINT fk_event_club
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
  CONSTRAINT fk_budget_event
    FOREIGN KEY (event_id) REFERENCES Event(event_id)
    ON DELETE CASCADE,
  CONSTRAINT fk_budget_submitted_by
    FOREIGN KEY (submitted_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  CONSTRAINT fk_budget_reviewed_by
    FOREIGN KEY (reviewed_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  INDEX idx_budget_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Expense (
  expense_id INT AUTO_INCREMENT PRIMARY KEY,
  budget_id INT NOT NULL,
  expense_no INT NOT NULL,
  category VARCHAR(100) NOT NULL DEFAULT 'General',
  description VARCHAR(255) NOT NULL,
  quantity INT NOT NULL DEFAULT 1,
  unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  receipt_file VARCHAR(255) NULL,
  expense_date DATE NULL,
  CONSTRAINT fk_expense_budget
    FOREIGN KEY (budget_id) REFERENCES Budget_Request(budget_id)
    ON DELETE CASCADE,
  INDEX idx_expense_budget (budget_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
  CONSTRAINT fk_history_budget
    FOREIGN KEY (budget_id) REFERENCES Budget_Request(budget_id)
    ON DELETE CASCADE,
  CONSTRAINT fk_history_person
    FOREIGN KEY (changed_by) REFERENCES Person(person_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
