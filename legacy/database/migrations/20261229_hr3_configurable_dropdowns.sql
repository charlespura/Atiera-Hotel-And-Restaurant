-- Add the simple HR3 type lists to the shared dropdown manager.
-- Existing business records keep their original type IDs and remain linked.
ALTER TABLE hr_configurable_types
  ADD COLUMN IF NOT EXISTS description varchar(255) DEFAULT NULL;

ALTER TABLE request_types
  ADD COLUMN IF NOT EXISTS behavior_key varchar(40) DEFAULT NULL;

UPDATE request_types
SET is_active = 0
WHERE LOWER(REPLACE(TRIM(type_name), ' ', '_')) = 'half_day';

INSERT IGNORE INTO hr_configurable_types
  (type_id, group_key, name, description, behavior_key, is_active, sort_order)
SELECT
  type_id,
  'shift_request_type',
  type_name,
  LEFT(description, 255),
  CASE LOWER(REPLACE(TRIM(type_name), ' ', '_'))
    WHEN 'extra_shift' THEN 'extra_shift'
    WHEN 'day_off' THEN 'day_off'
    WHEN 'swap' THEN 'swap'
    WHEN 'half_day' THEN 'half_day'
    ELSE NULL
  END,
  is_active,
  CASE LOWER(REPLACE(TRIM(type_name), ' ', '_'))
    WHEN 'day_off' THEN 10
    WHEN 'swap' THEN 20
    WHEN 'extra_shift' THEN 30
    WHEN 'half_day' THEN 40
    ELSE 100
  END
FROM request_types;

UPDATE hr_configurable_types
SET is_active = 0
WHERE group_key = 'shift_request_type' AND behavior_key = 'half_day';

UPDATE request_types rt
JOIN hr_configurable_types ct ON ct.type_id = rt.type_id AND ct.group_key = 'shift_request_type'
SET rt.behavior_key = ct.behavior_key,
    rt.is_active = ct.is_active;

INSERT IGNORE INTO hr_configurable_types
  (type_id, group_key, name, description, is_active, sort_order)
SELECT
  event_type_id,
  'claim_event_type',
  event_name,
  description,
  is_active,
  100
FROM claim_event_types;
