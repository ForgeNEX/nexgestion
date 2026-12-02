ALTER TABLE work_route_plans ADD COLUMN client_id INTEGER NULL;
CREATE INDEX IF NOT EXISTS idx_wrp_client_date ON work_route_plans (client_id, plan_date);
