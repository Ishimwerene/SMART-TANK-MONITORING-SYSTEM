-- ============================================================
-- Missing tables required by the dashboard (view_temp.php)
-- Run this in phpMyAdmin or MySQL CLI against the sensor_data DB
-- ============================================================

USE `sensor_data`;

-- Valve toilet status (tracks toilet line valve state)
CREATE TABLE IF NOT EXISTS `valve_toilet_status` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `state` varchar(10) NOT NULL DEFAULT 'OFF',
  `numeric_state` tinyint(1) DEFAULT 0,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Insert default row so id=1 always exists
INSERT IGNORE INTO `valve_toilet_status` (`id`, `state`, `numeric_state`) VALUES (1, 'OFF', 0);

-- Valve kitchen status (tracks kitchen/hostel line valve state)
CREATE TABLE IF NOT EXISTS `valve_kitchen_status` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `state` varchar(10) NOT NULL DEFAULT 'OFF',
  `numeric_state` tinyint(1) DEFAULT 0,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Insert default row so id=1 always exists
INSERT IGNORE INTO `valve_kitchen_status` (`id`, `state`, `numeric_state`) VALUES (1, 'OFF', 0);

-- Users table (required for login and admin dashboard)
CREATE TABLE IF NOT EXISTS `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `full_name` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL UNIQUE,
  `email` varchar(100) NOT NULL DEFAULT '',
  `password` varchar(255) NOT NULL,
  `role` enum('admin','staff','maintenance') NOT NULL DEFAULT 'staff',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
