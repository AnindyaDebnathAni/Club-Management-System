-- Setup SQL for Feature 4: Sponsor Tracking
-- Safe for a fresh database or existing club_management_db (CREATE TABLE IF NOT EXISTS, InnoDB).
-- Uses a proper many-to-many junction table (Event_Sponsor) between Sponsor and Event.
-- NOTE: No fictional sponsors or event links are inserted.

CREATE DATABASE IF NOT EXISTS club_management_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE club_management_db;

-- Shared portal tables (created only if missing; matches F2, F3, F5, F7, F8, setup_portal.sql)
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
  CONSTRAINT fk_f4_person_club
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
  CONSTRAINT fk_f4_event_club
    FOREIGN KEY (club_id) REFERENCES Club(club_id)
    ON DELETE CASCADE,
  INDEX idx_event_club_status (club_id, status),
  INDEX idx_event_date (event_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Feature 4 Table 1: Club-owned external sponsor records
-- Note: sponsor_name is NOT globally unique so multiple clubs can record the same
-- organisation independently with different contacts or agreements.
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
  CONSTRAINT fk_sponsor_club
    FOREIGN KEY (club_id) REFERENCES Club(club_id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_sponsor_created_by
    FOREIGN KEY (created_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  CONSTRAINT fk_sponsor_updated_by
    FOREIGN KEY (updated_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  INDEX idx_sponsor_club_name (club_id, sponsor_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Feature 4 Table 2: Many-to-many junction table between Event and Sponsor
-- Composite PRIMARY KEY (event_id, sponsor_id) prevents duplicate links.
-- Removing a link or deleting a sponsor NEVER deletes the Event itself (and vice versa).
CREATE TABLE IF NOT EXISTS Event_Sponsor (
  event_id INT NOT NULL,
  sponsor_id INT NOT NULL,
  linked_by INT NULL,
  linked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (event_id, sponsor_id),
  CONSTRAINT fk_es_event
    FOREIGN KEY (event_id) REFERENCES Event(event_id)
    ON DELETE CASCADE,
  CONSTRAINT fk_es_sponsor
    FOREIGN KEY (sponsor_id) REFERENCES Sponsor(sponsor_id)
    ON DELETE CASCADE,
  CONSTRAINT fk_es_linked_by
    FOREIGN KEY (linked_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  INDEX idx_es_sponsor (sponsor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
