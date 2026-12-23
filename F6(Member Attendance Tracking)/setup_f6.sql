-- Setup SQL for Feature 6: Member Attendance Tracking
-- Reuses existing Club, Person (members), and Event tables — no duplicate Member or Event tables!
-- Safe for a fresh database or existing club_management_db (CREATE TABLE IF NOT EXISTS, InnoDB).
-- NOTE: No fictional attendance records are inserted.

CREATE DATABASE IF NOT EXISTS club_management_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE club_management_db;

-- Shared portal tables (created only if missing; matches F2, F3, F4, F5, F7, F8, setup_portal.sql)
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
  CONSTRAINT fk_f6_person_club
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
  CONSTRAINT fk_f6_event_club
    FOREIGN KEY (club_id) REFERENCES Club(club_id)
    ON DELETE CASCADE,
  INDEX idx_event_club_status (club_id, status),
  INDEX idx_event_date (event_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Feature 6 Table: Attendance (links existing Event and Person records)
-- Composite PRIMARY KEY (event_id, person_id) guarantees a member can only be
-- recorded ONCE per event.
CREATE TABLE IF NOT EXISTS Attendance (
  event_id INT NOT NULL,
  person_id INT NOT NULL,
  marked_by INT NULL,
  marked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (event_id, person_id),
  CONSTRAINT fk_att_event
    FOREIGN KEY (event_id) REFERENCES Event(event_id)
    ON DELETE CASCADE,
  CONSTRAINT fk_att_person
    FOREIGN KEY (person_id) REFERENCES Person(person_id)
    ON DELETE CASCADE,
  CONSTRAINT fk_att_marked_by
    FOREIGN KEY (marked_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  INDEX idx_att_person (person_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
