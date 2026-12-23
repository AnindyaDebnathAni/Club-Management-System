-- Setup SQL for Feature 1: Event Proposals (and Event Calendar)
-- Import this file in phpMyAdmin or MySQL before opening the PHP pages.

CREATE DATABASE IF NOT EXISTS club_management_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE club_management_db;

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(80) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name VARCHAR(150) NOT NULL,
  club_name VARCHAR(150) NOT NULL,
  role ENUM('club_member', 'oca') NOT NULL DEFAULT 'club_member',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_proposals (
  id INT AUTO_INCREMENT PRIMARY KEY,
  member_name VARCHAR(150) NOT NULL,
  club_name VARCHAR(150) NOT NULL,
  event_title VARCHAR(200) NOT NULL,
  description TEXT NOT NULL,
  proposed_date DATE NOT NULL,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  venue VARCHAR(150) NOT NULL,
  expected_attendees INT NOT NULL,
  status ENUM('Pending', 'Approved', 'Rejected') NOT NULL DEFAULT 'Pending',
  oca_note TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_event_date (proposed_date),
  INDEX idx_event_status (status),
  INDEX idx_event_club (club_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
