CREATE TABLE IF NOT EXISTS "work_route_plans" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "plan_date" DATE NOT NULL UNIQUE,
  "title" VARCHAR(160) NOT NULL,
  "notes" TEXT NULL,
  "created_by" INTEGER NOT NULL,
  "created_at" DATETIME DEFAULT CURRENT_TIMESTAMP,
  "updated_at" DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS "work_route_plan_points" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "plan_id" INTEGER NOT NULL,
  "client_id" INTEGER NULL,
  "title" VARCHAR(180) NOT NULL,
  "address" VARCHAR(255) NULL,
  "lat" REAL NOT NULL,
  "lng" REAL NOT NULL,
  "priority" VARCHAR(20) NOT NULL DEFAULT 'medium',
  "status" VARCHAR(20) NOT NULL DEFAULT 'pending',
  "assignee_user_id" INTEGER NULL,
  "sort_order" INTEGER NOT NULL DEFAULT 0,
  "completed_at" DATETIME NULL,
  "completed_by" INTEGER NULL,
  "created_at" DATETIME DEFAULT CURRENT_TIMESTAMP,
  "updated_at" DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS "idx_wrpp_plan" ON "work_route_plan_points" ("plan_id");
CREATE INDEX IF NOT EXISTS "idx_wrpp_status" ON "work_route_plan_points" ("status");
CREATE INDEX IF NOT EXISTS "idx_wrpp_assignee" ON "work_route_plan_points" ("assignee_user_id");

ALTER TABLE "work_reports" ADD COLUMN "plan_point_id" INTEGER NULL;
