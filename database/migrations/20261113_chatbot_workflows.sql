CREATE TABLE IF NOT EXISTS chatbot_workflows (
    workflow_id char(32) NOT NULL,
    kind enum('attendance_correction','onboarding') NOT NULL,
    employee_id varchar(36) NOT NULL,
    requested_by varchar(36) NOT NULL,
    title varchar(200) NOT NULL,
    payload longtext NOT NULL CHECK (json_valid(payload)),
    status enum('Pending','Approved','Rejected','Completed') NOT NULL DEFAULT 'Pending',
    reviewed_by varchar(36) DEFAULT NULL,
    review_note varchar(1000) DEFAULT NULL,
    created_at datetime NOT NULL DEFAULT current_timestamp(),
    updated_at datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
    PRIMARY KEY (workflow_id),
    KEY employee_kind_status (employee_id, kind, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
