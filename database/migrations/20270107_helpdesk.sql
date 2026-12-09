-- Helpdesk and internal service requests. Import after 20270106_lost_and_found.sql.
-- Safe to import more than once.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS helpdesk_categories (
  category_id char(36) NOT NULL,
  department_id char(36) NOT NULL,
  name varchar(100) NOT NULL,
  is_active tinyint(1) NOT NULL DEFAULT 1,
  created_at datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (category_id),
  UNIQUE KEY department_category (department_id, name),
  KEY category_department (department_id, is_active),
  CONSTRAINT fk_helpdesk_category_department FOREIGN KEY (department_id) REFERENCES departments (department_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS helpdesk_sla_rules (
  priority varchar(16) NOT NULL,
  response_hours int unsigned NOT NULL,
  resolve_hours int unsigned NOT NULL,
  updated_at datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (priority)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO helpdesk_sla_rules (priority, response_hours, resolve_hours) VALUES
  ('Urgent', 1, 4), ('High', 2, 8), ('Normal', 8, 24), ('Low', 24, 72);

INSERT IGNORE INTO helpdesk_categories (category_id, department_id, name)
SELECT UUID(), d.department_id, 'General request' FROM departments d
WHERE NOT EXISTS (
  SELECT 1 FROM helpdesk_categories c WHERE c.department_id = d.department_id AND c.name = 'General request'
);

CREATE TABLE IF NOT EXISTS helpdesk_tickets (
  ticket_id char(36) NOT NULL,
  ticket_no varchar(24) NOT NULL,
  requester_user_id char(36) NOT NULL,
  requester_employee_id char(36) DEFAULT NULL,
  department_id char(36) NOT NULL,
  category_id char(36) NOT NULL,
  priority varchar(16) NOT NULL,
  title varchar(200) NOT NULL,
  description text NOT NULL,
  estimated_cost decimal(12,2) DEFAULT NULL,
  location varchar(160) DEFAULT NULL,
  room_id char(36) DEFAULT NULL,
  lost_item_id char(36) DEFAULT NULL,
  room_previous_status varchar(24) DEFAULT NULL,
  room_previous_note varchar(255) DEFAULT NULL,
  attachment_path varchar(255) DEFAULT NULL,
  status varchar(24) NOT NULL DEFAULT 'Open',
  assigned_employee_id char(36) DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT current_timestamp(),
  updated_at datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  first_response_at datetime DEFAULT NULL,
  resolved_at datetime DEFAULT NULL,
  closed_at datetime DEFAULT NULL,
  response_due_at datetime NOT NULL,
  resolve_due_at datetime NOT NULL,
  paused_minutes int unsigned NOT NULL DEFAULT 0,
  hold_started_at datetime DEFAULT NULL,
  is_breached tinyint(1) NOT NULL DEFAULT 0,
  response_warning_sent tinyint(1) NOT NULL DEFAULT 0,
  resolve_warning_sent tinyint(1) NOT NULL DEFAULT 0,
  response_breached_at datetime DEFAULT NULL,
  resolve_breached_at datetime DEFAULT NULL,
  PRIMARY KEY (ticket_id),
  UNIQUE KEY ticket_number (ticket_no),
  KEY requester_tickets (requester_user_id, created_at),
  KEY department_queue (department_id, status, created_at),
  KEY linked_lost_item (lost_item_id),
  KEY ticket_sla (status, hold_started_at, response_due_at, resolve_due_at, is_breached),
  CONSTRAINT fk_helpdesk_requester FOREIGN KEY (requester_user_id) REFERENCES users (user_id) ON DELETE CASCADE,
  CONSTRAINT fk_helpdesk_requester_employee FOREIGN KEY (requester_employee_id) REFERENCES employees (employee_id) ON DELETE SET NULL,
  CONSTRAINT fk_helpdesk_ticket_department FOREIGN KEY (department_id) REFERENCES departments (department_id),
  CONSTRAINT fk_helpdesk_ticket_category FOREIGN KEY (category_id) REFERENCES helpdesk_categories (category_id),
  CONSTRAINT fk_helpdesk_ticket_assignee FOREIGN KEY (assigned_employee_id) REFERENCES employees (employee_id) ON DELETE SET NULL,
  CONSTRAINT fk_helpdesk_ticket_room FOREIGN KEY (room_id) REFERENCES hotel_rooms (room_id) ON DELETE SET NULL,
  CONSTRAINT fk_helpdesk_ticket_lost_item FOREIGN KEY (lost_item_id) REFERENCES lost_items (item_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS helpdesk_history (
  history_id char(36) NOT NULL,
  ticket_id char(36) NOT NULL,
  actor_user_id char(36) DEFAULT NULL,
  event_type varchar(24) NOT NULL,
  old_value varchar(255) DEFAULT NULL,
  new_value varchar(255) DEFAULT NULL,
  note text DEFAULT NULL,
  is_internal tinyint(1) NOT NULL DEFAULT 0,
  created_at datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (history_id),
  KEY ticket_timeline (ticket_id, created_at),
  CONSTRAINT fk_helpdesk_history_ticket FOREIGN KEY (ticket_id) REFERENCES helpdesk_tickets (ticket_id) ON DELETE CASCADE,
  CONSTRAINT fk_helpdesk_history_actor FOREIGN KEY (actor_user_id) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO permissions (permission_id, name, module, description) VALUES
  (UUID(), 'helpdesk.create', 'SYS', 'Create and follow own helpdesk tickets'),
  (UUID(), 'helpdesk.handle', 'SYS', 'View and work helpdesk tickets for a department'),
  (UUID(), 'helpdesk.assign', 'SYS', 'Assign helpdesk tickets to department staff'),
  (UUID(), 'helpdesk.admin', 'SYS', 'Manage helpdesk categories, SLAs and reports');

ALTER TABLE purchase_requests ADD COLUMN IF NOT EXISTS helpdesk_ticket_id char(36) DEFAULT NULL AFTER pr_id;
ALTER TABLE stock_requests ADD COLUMN IF NOT EXISTS helpdesk_ticket_id char(36) DEFAULT NULL AFTER request_id;

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'own' FROM roles r JOIN permissions p ON p.name = 'helpdesk.create';

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'department' FROM roles r JOIN permissions p ON p.name IN ('helpdesk.handle', 'helpdesk.assign')
WHERE r.name IN ('Manager', 'Housekeeping Supervisor', 'Front Desk Officer', 'Restaurant Supervisor', 'Administrative Officer', 'Procurement Officer', 'Inventory Officer', 'Fleet Dispatcher');

-- Every receiving-department employee can see its queue and pick an unassigned ticket up; only leads assign others.
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'department' FROM roles r JOIN permissions p ON p.name = 'helpdesk.handle' WHERE r.name = 'Employee';

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name IN ('helpdesk.create', 'helpdesk.handle', 'helpdesk.assign', 'helpdesk.admin')
WHERE r.name IN ('Admin', 'Super Admin');
