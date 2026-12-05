-- Backfill pending chatbot attendance corrections into the shared HR3 queue.
-- Import after 20261218_hr3_workforce_flow.sql. Safe to import more than once.
SET NAMES utf8mb4;

DROP TEMPORARY TABLE IF EXISTS chatbot_correction_backfill;
CREATE TEMPORARY TABLE chatbot_correction_backfill AS
SELECT w.workflow_id,
       UUID() AS correction_id,
       w.employee_id,
       s.schedule_id,
       CAST(JSON_UNQUOTE(JSON_EXTRACT(w.payload, '$.work_date')) AS DATE) AS work_date,
       CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(w.payload, '$.clock_in')), 'null') AS DATETIME) AS clock_in,
       CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(w.payload, '$.clock_out')), 'null') AS DATETIME) AS clock_out,
       CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(w.payload, '$.original.clock_in')), 'null') AS DATETIME) AS old_clock_in,
       CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(w.payload, '$.original.clock_out')), 'null') AS DATETIME) AS old_clock_out,
       LEFT(JSON_UNQUOTE(JSON_EXTRACT(w.payload, '$.reason')), 500) AS reason,
       w.requested_by
  FROM chatbot_workflows w
  JOIN employees e ON e.employee_id = w.employee_id AND e.user_id IS NOT NULL
  JOIN employee_schedules s
    ON s.schedule_id = JSON_UNQUOTE(JSON_EXTRACT(w.payload, '$.original.schedule_id'))
   AND s.employee_id = w.employee_id
   AND s.work_date = CAST(JSON_UNQUOTE(JSON_EXTRACT(w.payload, '$.work_date')) AS DATE)
 WHERE w.kind = 'attendance_correction'
   AND w.status = 'Pending'
   AND JSON_TYPE(JSON_EXTRACT(w.payload, '$.work_date')) = 'STRING'
   AND NULLIF(JSON_UNQUOTE(JSON_EXTRACT(w.payload, '$.reason')), '') IS NOT NULL
   AND w.requested_by <> ''
   -- one pending correction per person and day: skip a day already waiting in Attendance → Corrections
   AND NOT EXISTS (SELECT 1 FROM attendance_corrections c
                    WHERE c.employee_id = w.employee_id AND c.status = 'Pending'
                      AND c.work_date = CAST(JSON_UNQUOTE(JSON_EXTRACT(w.payload, '$.work_date')) AS DATE))
   AND (NULLIF(JSON_UNQUOTE(JSON_EXTRACT(w.payload, '$.clock_in')), 'null') IS NOT NULL
        OR NULLIF(JSON_UNQUOTE(JSON_EXTRACT(w.payload, '$.clock_out')), 'null') IS NOT NULL);

START TRANSACTION;

INSERT INTO attendance_corrections
    (correction_id, employee_id, schedule_id, work_date, clock_in, clock_out, old_clock_in, old_clock_out, reason, requested_by)
SELECT correction_id, employee_id, schedule_id, work_date, clock_in, clock_out, old_clock_in, old_clock_out, reason, requested_by
  FROM chatbot_correction_backfill;

UPDATE chatbot_workflows w
JOIN chatbot_correction_backfill b ON b.workflow_id = w.workflow_id
   SET w.status = 'Completed',
       w.review_note = CONCAT('Moved to Attendance Corrections: ', b.correction_id,
           IF(CHAR_LENGTH(JSON_UNQUOTE(JSON_EXTRACT(w.payload, '$.reason'))) > 500,
              ' (reason shortened to 500 characters)', ''));

COMMIT;
DROP TEMPORARY TABLE chatbot_correction_backfill;
