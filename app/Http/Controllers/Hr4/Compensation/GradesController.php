<?php

/**
 * HR4 Salary grades (/hr4/compensation/grades.php through public/router.php, which signs the user in first): add and edit grades and
 * set each position's grade. The rules are in app/Hr4/Compensation/GradeService.php; the page is
 * resources/views/hr4/compensation/grades.php.
 */

use Atiera\Hr4\Compensation\GradeService;

require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require_any('compensation.manage', 'compensation.approve');

$canEdit = hr_can('compensation.approve') || hr_can('compensation.manage');
$salaryGrades = new GradeService();

$formError = '';
$formValues = [];
$formGradeId = '';
if (hr_is_post()) {
    hr_csrf_check();
    if (!$canEdit) {
        hr_forbidden();
    }
    $action = hr_in('action');
    if ($action === 'save') {
        $formGradeId = hr_in('grade_id');
        foreach (['code', 'name', 'min_salary', 'max_salary'] as $field) {
            $formValues[$field] = isset($_POST[$field]) && is_string($_POST[$field]) ? $_POST[$field] : '';
        }
    }
    try {
        if ($action === 'save') {
            $salaryGrades->save(hr_in('grade_id'), hr_in('code'), hr_in('name'), hr_num('min_salary'), hr_num('max_salary'));
            hr_flash('success', 'Salary grade saved.');
        }
        if ($action === 'assign') {
            $salaryGrades->assign(hr_in('position_id'), hr_in('grade'));
            hr_flash('success', 'Position grade updated.');
        }
    } catch (mysqli_sql_exception $error) {
        if ($action === 'save') {
            $formError = 'That grade code already exists.';
        } else {
            hr_flash('danger', 'That grade code already exists.');
        }
    } catch (RuntimeException $error) {
        if ($action === 'save') {
            $formError = $error->getMessage();
        } else {
            hr_flash('danger', $error->getMessage());
        }
    }
    if ($action !== 'save' || $formError === '') {
        hr_redirect(hr_self());
    }
}

$grades = $salaryGrades->all();
$positions = $salaryGrades->positions();
$editing = $formGradeId !== '' ? $salaryGrades->find($formGradeId) : null;
$gradeForm = $formValues ?: ($editing ?? []);
$codes = array_column($grades, 'code');
// Values for the edit modal (hr_edit_attrs): Add and Edit fill the same form.
$gradeValues = static fn (array $g): array => ['grade_id' => $g['grade_id'] ?? '', 'code' => $g['code'] ?? '', 'name' => $g['name'] ?? '',
    'min_salary' => (string) ($g['min_salary'] ?? ''), 'max_salary' => (string) ($g['max_salary'] ?? '')];

require APP_ROOT . '/resources/views/hr4/compensation/grades.php';
