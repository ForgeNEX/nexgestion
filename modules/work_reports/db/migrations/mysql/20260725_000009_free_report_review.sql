ALTER TABLE `work_reports`
  MODIFY `status` ENUM('pending', 'submitted', 'returned', 'approved') NOT NULL DEFAULT 'pending',
  ADD COLUMN `review_note` TEXT NULL AFTER `travel_km`,
  ADD COLUMN `reviewed_by` INT UNSIGNED NULL AFTER `review_note`,
  ADD COLUMN `reviewed_at` DATETIME NULL AFTER `reviewed_by`,
  ADD KEY `idx_wr_review` (`report_kind`, `status`, `reviewed_at`),
  ADD CONSTRAINT `fk_wr_reviewed_by` FOREIGN KEY (`reviewed_by`) REFERENCES `users`(`id`) ON DELETE SET NULL;
