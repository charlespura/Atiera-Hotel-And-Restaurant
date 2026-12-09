-- Configurable business dropdowns whose labels are not workflow states or regulated codes.
CREATE TABLE IF NOT EXISTS hr_configurable_types (
  type_id       char(36) NOT NULL,
  group_key     varchar(40) NOT NULL,
  name          varchar(100) NOT NULL,
  behavior_key  varchar(40) DEFAULT NULL,
  system_key    varchar(40) DEFAULT NULL,
  is_active     tinyint(1) NOT NULL DEFAULT 1,
  sort_order    smallint NOT NULL DEFAULT 0,
  created_at    datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (type_id),
  UNIQUE KEY uq_hr_config_type_name (group_key, name),
  UNIQUE KEY uq_hr_config_type_system (group_key, system_key),
  KEY group_active_order (group_key, is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE appraisal_cycles MODIFY cycle_type varchar(100) NOT NULL DEFAULT 'Annual';
ALTER TABLE recognitions MODIFY badge varchar(100) NOT NULL;
ALTER TABLE legal_matters MODIFY type varchar(100) NOT NULL;
ALTER TABLE rest_menu_items MODIFY category varchar(100) NOT NULL DEFAULT 'Mains';
ALTER TABLE fleet_vehicles
  MODIFY type varchar(100) NOT NULL DEFAULT 'Van',
  MODIFY fuel_type varchar(100) NOT NULL DEFAULT 'Diesel';
ALTER TABLE fleet_trips MODIFY trip_type varchar(100) NOT NULL DEFAULT 'Staff trip';
ALTER TABLE records_documents MODIFY category varchar(100) NOT NULL DEFAULT 'Other';
ALTER TABLE facilities MODIFY type varchar(100) NOT NULL DEFAULT 'Room';
ALTER TABLE visitors MODIFY id_type varchar(100) DEFAULT NULL;
ALTER TABLE suppliers MODIFY category varchar(100) NOT NULL DEFAULT 'Other';
ALTER TABLE assets MODIFY category varchar(100) NOT NULL DEFAULT 'Other';
ALTER TABLE rest_events MODIFY event_type varchar(100) NOT NULL DEFAULT 'Other';
ALTER TABLE competencies MODIFY category varchar(100) NOT NULL DEFAULT 'Core';
ALTER TABLE fin_customers MODIFY type varchar(100) NOT NULL DEFAULT 'Corporate';
ALTER TABLE announcements MODIFY category varchar(100) NOT NULL DEFAULT 'Announcement';
ALTER TABLE hotel_hk_tasks MODIFY kind varchar(100) NOT NULL DEFAULT 'Checkout clean';

INSERT IGNORE INTO hr_configurable_types (type_id, group_key, name, behavior_key, system_key, sort_order) VALUES
  (UUID(), 'appraisal_cycle', 'Annual', NULL, NULL, 10),
  (UUID(), 'appraisal_cycle', 'Mid-year', NULL, NULL, 20),
  (UUID(), 'appraisal_cycle', 'Quarterly', NULL, NULL, 30),
  (UUID(), 'recognition_badge', 'Team Player', NULL, NULL, 10),
  (UUID(), 'recognition_badge', 'Service Star', NULL, NULL, 20),
  (UUID(), 'recognition_badge', 'Above and Beyond', NULL, NULL, 30),
  (UUID(), 'recognition_badge', 'Innovator', NULL, NULL, 40),
  (UUID(), 'recognition_badge', 'Leadership', NULL, NULL, 50),
  (UUID(), 'legal_type', 'Contract', 'document', NULL, 10),
  (UUID(), 'legal_type', 'Permit', 'document', 'permit', 20),
  (UUID(), 'legal_type', 'Case', 'case', 'case', 30),
  (UUID(), 'restaurant_category', 'Breakfast', 'Food', NULL, 10),
  (UUID(), 'restaurant_category', 'Appetizers', 'Food', NULL, 20),
  (UUID(), 'restaurant_category', 'Soups and salads', 'Food', NULL, 30),
  (UUID(), 'restaurant_category', 'Mains', 'Food', NULL, 40),
  (UUID(), 'restaurant_category', 'Desserts', 'Food', NULL, 50),
  (UUID(), 'restaurant_category', 'Coffee and tea', 'Beverage', NULL, 60),
  (UUID(), 'restaurant_category', 'Drinks', 'Beverage', NULL, 70),
  (UUID(), 'restaurant_category', 'Alcohol', 'Beverage', NULL, 80),
  (UUID(), 'vehicle_type', 'Van', NULL, NULL, 10),
  (UUID(), 'vehicle_type', 'Car', NULL, NULL, 20),
  (UUID(), 'vehicle_type', 'SUV', NULL, NULL, 30),
  (UUID(), 'vehicle_type', 'Pickup', NULL, NULL, 40),
  (UUID(), 'vehicle_type', 'Truck', NULL, NULL, 50),
  (UUID(), 'vehicle_type', 'Motorcycle', NULL, NULL, 60),
  (UUID(), 'vehicle_type', 'Bus', NULL, NULL, 70),
  (UUID(), 'vehicle_fuel', 'Diesel', NULL, NULL, 10),
  (UUID(), 'vehicle_fuel', 'Gasoline', NULL, NULL, 20),
  (UUID(), 'vehicle_fuel', 'Electric', NULL, NULL, 30),
  (UUID(), 'fleet_trip_type', 'Guest transfer', 'guest_transfer', 'guest_transfer', 10),
  (UUID(), 'fleet_trip_type', 'Staff trip', 'standard', 'staff_trip', 20),
  (UUID(), 'fleet_trip_type', 'Supplier pickup', 'standard', NULL, 30),
  (UUID(), 'fleet_trip_type', 'Delivery', 'standard', NULL, 40),
  (UUID(), 'fleet_trip_type', 'Other', 'standard', NULL, 50),
  (UUID(), 'record_category', 'Policy', NULL, NULL, 10),
  (UUID(), 'record_category', 'Contract', NULL, 'contract', 20),
  (UUID(), 'record_category', 'Permit', NULL, 'permit', 30),
  (UUID(), 'record_category', 'Memo', NULL, NULL, 40),
  (UUID(), 'record_category', 'Form', NULL, NULL, 50),
  (UUID(), 'record_category', 'Report', NULL, NULL, 60),
  (UUID(), 'record_category', 'Employee file', NULL, NULL, 70),
  (UUID(), 'record_category', 'Other', NULL, 'other', 80),
  (UUID(), 'facility_type', 'Room', NULL, 'room', 10),
  (UUID(), 'facility_type', 'Hall', NULL, 'hall', 20),
  (UUID(), 'facility_type', 'Equipment', NULL, NULL, 30),
  (UUID(), 'facility_type', 'Vehicle', NULL, 'vehicle', 40),
  (UUID(), 'visitor_id_type', 'Driver''s license', NULL, NULL, 10),
  (UUID(), 'visitor_id_type', 'National ID (PhilSys)', NULL, NULL, 20),
  (UUID(), 'visitor_id_type', 'Passport', NULL, NULL, 30),
  (UUID(), 'visitor_id_type', 'Company ID', NULL, NULL, 40),
  (UUID(), 'visitor_id_type', 'UMID / SSS', NULL, NULL, 50),
  (UUID(), 'visitor_id_type', 'Other', NULL, NULL, 60),
  (UUID(), 'supplier_category', 'Food & beverage', NULL, NULL, 10),
  (UUID(), 'supplier_category', 'Housekeeping & linen', NULL, NULL, 20),
  (UUID(), 'supplier_category', 'Engineering & maintenance', NULL, NULL, 30),
  (UUID(), 'supplier_category', 'Office & IT', NULL, NULL, 40),
  (UUID(), 'supplier_category', 'Services', NULL, NULL, 50),
  (UUID(), 'supplier_category', 'Other', NULL, NULL, 60),
  (UUID(), 'asset_category', 'Furniture & fixtures', NULL, NULL, 10),
  (UUID(), 'asset_category', 'Kitchen equipment', NULL, NULL, 20),
  (UUID(), 'asset_category', 'Room equipment', NULL, NULL, 30),
  (UUID(), 'asset_category', 'IT equipment', NULL, NULL, 40),
  (UUID(), 'asset_category', 'Vehicle', NULL, 'vehicle', 50),
  (UUID(), 'asset_category', 'Uniform & tools', NULL, NULL, 60),
  (UUID(), 'asset_category', 'Other', NULL, NULL, 70),
  (UUID(), 'banquet_event_type', 'Wedding', 'Individual', NULL, 10),
  (UUID(), 'banquet_event_type', 'Birthday', 'Individual', NULL, 20),
  (UUID(), 'banquet_event_type', 'Debut', 'Individual', NULL, 30),
  (UUID(), 'banquet_event_type', 'Corporate', 'Corporate', NULL, 40),
  (UUID(), 'banquet_event_type', 'Seminar', 'Corporate', NULL, 50),
  (UUID(), 'banquet_event_type', 'Reunion', 'Individual', NULL, 60),
  (UUID(), 'banquet_event_type', 'Other', 'Individual', NULL, 70),
  (UUID(), 'competency_category', 'Core', NULL, NULL, 10),
  (UUID(), 'competency_category', 'Technical', NULL, NULL, 20),
  (UUID(), 'competency_category', 'Leadership', NULL, NULL, 30),
  (UUID(), 'customer_type', 'Corporate', NULL, 'corporate', 10),
  (UUID(), 'customer_type', 'Travel agency', NULL, NULL, 20),
  (UUID(), 'customer_type', 'Government', NULL, NULL, 30),
  (UUID(), 'customer_type', 'Individual', NULL, 'individual', 40),
  (UUID(), 'customer_type', 'Other', NULL, NULL, 50),
  (UUID(), 'announcement_category', 'Announcement', NULL, NULL, 10),
  (UUID(), 'announcement_category', 'Policy', NULL, NULL, 20),
  (UUID(), 'announcement_category', 'Memo', NULL, NULL, 30),
  (UUID(), 'housekeeping_task', 'Checkout clean', 'standard', 'checkout', 10),
  (UUID(), 'housekeeping_task', 'Stayover clean', 'standard', NULL, 20),
  (UUID(), 'housekeeping_task', 'Deep clean', 'deep_clean', NULL, 30),
  (UUID(), 'housekeeping_task', 'Turndown', 'turndown', NULL, 40);

-- Names that code still looks up are built in (cannot be renamed, deactivated or deleted). These UPDATEs lock them on
-- installations that imported this file before the system keys were added; they do nothing on a fresh import.
UPDATE hr_configurable_types SET system_key = 'permit', is_active = 1 WHERE group_key = 'legal_type' AND name = 'Permit' AND system_key IS NULL;
UPDATE hr_configurable_types SET system_key = 'contract', is_active = 1 WHERE group_key = 'record_category' AND name = 'Contract' AND system_key IS NULL;
UPDATE hr_configurable_types SET system_key = 'permit', is_active = 1 WHERE group_key = 'record_category' AND name = 'Permit' AND system_key IS NULL;
UPDATE hr_configurable_types SET system_key = 'other', is_active = 1 WHERE group_key = 'record_category' AND name = 'Other' AND system_key IS NULL;
UPDATE hr_configurable_types SET system_key = 'room', is_active = 1 WHERE group_key = 'facility_type' AND name = 'Room' AND system_key IS NULL;
UPDATE hr_configurable_types SET system_key = 'checkout', is_active = 1 WHERE group_key = 'housekeeping_task' AND name = 'Checkout clean' AND system_key IS NULL;
