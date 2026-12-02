ALTER TABLE `work_route_plans`
  ADD COLUMN `client_id` INT UNSIGNED NULL AFTER `notes`,
  ADD KEY `idx_wrp_client_date` (`client_id`, `plan_date`),
  ADD CONSTRAINT `fk_wrp_client` FOREIGN KEY (`client_id`) REFERENCES `clients`(`id`) ON DELETE SET NULL;
