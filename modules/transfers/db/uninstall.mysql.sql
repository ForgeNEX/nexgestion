DROP TABLE IF EXISTS mod_transfers_blocks;
DROP TABLE IF EXISTS mod_transfers_reservations;
DROP TABLE IF EXISTS mod_transfers_vehicles;
DROP TABLE IF EXISTS mod_transfers_locations;
DELETE FROM public_route_aliases WHERE module_slug = 'transfers';
