-- Setup SQL for Feature 5: Post-Event Reports
-- Safe to run on an existing club_management_db or a fresh database.
-- Does NOT drop or overwrite existing tables or data.

CREATE DATABASE IF NOT EXISTS club_management_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE club_management_db;

-- Shared portal tables (created only if they do not exist yet)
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
  CONSTRAINT fk_f5_person_club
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
  CONSTRAINT fk_f5_event_club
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
  CONSTRAINT fk_f5_budget_event
    FOREIGN KEY (event_id) REFERENCES Event(event_id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Feature 5 Tables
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
  CONSTRAINT fk_report_event
    FOREIGN KEY (event_id) REFERENCES Event(event_id)
    ON DELETE CASCADE,
  CONSTRAINT fk_report_club
    FOREIGN KEY (club_id) REFERENCES Club(club_id)
    ON DELETE CASCADE,
  CONSTRAINT fk_report_submitter
    FOREIGN KEY (submitted_by) REFERENCES Person(person_id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_report_reviewer
    FOREIGN KEY (reviewed_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  INDEX idx_report_club_status (club_id, status),
  INDEX idx_report_status_submitted (status, submitted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Post_Event_Report_Attachment (
  attachment_id INT AUTO_INCREMENT PRIMARY KEY,
  report_id INT NOT NULL,
  original_filename VARCHAR(255) NOT NULL,
  stored_filename VARCHAR(255) NOT NULL UNIQUE,
  mime_type VARCHAR(100) NOT NULL,
  file_size INT UNSIGNED NOT NULL,
  uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_attachment_report
    FOREIGN KEY (report_id) REFERENCES Post_Event_Report(report_id)
    ON DELETE CASCADE,
  INDEX idx_attachment_report (report_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
