ALTER TABLE clients
    ADD COLUMN IF NOT EXISTS latitude DECIMAL(10,7) NULL AFTER province,
    ADD COLUMN IF NOT EXISTS longitude DECIMAL(10,7) NULL AFTER latitude;

CREATE INDEX idx_clients_lat_lng ON clients (latitude, longitude);
