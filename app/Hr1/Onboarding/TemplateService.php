<?php

namespace Atiera\Hr1\Onboarding;

use Atiera\Exceptions\ValidationException;
use mysqli_sql_exception;

/**
 * HR1 Onboarding templates: the tasks every new hire (or every hire in one department) gets. Changing a template
 * changes new checklists only; existing tasks are kept.
 */
final class TemplateService
{
    public const AREAS = TaskService::AREAS;

    /**
     * Save template $templateId (new when empty). $in holds title, owner_area, days_after_hire, department_id,
     * action_url (a page like /folder/page.php, or empty), sort_order and is_active (bool). Throws
     * ValidationException when it cannot be saved.
     */
    public function save(string $templateId, array $in): void
    {
        $url = $in['action_url'];
        if ($in['title'] === '') {
            throw new ValidationException('Enter a task title.');
        }
        if ($url !== '' && !preg_match('~^/[A-Za-z0-9_/-]+\.php$~', $url)) {
            throw new ValidationException('The related page must look like /folder/page.php');
        }
        $values = [mb_substr($in['title'], 0, 200), in_array($in['owner_area'], self::AREAS, true) ? $in['owner_area'] : 'HR1',
            max(0, (int) $in['days_after_hire']), $in['department_id'], $url ?: null, (int) $in['sort_order'], $in['is_active'] ? 1 : 0];
        try {
            if ($templateId !== '') {
                hr_exec('UPDATE onboarding_templates SET title = ?, owner_area = ?, days_after_hire = ?, department_id = ?, action_url = ?, sort_order = ?, is_active = ? WHERE template_id = ?', [...$values, $templateId]);
            } else {
                hr_exec('INSERT INTO onboarding_templates (title, owner_area, days_after_hire, department_id, action_url, sort_order, is_active, template_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [...$values, hr_uuid()]);
            }
        } catch (mysqli_sql_exception $error) {
            throw new ValidationException('A task with this title already exists for that department.');
        }
    }

    public function delete(string $templateId): void
    {
        hr_exec('DELETE FROM onboarding_templates WHERE template_id = ?', [$templateId]);
    }

    public function find(string $templateId): ?array
    {
        return hr_one('SELECT * FROM onboarding_templates WHERE template_id = ?', [$templateId]);
    }

    /** Every template with its department, in checklist order. */
    public function all(): array
    {
        return hr_all("SELECT t.*, d.name AS department_name FROM onboarding_templates t LEFT JOIN departments d ON d.department_id = t.department_id ORDER BY t.sort_order, t.title");
    }

    /** '' => "Every department", then department_id => name. */
    public function departmentOptions(): array
    {
        return ['' => 'Every department'] + array_column(hr_all('SELECT department_id, name FROM departments ORDER BY name'), 'name', 'department_id');
    }
}
