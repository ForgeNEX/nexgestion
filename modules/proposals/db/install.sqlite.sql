CREATE TABLE IF NOT EXISTS "proposals" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "proposal_id" VARCHAR(50) UNIQUE NOT NULL,
  "client_id" INTEGER NULL,
  "lead_id" INTEGER NULL,
  "client_name" VARCHAR(100) NOT NULL,
  "client_email" VARCHAR(100) NOT NULL,
  "subject" VARCHAR(255) NOT NULL,
  "template_name" VARCHAR(100) NULL,
  "ai_prompt" TEXT NULL,
  "total_amount" DECIMAL(10,2) DEFAULT 0.00,
  "sent_by" VARCHAR(100) NOT NULL,
  "content_html" TEXT,
  "status" VARCHAR(50) DEFAULT 'sent',
  "sent_at" DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS "concepts" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "title" VARCHAR(255) NOT NULL,
  "description" TEXT NULL,
  "price" DECIMAL(10,2) DEFAULT 0.00,
  "is_product" INTEGER DEFAULT 0
);

INSERT INTO core_media_collections (slug, name, module_slug, entity_type_prefix, default_entity_id, is_active)
SELECT 'proposals', 'Propuestas', 'proposals', 'proposal_', 1, 1
WHERE NOT EXISTS (
  SELECT 1 FROM core_media_collections WHERE slug = 'proposals'
);
