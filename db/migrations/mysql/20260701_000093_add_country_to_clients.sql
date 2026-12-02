ALTER TABLE clients
    ADD COLUMN country VARCHAR(120) NOT NULL DEFAULT 'España' AFTER province;

