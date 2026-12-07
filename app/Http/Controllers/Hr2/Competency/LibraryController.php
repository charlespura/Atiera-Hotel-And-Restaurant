<?php

/**
 * HR2 Competency library (/hr2/competency/library.php through public/router.php, which signs the user in first): add, edit and delete
 * competencies, and set the level each position requires. The rules are in app/Hr2/Competency/LibraryService.php;
 * the page is resources/views/hr2/competency/library.php.
 */

use Atiera\Hr2\Competency\LibraryService;

require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require_any('competency.manage', 'competency.assess');

$canManage = hr_can('competency.manage');
$positionId = hr_in('position');
$library = new LibraryService();

$formError = '';
$formValues = [];
$formCompetencyId = '';
if (hr_is_post()) {
    hr_csrf_check();
    hr_require('competency.manage');
    $action = hr_in('action');
    if ($action === 'save_competency') {
        $formCompetencyId = hr_in('competency_id');
        foreach (['name', 'category', 'description'] as $field) {
            $formValues[$field] = isset($_POST[$field]) && is_string($_POST[$field]) ? $_POST[$field] : '';
        }
    }
    try {
        if ($action === 'save_competency') {
            $library->save(hr_in('competency_id'), hr_in('name'), hr_in('category'), hr_in('description'));
            hr_flash('success', 'Competency saved.');
        }
        if ($action === 'delete_competency') {
            $library->delete(hr_in('competency_id'));
            hr_flash('info', 'Competency deleted (with its requirements and ratings).');
        }
        if ($action === 'save_requirements' && $positionId !== '') {
            $library->saveRequirements($positionId, (array) ($_POST['level'] ?? []));
            hr_flash('success', 'Required levels saved for this position.');
        }
    } catch (mysqli_sql_exception $error) {
        if ($action === 'save_competency') {
            $formError = 'A competency with that name already exists.';
        } else {
            hr_flash('danger', 'A competency with that name already exists.');
        }
    } catch (RuntimeException $error) {
        if ($action === 'save_competency') {
            $formError = $error->getMessage();
        } else {
            hr_flash('danger', $error->getMessage());
        }
    }
    if ($action !== 'save_competency' || $formError === '') {
        hr_redirect(hr_self(['position' => $positionId]));
    }
}

$competencies = $library->all();
$editing = $formCompetencyId !== '' ? $library->find($formCompetencyId) : null;
$competencyForm = $formValues ?: ($editing ?? []);
$required = $positionId !== '' ? $library->requirements($positionId) : [];
$levels = LibraryService::LEVELS;
// Values for the edit modal (hr_edit_attrs): Add and Edit fill the same form.
$activeCompetencyCategories = hr_configurable_type_values('competency_category');
$competencyValues = static fn (array $c): array => ['competency_id' => $c['competency_id'] ?? '', 'name' => $c['name'] ?? '',
    'category' => $c['category'] ?? (in_array('Core', $activeCompetencyCategories, true) ? 'Core' : ($activeCompetencyCategories[0] ?? '')),
    'description' => $c['description'] ?? ''];

require APP_ROOT . '/resources/views/hr2/competency/library.php';
