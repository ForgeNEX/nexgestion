ALTER TABLE clients ADD COLUMN latitude REAL;
ALTER TABLE clients ADD COLUMN longitude REAL;

CREATE INDEX IF NOT EXISTS idx_clients_lat_lng ON clients (latitude, longitude);
