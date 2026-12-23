-- Migration / Setup SQL for Feature 7: Equipment & Resource Booking
-- Safe to run on an existing club_management_db or a fresh database.
-- Uses CREATE TABLE IF NOT EXISTS and InnoDB for transaction & row-locking support.
-- NOTE: No fictional inventory or fictional bookings are inserted.

CREATE DATABASE IF NOT EXISTS club_management_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE club_management_db;

-- Shared portal tables (created only if they do not already exist; matches F2 & F5)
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
  CONSTRAINT fk_f7_person_club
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
  CONSTRAINT fk_f7_event_club
    FOREIGN KEY (club_id) REFERENCES Club(club_id)
    ON DELETE CASCADE,
  INDEX idx_event_club_status (club_id, status),
  INDEX idx_event_date (event_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Feature 7 Table 1: Shared Equipment & Resource Inventory (managed by OCA)
CREATE TABLE IF NOT EXISTS Resource (
  resource_id INT AUTO_INCREMENT PRIMARY KEY,
  resource_name VARCHAR(150) NOT NULL UNIQUE,
  category VARCHAR(100) NOT NULL DEFAULT 'General',
  description TEXT NULL,
  total_quantity INT UNSIGNED NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT chk_resource_qty_positive CHECK (total_quantity >= 1),
  INDEX idx_resource_active_cat (is_active, category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Feature 7 Table 2: Event-to-Resource Bookings & History
-- ON DELETE RESTRICT preserves booking history and blocks orphan records.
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
  CONSTRAINT chk_er_qty_positive CHECK (requested_quantity >= 1),
  CONSTRAINT chk_er_time_range CHECK (end_datetime > start_datetime),
  CONSTRAINT fk_er_event
    FOREIGN KEY (event_id) REFERENCES Event(event_id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_er_resource
    FOREIGN KEY (resource_id) REFERENCES Resource(resource_id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_er_requester
    FOREIGN KEY (requested_by) REFERENCES Person(person_id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_er_reviewer
    FOREIGN KEY (reviewed_by) REFERENCES Person(person_id)
    ON DELETE SET NULL,
  INDEX idx_er_conflict_check (resource_id, status, start_datetime, end_datetime),
  INDEX idx_er_event (event_id),
  INDEX idx_er_status_req (status, requested_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
