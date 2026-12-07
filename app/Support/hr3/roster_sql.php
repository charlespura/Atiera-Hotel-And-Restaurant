<?php

/**
 * The "published week" condition of HR3 roster publishing (app/Support/hr3/roster.php), with no other
 * dependency, so ATIERAbot's data tools can use it too.
 */

/**
 * SQL condition: this employee_schedules row ($alias) is in a published week, so staff may see it.
 * Used by the staff views (My schedule, the dashboards, Self-Service, ATIERAbot for people who do not schedule).
 */
function hr3_roster_published_sql(string $alias = 'es'): string
{
    $a = $alias === '' ? '' : $alias . '.';
    return "({$a}work_date < COALESCE((SELECT rp_s.value FROM erp_settings rp_s WHERE rp_s.setting_key = 'roster_publish_from'), '9999-12-31')
             OR EXISTS (SELECT 1 FROM employees rp_e JOIN schedule_publications rp ON rp.department_id = rp_e.department_id
                         WHERE rp_e.employee_id = {$a}employee_id AND rp.week_start = DATE_SUB({$a}work_date, INTERVAL WEEKDAY({$a}work_date) DAY))
             OR EXISTS (SELECT 1 FROM employees rp_n WHERE rp_n.employee_id = {$a}employee_id AND (rp_n.department_id IS NULL OR rp_n.department_id = '')))";
}
