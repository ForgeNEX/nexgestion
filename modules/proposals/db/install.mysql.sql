CREATE TABLE IF NOT EXISTS `proposals` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `proposal_id` VARCHAR(50) UNIQUE NOT NULL,
  `client_id` INT NULL,
  `lead_id` INT NULL,
  `client_name` VARCHAR(100) NOT NULL,
  `client_email` VARCHAR(100) NOT NULL,
  `subject` VARCHAR(255) NOT NULL,
  `template_name` VARCHAR(100) NULL,
  `ai_prompt` TEXT NULL,
  `total_amount` DECIMAL(10,2) DEFAULT 0.00,
  `sent_by` VARCHAR(100) NOT NULL,
  `content_html` MEDIUMTEXT,
  `status` ENUM('sent', 'accepted', 'rejected', 'reviewing', 'payment_sent') DEFAULT 'sent',
  `sent_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `concepts` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(255) NOT NULL,
  `description` TEXT NULL,
  `price` DECIMAL(10,2) DEFAULT 0.00,
  `is_product` TINYINT(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO core_media_collections (slug, name, module_slug, entity_type_prefix, default_entity_id, is_active)
SELECT 'proposals', 'Propuestas', 'proposals', 'proposal_', 1, 1
WHERE NOT EXISTS (
  SELECT 1 FROM core_media_collections WHERE slug = 'proposals'
);
