-- Removes the CORE1 / CORE2 / LOG2 sample data, including what was created while testing with the seeded
-- records and accounts. Run it FIRST, then 20261127_log1_fin_seed_remove.sql, 20261121_administrative_seed_remove.sql
-- and 20261120_full_hr_seed_remove.sql (that last one removes the seeded people, positions and departments).
SET NAMES utf8mb4;

CREATE TEMPORARY TABLE cleanup_reservations AS
  SELECT reservation_id FROM hotel_reservations WHERE reservation_id LIKE 'res-%' OR guest_id LIKE 'guest-%' OR created_by LIKE 'user-%' OR room_id LIKE 'room-%' OR type_id LIKE 'rt-%';
CREATE TEMPORARY TABLE cleanup_orders AS
  SELECT order_id FROM rest_orders WHERE opened_by LIKE 'user-%' OR table_id LIKE 'table-%' OR reservation_id IN (SELECT reservation_id FROM cleanup_reservations);

-- Journal entries: seeded, posted by the listed accounts, or belonging to seeded records.
DELETE FROM fin_journal WHERE entry_id LIKE 'je-c%' OR created_by LIKE 'user-%'
   OR entry_id IN (SELECT entry_id FROM hotel_folio_items WHERE reservation_id IN (SELECT reservation_id FROM cleanup_reservations))
   OR (source IN ('Deposit applied', 'Cancellation fee', 'Refund') AND (source_id IN (SELECT reservation_id FROM cleanup_reservations) OR source_id LIKE 'res-%'))
   OR (source IN ('POS sale', 'POS cost of sales') AND source_id IN (SELECT order_id FROM cleanup_orders))
   OR (source = 'Fuel' AND source_id IN (SELECT fuel_id FROM fleet_fuel_logs WHERE vehicle_id LIKE 'veh-%' OR created_by LIKE 'user-%'));

DELETE FROM hotel_folio_items WHERE reservation_id IN (SELECT reservation_id FROM cleanup_reservations);
DELETE FROM hotel_feedback WHERE reservation_id IN (SELECT reservation_id FROM cleanup_reservations) OR guest_id LIKE 'guest-%';
DELETE FROM fleet_trips WHERE trip_id LIKE 'trip-%' OR employee_id LIKE 'emp-%' OR driver_id LIKE 'emp-%' OR vehicle_id LIKE 'veh-%' OR reservation_id IN (SELECT reservation_id FROM cleanup_reservations);
DELETE FROM hotel_reservations WHERE reservation_id IN (SELECT reservation_id FROM cleanup_reservations);
DELETE g FROM hotel_guests g WHERE (g.guest_id LIKE 'guest-%' OR g.email LIKE '%@demo.atiera.test') AND NOT EXISTS (SELECT 1 FROM hotel_reservations r WHERE r.guest_id = g.guest_id);
DELETE FROM hotel_hk_tasks WHERE room_id LIKE 'room-%' OR employee_id LIKE 'emp-%';
DELETE FROM hotel_rates WHERE rate_id LIKE 'rate-%' OR type_id LIKE 'rt-%';
DELETE FROM hotel_rooms WHERE room_id LIKE 'room-%';
DELETE FROM site_photos WHERE photo_id LIKE 'photo-%' OR (owner_type = 'room_type' AND owner_id LIKE 'rt-%');   -- uploaded files stay in storage/private/hr/site
DELETE FROM hotel_room_types WHERE type_id LIKE 'rt-%';

DELETE FROM rest_orders WHERE order_id IN (SELECT order_id FROM cleanup_orders);   -- lines go with them
DELETE FROM notifications WHERE source_table = 'rest_table_bookings' AND source_id IN (SELECT booking_id FROM rest_table_bookings WHERE booking_id LIKE 'tbl-%' OR email LIKE '%@demo.atiera.test');
DELETE FROM rest_table_bookings WHERE booking_id LIKE 'tbl-%' OR created_by LIKE 'user-%' OR email LIKE '%@demo.atiera.test';
DELETE FROM rest_tables WHERE table_id LIKE 'table-%';
DELETE FROM rest_menu_items WHERE menu_item_id LIKE 'menu-%';                    -- recipes go with them
DELETE FROM facility_reservations WHERE reservation_id IN (SELECT facility_reservation_id FROM rest_events WHERE event_id LIKE 'evt-%' OR created_by LIKE 'user-%');
DELETE FROM rest_events WHERE event_id LIKE 'evt-%' OR created_by LIKE 'user-%';
UPDATE rest_outlets SET department_id = NULL WHERE department_id LIKE 'dept-%';

DELETE FROM fin_budget_usage WHERE source = 'fleet_fuel_logs' AND source_id IN (SELECT fuel_id FROM fleet_fuel_logs WHERE vehicle_id LIKE 'veh-%' OR created_by LIKE 'user-%');
DELETE FROM fleet_fuel_logs WHERE vehicle_id LIKE 'veh-%' OR created_by LIKE 'user-%';
UPDATE maintenance_orders SET vehicle_id = NULL WHERE vehicle_id LIKE 'veh-%';
DELETE FROM fleet_vehicles WHERE vehicle_id LIKE 'veh-%';
DELETE FROM fleet_drivers WHERE employee_id LIKE 'emp-%';

-- HR2 training sessions that seeded accounts created while testing the department links: their ADM room
-- booking, FIN budget commitment and trainer's-bill link (the seeded sessions are removed with the HR script).
CREATE TEMPORARY TABLE cleanup_sessions AS SELECT session_id, facility_reservation_id FROM training_sessions
 WHERE created_by LIKE 'user-%' AND session_id NOT LIKE 'session-%';
UPDATE fin_bills SET training_session_id = NULL WHERE training_session_id IN (SELECT session_id FROM cleanup_sessions);
DELETE FROM fin_budget_usage WHERE source = 'training_sessions' AND source_id IN (SELECT session_id FROM cleanup_sessions);
DELETE FROM fin_budget_overrides WHERE source = 'training_sessions' AND source_id IN (SELECT session_id FROM cleanup_sessions);
DELETE FROM notifications WHERE source_table = 'facility_reservations' AND source_id IN (SELECT facility_reservation_id FROM cleanup_sessions);
DELETE FROM facility_reservations WHERE reservation_id IN (SELECT facility_reservation_id FROM cleanup_sessions);
DELETE FROM training_participants WHERE session_id IN (SELECT session_id FROM cleanup_sessions);
DELETE FROM training_sessions WHERE session_id IN (SELECT session_id FROM cleanup_sessions);

UPDATE erp_settings SET value = '' WHERE setting_key = 'hotel_department_id' AND value LIKE 'dept-%';
UPDATE erp_settings SET value = '' WHERE setting_key IN ('staffing_dept_housekeeping', 'staffing_dept_frontoffice', 'staffing_dept_fnb') AND value LIKE 'dept-%';
DELETE FROM notifications WHERE source_table = 'employee_schedules' AND source_id LIKE 'sched-c%';
DELETE FROM employee_schedules WHERE schedule_id LIKE 'sched-c%';
DELETE FROM leave_requests WHERE employee_id = 'emp-driver' AND reason IN ('Vacation', 'Demo vacation (driver)');
-- Budgets, customers, collections and invoices of seeded departments and customers are removed by
-- 20261127_log1_fin_seed_remove.sql; people, positions and departments by 20261120_full_hr_seed_remove.sql.
