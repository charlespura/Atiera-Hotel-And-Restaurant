-- Removes the CORE1 / CORE2 / LOG2 demo data, including what was created while testing with the demo
-- records and accounts. Run it FIRST, then 20261127_log1_fin_demo_remove.sql, 20261121_administrative_demo_remove.sql
-- and 20261120_full_hr_demo_remove.sql (that last one removes the demo people, positions and departments).
SET NAMES utf8mb4;
USE hr3_employeedbhr3;

CREATE TEMPORARY TABLE demo_res AS
  SELECT reservation_id FROM hotel_reservations WHERE reservation_id LIKE 'demo-%' OR guest_id LIKE 'demo-%' OR created_by LIKE 'demo-user-%' OR room_id LIKE 'demo-%' OR type_id LIKE 'demo-%';
CREATE TEMPORARY TABLE demo_orders AS
  SELECT order_id FROM rest_orders WHERE opened_by LIKE 'demo-user-%' OR table_id LIKE 'demo-%' OR reservation_id IN (SELECT reservation_id FROM demo_res);

-- Journal entries: seeded, posted by demo accounts, or belonging to demo records.
DELETE FROM fin_journal WHERE entry_id LIKE 'demo-je-c%' OR created_by LIKE 'demo-user-%'
   OR entry_id IN (SELECT entry_id FROM hotel_folio_items WHERE reservation_id IN (SELECT reservation_id FROM demo_res))
   OR (source IN ('Deposit applied', 'Cancellation fee', 'Refund') AND (source_id IN (SELECT reservation_id FROM demo_res) OR source_id LIKE 'demo-%'))
   OR (source IN ('POS sale', 'POS cost of sales') AND source_id IN (SELECT order_id FROM demo_orders))
   OR (source = 'Fuel' AND source_id IN (SELECT fuel_id FROM fleet_fuel_logs WHERE vehicle_id LIKE 'demo-%' OR created_by LIKE 'demo-user-%'));

DELETE FROM hotel_folio_items WHERE reservation_id IN (SELECT reservation_id FROM demo_res);
DELETE FROM hotel_feedback WHERE reservation_id IN (SELECT reservation_id FROM demo_res) OR guest_id LIKE 'demo-%';
DELETE FROM fleet_trips WHERE trip_id LIKE 'demo-%' OR employee_id LIKE 'demo-emp-%' OR driver_id LIKE 'demo-emp-%' OR vehicle_id LIKE 'demo-%' OR reservation_id IN (SELECT reservation_id FROM demo_res);
DELETE FROM hotel_reservations WHERE reservation_id IN (SELECT reservation_id FROM demo_res);
DELETE g FROM hotel_guests g WHERE (g.guest_id LIKE 'demo-%' OR g.email LIKE '%@demo.atiera.test') AND NOT EXISTS (SELECT 1 FROM hotel_reservations r WHERE r.guest_id = g.guest_id);
DELETE FROM hotel_hk_tasks WHERE room_id LIKE 'demo-%' OR employee_id LIKE 'demo-emp-%';
DELETE FROM hotel_rates WHERE rate_id LIKE 'demo-%' OR type_id LIKE 'demo-%';
DELETE FROM hotel_rooms WHERE room_id LIKE 'demo-%';
DELETE FROM site_photos WHERE photo_id LIKE 'demo-%' OR (owner_type = 'room_type' AND owner_id LIKE 'demo-%');   -- uploaded files stay in storage/private/hr/site
DELETE FROM hotel_room_types WHERE type_id LIKE 'demo-%';

DELETE FROM rest_orders WHERE order_id IN (SELECT order_id FROM demo_orders);   -- lines go with them
DELETE FROM hr3_maindbhr3.notifications WHERE source_table = 'rest_table_bookings' AND source_id IN (SELECT booking_id FROM rest_table_bookings WHERE booking_id LIKE 'demo-%' OR email LIKE '%@demo.atiera.test');
DELETE FROM rest_table_bookings WHERE booking_id LIKE 'demo-%' OR created_by LIKE 'demo-user-%' OR email LIKE '%@demo.atiera.test';
DELETE FROM rest_tables WHERE table_id LIKE 'demo-%';
DELETE FROM rest_menu_items WHERE menu_item_id LIKE 'demo-%';                    -- recipes go with them
DELETE FROM facility_reservations WHERE reservation_id IN (SELECT facility_reservation_id FROM rest_events WHERE event_id LIKE 'demo-%' OR created_by LIKE 'demo-user-%');
DELETE FROM rest_events WHERE event_id LIKE 'demo-%' OR created_by LIKE 'demo-user-%';
UPDATE rest_outlets SET department_id = NULL WHERE department_id LIKE 'demo-%';

DELETE FROM fin_budget_usage WHERE source = 'fleet_fuel_logs' AND source_id IN (SELECT fuel_id FROM fleet_fuel_logs WHERE vehicle_id LIKE 'demo-%' OR created_by LIKE 'demo-user-%');
DELETE FROM fleet_fuel_logs WHERE vehicle_id LIKE 'demo-%' OR created_by LIKE 'demo-user-%';
UPDATE maintenance_orders SET vehicle_id = NULL WHERE vehicle_id LIKE 'demo-%';
DELETE FROM fleet_vehicles WHERE vehicle_id LIKE 'demo-%';
DELETE FROM fleet_drivers WHERE employee_id LIKE 'demo-emp-%';

-- HR2 training sessions that demo accounts created while testing the department links: their ADM room
-- booking, FIN budget commitment and trainer's-bill link (the seeded demo-% sessions are removed with the HR demo).
CREATE TEMPORARY TABLE demo_sessions AS SELECT session_id, facility_reservation_id FROM training_sessions
 WHERE created_by LIKE 'demo-user-%' AND session_id NOT LIKE 'demo-%';
UPDATE fin_bills SET training_session_id = NULL WHERE training_session_id IN (SELECT session_id FROM demo_sessions);
DELETE FROM fin_budget_usage WHERE source = 'training_sessions' AND source_id IN (SELECT session_id FROM demo_sessions);
DELETE FROM fin_budget_overrides WHERE source = 'training_sessions' AND source_id IN (SELECT session_id FROM demo_sessions);
DELETE FROM hr3_maindbhr3.notifications WHERE source_table = 'facility_reservations' AND source_id IN (SELECT facility_reservation_id FROM demo_sessions);
DELETE FROM facility_reservations WHERE reservation_id IN (SELECT facility_reservation_id FROM demo_sessions);
DELETE FROM training_participants WHERE session_id IN (SELECT session_id FROM demo_sessions);
DELETE FROM training_sessions WHERE session_id IN (SELECT session_id FROM demo_sessions);

UPDATE erp_settings SET value = '' WHERE setting_key = 'hotel_department_id' AND value LIKE 'demo-%';
UPDATE erp_settings SET value = '' WHERE setting_key IN ('staffing_dept_housekeeping', 'staffing_dept_frontoffice', 'staffing_dept_fnb') AND value LIKE 'demo-%';
DELETE FROM hr3_maindbhr3.notifications WHERE source_table = 'employee_schedules' AND source_id LIKE 'demo-sched-c%';
DELETE FROM hr3_maindbhr3.employee_schedules WHERE schedule_id LIKE 'demo-sched-c%';
DELETE FROM hr3_maindbhr3.leave_requests WHERE employee_id = 'demo-emp-driver' AND reason = 'Demo vacation (driver)';
-- Budgets, customers, collections and invoices of demo departments and customers are removed by
-- 20261127_log1_fin_demo_remove.sql; people, positions and departments by 20261120_full_hr_demo_remove.sql.
