CREATE TABLE IF NOT EXISTS `work_route_plans` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `plan_date` DATE NOT NULL,
  `title` VARCHAR(160) NOT NULL,
  `notes` TEXT NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_work_route_plans_date` (`plan_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `work_route_plan_points` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `plan_id` INT UNSIGNED NOT NULL,
  `client_id` INT UNSIGNED NULL,
  `title` VARCHAR(180) NOT NULL,
  `address` VARCHAR(255) NULL,
  `lat` DECIMAL(10,7) NOT NULL,
  `lng` DECIMAL(10,7) NOT NULL,
  `priority` ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
  `status` ENUM('pending','assigned','in_progress','completed','blocked') NOT NULL DEFAULT 'pending',
  `assignee_user_id` INT UNSIGNED NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `completed_at` DATETIME NULL,
  `completed_by` INT UNSIGNED NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_wrpp_plan` (`plan_id`),
  KEY `idx_wrpp_status` (`status`),
  KEY `idx_wrpp_assignee` (`assignee_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE `work_reports`
  ADD COLUMN `plan_point_id` INT UNSIGNED NULL AFTER `user_id`;
