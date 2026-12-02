-- Cada operario conserva su propia entrega para una misma asignación.
ALTER TABLE `work_route_form_deliveries`
  DROP INDEX `uq_wrfd_assignment`,
  ADD UNIQUE KEY `uq_wrfd_assignment_member` (`form_assignment_id`, `submitted_by`);
