ALTER TABLE `work_route_plan_points`
  ADD COLUMN `marker_icon` VARCHAR(40) NULL AFTER `sort_order`,
  ADD COLUMN `marker_color` VARCHAR(7) NULL AFTER `marker_icon`;

