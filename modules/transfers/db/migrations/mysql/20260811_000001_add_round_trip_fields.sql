ALTER TABLE mod_transfers_reservations
    ADD COLUMN trip_type VARCHAR(20) NOT NULL DEFAULT 'one-way' AFTER destination_text,
    ADD COLUMN return_origin_text VARCHAR(190) NULL AFTER trip_type,
    ADD COLUMN return_destination_text VARCHAR(190) NULL AFTER return_origin_text,
    ADD COLUMN return_date DATE NULL AFTER travel_time,
    ADD COLUMN return_time TIME NULL AFTER return_date,
    ADD COLUMN return_start_at DATETIME NULL AFTER end_at,
    ADD COLUMN return_end_at DATETIME NULL AFTER return_start_at,
    ADD COLUMN origin_reference VARCHAR(255) NULL AFTER return_end_at,
    ADD COLUMN destination_reference VARCHAR(255) NULL AFTER origin_reference,
    ADD COLUMN return_origin_reference VARCHAR(255) NULL AFTER destination_reference,
    ADD COLUMN return_destination_reference VARCHAR(255) NULL AFTER return_origin_reference;
