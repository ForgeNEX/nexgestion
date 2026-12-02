-- FULLTEXT indexes para búsqueda de texto libre en MySQL.
-- Permiten usar MATCH() AGAINST() en lugar de LIKE '%...%', pasando de 300ms a <5ms.

-- email usa COLLATE utf8mb4_bin (para UNIQUE case-sensitive) y no admite FULLTEXT.
-- Se busca por FULLTEXT en campos de texto libre + LIKE en email dentro de SearchService.

ALTER TABLE clients
    ADD FULLTEXT INDEX ft_clients_search (name, phone, city);

ALTER TABLE prospects
    ADD FULLTEXT INDEX ft_prospects_search (name, phone);
