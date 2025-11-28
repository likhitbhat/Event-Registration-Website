-- FESDMIT consolidated dump
-- Run on MySQL/MariaDB. Example: mysql -u root -p < fesdmit_full_dump.sql

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

-- Create database and use it
CREATE DATABASE IF NOT EXISTS `fesdmit`;
USE `fesdmit`;
SET FOREIGN_KEY_CHECKS = 0;

-- Drop tables if they exist (order chosen to avoid FK conflicts on restore)
DROP TABLE IF EXISTS `payments`;
DROP TABLE IF EXISTS `event_registrations`;
DROP TABLE IF EXISTS `winners`;
DROP TABLE IF EXISTS `event_results`;
DROP TABLE IF EXISTS `photo_albums`;
DROP TABLE IF EXISTS `events`;
DROP TABLE IF EXISTS `feedback`;
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `organizer_applications`;
DROP TABLE IF EXISTS `system_audit_logs`;
DROP TABLE IF EXISTS `contact_messages`;
DROP TABLE IF EXISTS `sponsors`;
DROP TABLE IF EXISTS `system_settings`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `login_history`;

-- Users table
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','organizer','student') NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `college` varchar(100) DEFAULT NULL,
  `profile_image` varchar(255) DEFAULT NULL,
  `status` enum('pending','approved','rejected','banned') DEFAULT 'pending',
  `email_verified` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  KEY `idx_email` (`email`),
  KEY `idx_role` (`role`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- System settings table
CREATE TABLE `system_settings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `description` text DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `setting_key` (`setting_key`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Contact messages
CREATE TABLE `contact_messages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `sender_name` varchar(255) NOT NULL,
  `sender_email` varchar(255) NOT NULL,
  `subject` varchar(255) DEFAULT NULL,
  `message` text NOT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `received_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Categories lookup table
CREATE TABLE `categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `slug` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_slug` (`slug`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Seed categories
INSERT INTO `categories` (`id`,`name`,`slug`,`description`,`is_active`,`created_at`) VALUES
(1, 'Technical', 'technical', 'Technical events and competitions', 1, '2025-01-01 00:00:00'),
(2, 'Cultural', 'cultural', 'Cultural events and performances', 1, '2025-01-01 00:00:00'),
(3, 'Sports', 'sports', 'Sports and athletics events', 1, '2025-01-01 00:00:00'),
(4, 'Workshop', 'workshop', 'Hands-on workshops and training', 1, '2025-01-01 00:00:00'),
(5, 'Seminar', 'seminar', 'Talks and seminars', 1, '2025-01-01 00:00:00'),
(6, 'Competition', 'competition', 'Various competitions', 1, '2025-01-01 00:00:00');

-- Events table
CREATE TABLE `events` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(200) NOT NULL,
  `description` text DEFAULT NULL,
  `category_id` int(11) NOT NULL,
  `event_date` date NOT NULL,
  `event_time` time NOT NULL,
  `end_date` date DEFAULT NULL,
  `end_time` time DEFAULT NULL,
  `venue` varchar(200) NOT NULL,
  `max_participants` int(11) DEFAULT NULL,
  `current_participants` int(11) DEFAULT 0,
  `registration_fee` decimal(10,2) DEFAULT 0.00,
  `image_url` varchar(255) DEFAULT NULL,
  `status` enum('draft','pending','approved','rejected','completed','cancelled') DEFAULT 'draft',
  `organizer_id` int(11) NOT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `created_by` (`created_by`),
  KEY `idx_category` (`category_id`),
  KEY `idx_event_date` (`event_date`),
  KEY `idx_status` (`status`),
  KEY `idx_organizer` (`organizer_id`),
  CONSTRAINT `events_ibfk_3` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `events_ibfk_1` FOREIGN KEY (`organizer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `events_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Event registrations
CREATE TABLE `event_registrations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `event_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `registration_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `payment_status` enum('pending','paid','failed','refunded') DEFAULT 'pending',
  `approval_status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `registration_fee` decimal(10,2) DEFAULT NULL,
  `payment_amount` decimal(10,2) DEFAULT NULL,
  `payment_id` varchar(100) DEFAULT NULL,
  `attendance_status` enum('absent','present') DEFAULT 'absent',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_event_student` (`event_id`,`student_id`),
  KEY `idx_payment_status` (`payment_status`),
  KEY `idx_student` (`student_id`),
  CONSTRAINT `event_registrations_ibfk_1` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE,
  CONSTRAINT `event_registrations_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Event results
CREATE TABLE `event_results` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `event_id` int(11) NOT NULL,
  `place` int(11) NOT NULL,
  `participant_name` varchar(255) NOT NULL,
  `prize_details` varchar(255) DEFAULT NULL,
  `recorded_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `event_id` (`event_id`),
  CONSTRAINT `event_results_ibfk_1` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Feedback
CREATE TABLE `feedback` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `event_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `rating` int(11) DEFAULT NULL CHECK (`rating` >= 1 and `rating` <= 5),
  `comments` text DEFAULT NULL,
  `submitted_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_event_student_feedback` (`event_id`,`student_id`),
  KEY `student_id` (`student_id`),
  KEY `idx_event_id` (`event_id`),
  KEY `idx_rating` (`rating`),
  CONSTRAINT `feedback_ibfk_1` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE,
  CONSTRAINT `feedback_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Notifications
CREATE TABLE `notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `title` varchar(200) NOT NULL,
  `message` text NOT NULL,
  `type` enum('info','success','warning','error') DEFAULT 'info',
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_is_read` (`is_read`),
  CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Organizer applications
CREATE TABLE `organizer_applications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `application_text` text DEFAULT NULL,
  `status` enum('pending','approved','rejected') DEFAULT 'pending',
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `admin_notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `reviewed_by` (`reviewed_by`),
  KEY `idx_status` (`status`),
  CONSTRAINT `organizer_applications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `organizer_applications_ibfk_2` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Payments table
CREATE TABLE `payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `registration_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_method` enum('card','upi','netbanking','wallet') NOT NULL,
  `transaction_id` varchar(100) DEFAULT NULL,
  `status` enum('pending','success','failed','refunded') DEFAULT 'pending',
  `payment_date` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `transaction_id` (`transaction_id`),
  KEY `registration_id` (`registration_id`),
  KEY `student_id` (`student_id`),
  KEY `idx_transaction_id` (`transaction_id`),
  KEY `idx_status` (`status`),
  CONSTRAINT `payments_ibfk_1` FOREIGN KEY (`registration_id`) REFERENCES `event_registrations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `payments_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Photo albums
CREATE TABLE `photo_albums` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `event_id` int(11) DEFAULT NULL,
  `album_year` int(11) DEFAULT NULL,
  `cover_image_url` varchar(255) DEFAULT 'placeholder.jpg',
  `description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `event_id` (`event_id`),
  CONSTRAINT `photo_albums_ibfk_1` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Sponsors
CREATE TABLE `sponsors` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `tier` enum('Platinum','Gold','Silver','Bronze') NOT NULL,
  `description` text DEFAULT NULL,
  `logo_url` varchar(255) DEFAULT 'placeholder_logo.png',
  `website` varchar(255) DEFAULT NULL,
  `contact_email` varchar(100) DEFAULT NULL,
  `contact_phone` varchar(50) DEFAULT NULL,
  `joined_date` date DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- System audit logs
CREATE TABLE `system_audit_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `action_type` enum('LOGIN','LOGOUT','USER_CREATE','USER_STATUS_CHANGE','EVENT_SUBMIT','EVENT_APPROVE','EVENT_REJECT','SETTINGS_UPDATE','DB_BACKUP','DB_RESTORE','OTHER') NOT NULL,
  `target_id` int(11) DEFAULT NULL,
  `log_message` text NOT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `severity` enum('INFO','WARN','CRITICAL') DEFAULT 'INFO',
  `timestamp` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Winners
CREATE TABLE `winners` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `event_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `position` enum('first','second','third','participant') NOT NULL,
  `prize_details` text DEFAULT NULL,
  `announced_by` int(11) NOT NULL,
  `announced_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_event_position` (`event_id`,`position`),
  KEY `student_id` (`student_id`),
  KEY `announced_by` (`announced_by`),
  KEY `idx_event_id` (`event_id`),
  CONSTRAINT `winners_ibfk_1` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE,
  CONSTRAINT `winners_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `winners_ibfk_3` FOREIGN KEY (`announced_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Login history (added because code inserts to it)
CREATE TABLE `login_history` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `user_email` varchar(100) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(500) DEFAULT NULL,
  `status` enum('success','failed') NOT NULL,
  `login_time` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`),
  CONSTRAINT `login_history_fk_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- Insert sample and backup data (as found in repository backups)

-- Users (sample)
INSERT INTO `users` (`id`,`name`,`email`,`password`,`role`,`phone`,`college`,`profile_image`,`status`,`email_verified`,`created_at`,`updated_at`) VALUES
('1', 'System Admin', 'admin@fesdmit.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', NULL, 'FESDMIT College', NULL, 'approved', '0', '2025-11-19 21:21:51', '2025-11-19 21:21:51'),
('2', 'Likhit Bhat', 'lakkibhat297@gmail.com', '$2y$10$uaxTKRW4va7zE6qrMcBRverkiuGC.htT7BcKynfUISCUyFN7KIUZy', 'student', '9113872294', 'SDMIT UJIRE', NULL, 'approved', '0', '2025-11-20 09:29:24', '2025-11-20 09:29:24'),
('3', 'Tejaswi Bhat', '23c18@sdmit.in', '$2y$10$7k9myDZnjLvTD4RRTJnAh.fik/Eltfg1Q4IIVisiZhqnr7YDKpYtS', 'organizer', NULL, 'SDMIT UJIRE', NULL, 'approved', '0', '2025-11-20 15:46:32', '2025-11-20 15:46:32');

-- System settings
INSERT INTO `system_settings` (`id`,`setting_key`,`setting_value`,`description`,`updated_at`) VALUES
('1', 'site_name', 'FESdmiT', 'Website Name', '2025-11-20 15:00:43'),
('2', 'site_description', 'Fest Event Management System', 'Website Description', '2025-11-19 21:21:51'),
('3', 'admin_email', 'admin@fesdmit.com', 'Admin Contact Email', '2025-11-19 21:21:51'),
('4', 'max_event_images_size', '5242880', 'Maximum event image size in bytes (5MB)', '2025-11-19 21:21:51'),
('5', 'registration_open', '1', 'Whether event registration is open globally', '2025-11-19 21:21:51');

-- Events (from backup)
INSERT INTO `events` (`id`,`title`,`description`,`category_id`,`event_date`,`event_time`,`end_date`,`end_time`,`venue`,`max_participants`,`current_participants`,`registration_fee`,`image_url`,`status`,`organizer_id`,`created_by`,`created_at`,`updated_at`) VALUES
('1', 'Code War Finals', 'The ultimate coding challenge for inter-college bragging rights.', '1', '2026-05-10', '10:00:00', NULL, NULL, 'Computer Lab 301', '50', '0', '50.00', NULL, 'approved', '1', '1', '2025-11-20 09:37:19', '2025-11-20 10:09:08'),
('2', 'Dance Mania', 'Solo and group dance competition showcasing various styles.', '2', '2026-05-15', '18:00:00', NULL, NULL, 'Main Auditorium', '100', '1', '0.00', NULL, 'approved', '1', '1', '2025-11-20 09:37:19', '2025-11-20 10:09:37'),
('3', 'Marketing Workshop', 'Learn digital marketing strategies from industry experts.', '4', '2026-05-20', '14:00:00', NULL, NULL, 'Seminar Hall B', '30', '0', '150.00', NULL, 'approved', '1', '1', '2025-11-20 09:37:19', '2025-11-20 09:37:19');

-- Event registrations
INSERT INTO `event_registrations` (`id`,`event_id`,`student_id`,`registration_date`,`payment_status`,`approval_status`,`registration_fee`,`payment_amount`,`payment_id`,`attendance_status`,`created_at`) VALUES
('3', '2', '2', '2025-11-20 10:09:37', 'pending', 'pending', '0.00', '0.00', NULL, 'absent', '2025-11-20 10:09:37');

-- Event results
INSERT INTO `event_results` (`id`,`event_id`,`place`,`participant_name`,`prize_details`,`recorded_at`) VALUES
('1', '1', '1', 'Team Cipher', NULL, '2025-11-20 11:26:56'),
('2', '1', '2', 'The Algo-Rhythms', NULL, '2025-11-20 11:26:56'),
('3', '1', '3', 'Bug Busters', NULL, '2025-11-20 11:26:56'),
('4', '2', '1', 'Project Annihilation', NULL, '2025-11-20 11:26:56'),
('5', '2', '2', 'Steel Carnage', NULL, '2025-11-20 11:26:56'),
('6', '3', '1', 'Circuit Breakers', NULL, '2025-11-20 11:26:56');

-- Feedback (no sample rows in backup beyond schema)

-- Notifications (no initial rows in backup file)

-- Organizer applications
INSERT INTO `organizer_applications` (`id`,`user_id`,`application_text`,`status`,`reviewed_by`,`reviewed_at`,`admin_notes`,`created_at`,`updated_at`) VALUES
('1', '3', 'Approved automatically by Admin Add User form.', 'approved', '1', '2025-11-20 15:46:32', NULL, '2025-11-20 15:46:32', '2025-11-20 15:46:32');

-- Payments (no initial rows in backup beyond schema)

-- Photo albums
INSERT INTO `photo_albums` (`id`,`title`,`event_id`,`album_year`,`cover_image_url`,`description`,`created_at`) VALUES
('1', 'Hackathon Highlights', '1', '2024', 'placeholder.jpg', 'The 24-hour coding marathon and final presentations.', '2025-11-20 13:12:14'),
('2', 'Cultural Night 2024', '2', '2024', 'placeholder.jpg', 'Moments from the grand dance and music performances.', '2025-11-20 13:12:14'),
('3', 'Sports Meet Finals', '3', '2024', 'placeholder.jpg', 'Action shots from the final sports competition day.', '2025-11-20 13:12:14');

-- Sponsors
INSERT INTO `sponsors` (`id`,`name`,`tier`,`description`,`logo_url`,`website`,`contact_email`,`contact_phone`,`joined_date`,`is_active`) VALUES
('1', 'TechCorp International', 'Platinum', 'Leading global technology solutions provider specializing in enterprise software and cloud infrastructure.', 'platinum_techcorp.jpg', 'http://techcorp.com', 'contact@techcorp.com', '+1 (555) 123-4567', '2025-01-10', '1'),
('2', 'InnovateSoft', 'Platinum', 'Pioneering software innovation with cutting-edge development tools and AI-powered solutions.', 'platinum_innovatesoft.jpg', 'http://innovatesoft.com', 'hello@innovatesoft.com', '+1 (555) 234-5678', '2025-02-15', '1'),
('3', 'NextGen Electronics', 'Platinum', 'Revolutionary electronics manufacturing with focus on sustainable and smart technologies.', 'platinum_nextgen.jpg', 'http://nextgen.com', 'info@nextgenelectronics.com', '+1 (555) 345-6789', '2025-03-20', '1'),
('4', 'Future Systems Inc.', 'Gold', 'Providing next-generation networking hardware and security services.', 'gold_futuresys.jpg', 'http://futuresys.com', 'sales@futuresys.com', '+1 (555) 456-7890', '2025-04-01', '1'),
('5', 'Creative Media Hub', 'Silver', 'Digital marketing and content creation agency supporting local talent.', 'silver_mediahub.jpg', 'http://mediahub.com', 'media@mediahub.com', '+1 (555) 567-8901', '2025-05-10', '1');

-- System audit logs
INSERT INTO `system_audit_logs` (`id`,`user_id`,`action_type`,`target_id`,`log_message`,`ip_address`,`severity`,`timestamp`) VALUES
('1', '1', 'USER_STATUS_CHANGE', '3', 'Admin approved Organizer ID 3 (John Doe).', NULL, 'CRITICAL', '2025-11-20 16:19:03'),
('2', '1', 'EVENT_APPROVE', '101', 'Admin approved Event ID 101 (Code Hackathon).', NULL, 'CRITICAL', '2025-11-20 16:19:03'),
('3', '5', 'LOGIN', '5', 'User Alice Student logged in successfully.', NULL, 'INFO', '2025-11-20 16:19:03'),
('4', '1', 'SETTINGS_UPDATE', NULL, 'Updated site_name from FESdmIT 2024 to FESdmIT 2025.', NULL, 'WARN', '2025-11-20 16:19:03'),
('5', '1', 'DB_BACKUP', NULL, 'Database backup initiated and completed successfully.', NULL, 'INFO', '2025-11-20 16:19:03');

-- Winners (no sample rows beyond schema in some backups; leave empty unless you want to insert)
-- INSERT ... for winners if you have data.

COMMIT;
SET FOREIGN_KEY_CHECKS = 1;