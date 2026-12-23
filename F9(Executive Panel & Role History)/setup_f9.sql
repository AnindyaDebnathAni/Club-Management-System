-- Setup SQL for Feature 9: Executive Panel & Role History
-- Reuses existing Club and Person (member) tables — no duplicate Member or Club tables.
-- Safe for a fresh database or existing club_management_db (CREATE TABLE IF NOT EXISTS, InnoDB).
-- NOTE: No fictional executive panel appointments are inserted.

CREATE DATABASE IF NOT EXISTS club_management_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE club_management_db;

-- Shared portal tables (created only if missing; matches F2-F8 & setup_portal.sql)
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
  CONSTRAINT fk_f9_person_club
    FOREIGN KEY (club_id) REFERENCES Club(club_id)
    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Feature 9 Table 1: Panel_History (links Club and Person with leadership Role and Term)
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
  CONSTRAINT chk_panel_term_dates CHECK (term_end >= term_start),
  CONSTRAINT fk_panel_club
    FOREIGN KEY (club_id) REFERENCES Club(club_id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_panel_person
    FOREIGN KEY (person_id) REFERENCES Person(person_id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_panel_recorded_by
    FOREIGN KEY (recorded_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  CONSTRAINT fk_panel_updated_by
    FOREIGN KEY (updated_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  UNIQUE KEY uq_club_person_role_term (club_id, person_id, role_title, term_label),
  INDEX idx_panel_club_term (club_id, term_label),
  INDEX idx_panel_role_dates (club_id, role_title, term_start, term_end),
  INDEX idx_panel_person (person_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Feature 9 Table 2: Traceable audit log for creations, corrections, and ended appointments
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
  CONSTRAINT fk_plog_panel
    FOREIGN KEY (panel_id) REFERENCES Panel_History(panel_id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_plog_actor
    FOREIGN KEY (changed_by) REFERENCES Person(person_id)
    ON DELETE RESTRICT,
  INDEX idx_plog_panel (panel_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
