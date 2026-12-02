ALTER TABLE `work_route_plans`
  DROP INDEX `uq_work_route_plans_date`;

ALTER TABLE `work_route_plans`
  ADD COLUMN `status` ENUM('draft','assigned','in_progress','under_review','closed','cancelled') NOT NULL DEFAULT 'draft' AFTER `notes`,
  ADD COLUMN `execution_outcome` ENUM('completed','follow_up','blocked','rescheduled','cancelled') NULL AFTER `status`;

CREATE INDEX `idx_wrp_date_status` ON `work_route_plans` (`plan_date`, `status`);

CREATE TABLE IF NOT EXISTS `work_route_plan_members` (
  `plan_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`plan_id`, `user_id`),
  KEY `idx_wrpm_user_plan` (`user_id`, `plan_id`),
  CONSTRAINT `fk_wrpm_plan` FOREIGN KEY (`plan_id`) REFERENCES `work_route_plans`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_wrpm_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `work_route_form_assignments` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `plan_id` INT UNSIGNED NOT NULL,
  `point_id` INT UNSIGNED NULL,
  `template_id` INT UNSIGNED NOT NULL,
  `scope` ENUM('task','point') NOT NULL DEFAULT 'task',
  `required` TINYINT(1) NOT NULL DEFAULT 1,
  `template_name_snapshot` VARCHAR(160) NOT NULL,
  `structure_json_snapshot` LONGTEXT NOT NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_wrfa_plan_scope` (`plan_id`, `scope`),
  KEY `idx_wrfa_point` (`point_id`),
  CONSTRAINT `fk_wrfa_plan` FOREIGN KEY (`plan_id`) REFERENCES `work_route_plans`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_wrfa_point` FOREIGN KEY (`point_id`) REFERENCES `work_route_plan_points`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_wrfa_template` FOREIGN KEY (`template_id`) REFERENCES `work_report_templates`(`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_wrfa_created_by` FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `work_route_form_deliveries` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `form_assignment_id` INT UNSIGNED NOT NULL,
  `submitted_by` INT UNSIGNED NULL,
  `status` ENUM('draft','submitted','returned','approved') NOT NULL DEFAULT 'draft',
  `outcome` ENUM('completed','follow_up','blocked','rescheduled','cancelled') NULL,
  `outcome_note` TEXT NULL,
  `data_json` LONGTEXT NULL,
  `returned_note` TEXT NULL,
  `reviewed_by` INT UNSIGNED NULL,
  `reviewed_at` DATETIME NULL,
  `submitted_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_wrfd_assignment` (`form_assignment_id`),
  KEY `idx_wrfd_status_updated` (`status`, `updated_at`),
  KEY `idx_wrfd_submitted_by` (`submitted_by`),
  CONSTRAINT `fk_wrfd_assignment` FOREIGN KEY (`form_assignment_id`) REFERENCES `work_route_form_assignments`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_wrfd_submitted_by` FOREIGN KEY (`submitted_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_wrfd_reviewed_by` FOREIGN KEY (`reviewed_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
