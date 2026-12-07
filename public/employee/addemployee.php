<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php'; // page shell (hr_head, hr_shell_open)
require_once APP_ROOT . '/app/Support/user_accounts.php'; // optional sign-in account for the new employee

error_reporting(E_ALL);

// Start session at the VERY BEGINNING before any output
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


// Initialize variables
$errors = [];
$formData = [];
$message = '';
$messageType = '';

// Validation functions
function validateEmployeeCode($code)
{
    $errors = [];
    if (empty($code)) {
        $errors[] = "Employee code is required.";
    } elseif (!preg_match('/^[A-Za-z0-9\-_]+$/', $code)) {
        $errors[] = "Employee code can only contain letters, numbers, hyphens, and underscores.";
    } else {
        // Check if employee code already exists
        if (hr_one("SELECT employee_id FROM employees WHERE employee_code = ?", [(string) $code])) {
            $errors[] = "Employee code already exists. Please use a unique code.";
        }
    }
    return $errors;
}

function validateName($name, $fieldName, $required = true)
{
    $errors = [];
    if ($required && empty($name)) {
        $errors[] = ucfirst(str_replace('_', ' ', $fieldName)) . " is required.";
    } elseif (!empty($name) && !preg_match('/^[A-Za-z\s\-\']+$/', $name)) {
        $errors[] = ucfirst(str_replace('_', ' ', $fieldName)) . " can only contain letters, spaces, hyphens, and apostrophes.";
    } elseif (!empty($name) && strlen($name) > 50) {
        $errors[] = ucfirst(str_replace('_', ' ', $fieldName)) . " must not exceed 50 characters.";
    }
    return $errors;
}

function validateEmail($email)
{
    $errors = [];
    if (!empty($email)) {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Please enter a valid email address.";
        } elseif (strlen($email) > 100) {
            $errors[] = "Email must not exceed 100 characters.";
        }
    }
    return $errors;
}

function validatePhone($phone)
{
    $errors = [];
    if (empty($phone)) {
        $errors[] = "Phone number is required.";
    } elseif (!preg_match('/^[0-9]{11}$/', $phone)) {
        $errors[] = "Phone number must be exactly 11 digits.";
    }
    return $errors;
}

function validateDate($date, $fieldName, $required = true)
{
    $errors = [];
    if ($required && empty($date)) {
        $errors[] = ucfirst(str_replace('_', ' ', $fieldName)) . " is required.";
    } elseif (!empty($date)) {
        $d = DateTime::createFromFormat('Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) {
            $errors[] = ucfirst(str_replace('_', ' ', $fieldName)) . " must be a valid date in YYYY-MM-DD format.";
        }
    }
    return $errors;
}

function validateAge($dob)
{
    $errors = [];
    if (!empty($dob)) {
        $dobDate = new DateTime($dob);
        $today = new DateTime();
        $age = $today->diff($dobDate)->y;

        if ($age < 18) {
            $errors[] = "Employee must be at least 18 years old.";
        } elseif ($age > 100) {
            $errors[] = "Please enter a valid date of birth.";
        }
    }
    return $errors;
}

function validateSalary($amount, $currency)
{
    $errors = [];
    if (!empty($amount)) {
        if (!is_numeric($amount) || $amount < 0) {
            $errors[] = "Salary amount must be a positive number.";
        } elseif ($amount > 9999999.99) {
            $errors[] = "Salary amount is too high.";
        }
    }

    if (!empty($currency) && !preg_match('/^[A-Z]{3}$/', $currency)) {
        $errors[] = "Currency must be a 3-letter currency code (e.g., PHP, USD).";
    }
    return $errors;
}

function validateSelect($value, $fieldName, $required = true)
{
    $errors = [];
    if ($required && (empty($value) || $value == '')) {
        $errors[] = "Please select " . $fieldName . ".";
    }
    return $errors;
}

$departments = hr_all("SELECT department_id, code, name FROM departments ORDER BY name");
$positions = hr_all("SELECT position_id, title, department_id FROM positions ORDER BY title");

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Sanitize and store form data
    $formData = [
        'employee_code' => trim($_POST['employee_code'] ?? ''),
        'first_name' => trim($_POST['first_name'] ?? ''),
        'middle_name' => trim($_POST['middle_name'] ?? ''),
        'last_name' => trim($_POST['last_name'] ?? ''),
        'preferred_name' => trim($_POST['preferred_name'] ?? ''),
        'dob' => $_POST['dob'] ?? '',
        'gender' => $_POST['gender'] ?? '',
        'personal_email' => trim($_POST['personal_email'] ?? ''),
        'phone' => trim($_POST['phone'] ?? ''),
        'hire_date' => $_POST['hire_date'] ?? '',
        'end_date' => $_POST['end_date'] ?? '',
        'department_id' => $_POST['department_id'] ?? '',
        'position_id' => $_POST['position_id'] ?? '',
        'contract_type_id' => $_POST['contract_type_id'] ?? '',
        'status' => $_POST['status'] ?? '',
        'salary_currency' => trim(strtoupper($_POST['salary_currency'] ?? 'PHP')),
        'salary_amount' => trim($_POST['salary_amount'] ?? '')
    ];

    // Validate each field

    // Employee Code
    $codeErrors = validateEmployeeCode($formData['employee_code']);
    $errors = array_merge($errors, $codeErrors);

    // Names
    $firstNameErrors = validateName($formData['first_name'], 'first_name', true);
    $errors = array_merge($errors, $firstNameErrors);

    $lastNameErrors = validateName($formData['last_name'], 'last_name', true);
    $errors = array_merge($errors, $lastNameErrors);

    if (!empty($formData['middle_name'])) {
        $middleNameErrors = validateName($formData['middle_name'], 'middle_name', false);
        $errors = array_merge($errors, $middleNameErrors);
    }

    if (!empty($formData['preferred_name'])) {
        $preferredNameErrors = validateName($formData['preferred_name'], 'preferred_name', false);
        $errors = array_merge($errors, $preferredNameErrors);
    }

    // Email
    $emailErrors = validateEmail($formData['personal_email']);
    $errors = array_merge($errors, $emailErrors);

    // Phone
    $phoneErrors = validatePhone($formData['phone']);
    $errors = array_merge($errors, $phoneErrors);

    // Dates
    $dobErrors = validateDate($formData['dob'], 'date of birth', false);
    $errors = array_merge($errors, $dobErrors);

    if (empty($dobErrors) && !empty($formData['dob'])) {
        $ageErrors = validateAge($formData['dob']);
        $errors = array_merge($errors, $ageErrors);
    }

    $hireDateErrors = validateDate($formData['hire_date'], 'hire date', true);
    $errors = array_merge($errors, $hireDateErrors);

    if (!empty($formData['end_date'])) {
        $endDateErrors = validateDate($formData['end_date'], 'end date', false);
        $errors = array_merge($errors, $endDateErrors);

        // Check if end date is after hire date
        if (empty($hireDateErrors) && !empty($formData['hire_date']) && !empty($formData['end_date'])) {
            if ($formData['end_date'] <= $formData['hire_date']) {
                $errors[] = "End date must be after hire date.";
            }
        }
    }

    // Select fields
    $deptErrors = validateSelect($formData['department_id'], 'department', true);
    $errors = array_merge($errors, $deptErrors);

    $positionErrors = validateSelect($formData['position_id'], 'position', true);
    $errors = array_merge($errors, $positionErrors);

    if ($formData['contract_type_id'] !== ''
        && !hr_val('SELECT 1 FROM contract_types WHERE contract_type_id = ? AND is_active = 1', [$formData['contract_type_id']])) {
        $errors[] = 'Please select an active employment type.';
    }

    $departmentIds = array_column($departments, 'department_id');
    $positionsById = array_column($positions, null, 'position_id');
    if (!in_array($formData['department_id'], $departmentIds, true)) {
        $errors[] = 'Please select a valid department.';
    } elseif (isset($positionsById[$formData['position_id']])
        && !hr_employee_position_matches_department($positionsById[$formData['position_id']], $formData['department_id'])) {
        $errors[] = 'Please choose a position that belongs to the selected department.';
    } elseif (!isset($positionsById[$formData['position_id']]) && $formData['position_id'] !== '') {
        $errors[] = 'Please select a valid position.';
    }

    $statusErrors = validateSelect($formData['status'], 'status', true);
    $errors = array_merge($errors, $statusErrors);

    // Salary
    $salaryErrors = validateSalary($formData['salary_amount'], $formData['salary_currency']);
    $errors = array_merge($errors, $salaryErrors);

    // If no errors, proceed with insertion
    if (empty($errors)) {
        $id = uniqid();

        // Handle empty date values - convert empty string to NULL
        $dob = empty($formData['dob']) ? null : $formData['dob'];
        $hire_date = empty($formData['hire_date']) ? null : $formData['hire_date'];
        $end_date = !empty($formData['end_date']) ? $formData['end_date'] : null;

        try {
            hr_exec("
            INSERT INTO employees
            (employee_id, employee_code, first_name, middle_name, last_name, preferred_name, dob, gender, personal_email, phone, hire_date, end_date, department_id, position_id, contract_type_id, status, salary_currency, salary_amount)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ", [
            $id,
            $formData['employee_code'],
            $formData['first_name'],
            $formData['middle_name'],
            $formData['last_name'],
            $formData['preferred_name'],
            $dob,
            $formData['gender'],
            $formData['personal_email'],
            $formData['phone'],
            $hire_date,
            $end_date,
            $formData['department_id'],
            $formData['position_id'],
            $formData['contract_type_id'],
            $formData['status'],
            $formData['salary_currency'],
            (float) $formData['salary_amount'],
        ]);
            $message = "Employee added successfully!";
            $messageType = "success";
            // Optional sign-in account (app/Support/user_accounts.php): the Employee role only; more roles in Create account.
            if (!empty($_POST['create_account']) && ua_creator_scope() !== null && ($employeeRoleId = hr_val("SELECT role_id FROM roles WHERE name = 'Employee'"))) {
                try {
                    $account = ua_create_account([
                        'employee_id' => $id,
                        'username' => ua_suggest_username($formData['first_name'], $formData['last_name']),
                        'email' => (string) $formData['personal_email'],
                        'role_ids' => [$employeeRoleId],
                        'method' => 'invite',
                    ]);
                    if ($account['method'] === 'otp') {
                        $message .= " Account {$account['username']} was created. One-time password (shown only now): {$account['password']}";
                    } elseif ($account['emailed']) {
                        $message .= " Account {$account['username']} was created and an invite was emailed to {$account['email']}.";
                    } else {
                        $message .= " Account {$account['username']} was created. The invite email could not be sent; give them this link: {$account['invite_url']}";
                    }
                } catch (RuntimeException $accountError) {
                    $message .= ' The sign-in account was not created: ' . $accountError->getMessage();
                }
            }
            app_audit('employee.employee.create', [
                'description' => 'Added employee ' . trim($formData['first_name'] . ' ' . $formData['last_name']) . ' (' . $formData['employee_code'] . ')',
                'details' => ['employee_id' => $id, 'employee_code' => $formData['employee_code'], 'department_id' => $formData['department_id'],
                    'position_id' => $formData['position_id'], 'status' => $formData['status'], 'hire_date' => $hire_date],
            ]);
            // Clear form data on success
            $formData = [];
        } catch (mysqli_sql_exception $e) {
            $message = "Error: " . $e->getMessage();
            $messageType = "error";
        }
    } else {
        $message = "Please correct the errors below.";
        $messageType = "error";
    }
}

// Fetch the remaining dropdown data AFTER form processing but BEFORE HTML output.
$contracts = hr_all("SELECT contract_type_id, name FROM contract_types WHERE is_active = 1 AND name <> '' ORDER BY name");
$statuses = hr_all("SELECT status_id, name FROM employee_statuses ORDER BY status_id");
?>

<!DOCTYPE html>
<html lang="en">
<head>
<?php hr_head('Employee | Add Employee'); ?>
  <style>
    .input-error {
      border-color: #ef4444 !important;
      background-color: var(--danger-bg);
    }
    .error-message {
      color: var(--danger-text);
      font-size: 0.875rem;
      margin-top: 0.25rem;
      display: flex;
      align-items: center;
      gap: 0.25rem;
    }
    .error-message :is(i, svg) {
      width: 1rem;
      height: 1rem;
    }
    .success-message {
      color: var(--success-text);
      font-size: 0.875rem;
      margin-top: 0.25rem;
      display: flex;
      align-items: center;
      gap: 0.25rem;
    }
    .success-message :is(i, svg) {
      width: 1rem;
      height: 1rem;
    }
  </style>
  <script>
    document.addEventListener("DOMContentLoaded", function () {
      lucide.createIcons();

      const departmentSelect = document.getElementById('department_id');
      const positionSelect = document.getElementById('position_id');
      const positionChoices = Array.from(positionSelect.options).slice(1).map(option => option.cloneNode(true));
      const positionPrompt = positionSelect.options[0].cloneNode(true);

      function refreshPositions(preserveSelection) {
        const selectedPosition = preserveSelection ? positionSelect.value : '';
        const departmentId = departmentSelect.value;
        positionSelect.replaceChildren(positionPrompt.cloneNode(true));
        positionSelect.options[0].textContent = departmentId ? 'Select Position' : 'Select Department First';

        if (departmentId) {
          positionChoices.forEach(option => {
            const scope = option.dataset.departmentId || '';
            if (!scope || scope === departmentId) positionSelect.appendChild(option.cloneNode(true));
          });
        }

        if (selectedPosition && Array.from(positionSelect.options).some(option => option.value === selectedPosition)) {
          positionSelect.value = selectedPosition;
        }
      }

      departmentSelect.addEventListener('change', function () { refreshPositions(false); });
      refreshPositions(true);

      // Real-time validation for all fields
      const form = document.querySelector('form');
      const inputs = form.querySelectorAll('input, select');

      // Validation rules
      const validators = {
        employee_code: function(value) {
          if (!value || value.trim() === '') return 'Employee code is required.';
          if (!/^[A-Za-z0-9\-_]+$/.test(value)) return 'Employee code can only contain letters, numbers, hyphens, and underscores.';
          return '';
        },
        first_name: function(value) {
          if (!value || value.trim() === '') return 'First name is required.';
          if (!/^[A-Za-z\s\-\']+$/.test(value)) return 'First name can only contain letters, spaces, hyphens, and apostrophes.';
          if (value.length > 50) return 'First name must not exceed 50 characters.';
          return '';
        },
        last_name: function(value) {
          if (!value || value.trim() === '') return 'Last name is required.';
          if (!/^[A-Za-z\s\-\']+$/.test(value)) return 'Last name can only contain letters, spaces, hyphens, and apostrophes.';
          if (value.length > 50) return 'Last name must not exceed 50 characters.';
          return '';
        },
        middle_name: function(value) {
          if (value && !/^[A-Za-z\s\-\']*$/.test(value)) return 'Middle name can only contain letters, spaces, hyphens, and apostrophes.';
          if (value && value.length > 50) return 'Middle name must not exceed 50 characters.';
          return '';
        },
        preferred_name: function(value) {
          if (value && !/^[A-Za-z\s\-\']*$/.test(value)) return 'Preferred name can only contain letters, spaces, hyphens, and apostrophes.';
          if (value && value.length > 50) return 'Preferred name must not exceed 50 characters.';
          return '';
        },
        personal_email: function(value) {
          if (!value || value.trim() === '') return '';
          const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
          if (!emailRegex.test(value)) return 'Please enter a valid email address.';
          if (value.length > 100) return 'Email must not exceed 100 characters.';
          return '';
        },
        phone: function(value) {
          if (!value || value.trim() === '') return 'Phone number is required.';
          const cleanPhone = value.replace(/\s/g, '');
          if (!/^[0-9]{11}$/.test(cleanPhone)) return 'Phone number must be exactly 11 digits.';
          return '';
        },
        dob: function(value) {
          if (!value) return '';
          const dobDate = new Date(value);
          const today = new Date();
          let age = today.getFullYear() - dobDate.getFullYear();
          const m = today.getMonth() - dobDate.getMonth();
          if (m < 0 || (m === 0 && today.getDate() < dobDate.getDate())) age--;

          if (age < 18) return 'Employee must be at least 18 years old.';
          if (age > 100) return 'Please enter a valid date of birth.';
          return '';
        },
        hire_date: function(value) {
          if (!value) return 'Hire date is required.';
          return '';
        },
        end_date: function(value) {
          if (!value) return '';
          const hireDate = document.querySelector('input[name="hire_date"]').value;
          if (hireDate && value <= hireDate) return 'End date must be after hire date.';
          return '';
        },
        department_id: function(value) {
          if (!value || value === '') return 'Please select department.';
          return '';
        },
        position_id: function(value) {
          if (!value || value === '') return 'Please select position.';
          return '';
        },
        status: function(value) {
          if (!value || value === '') return 'Please select status.';
          return '';
        },
        salary_currency: function(value) {
          if (!value) return '';
          if (!/^[A-Z]{3}$/.test(value.toUpperCase())) return 'Currency must be a 3-letter currency code (e.g., PHP, USD).';
          return '';
        },
        salary_amount: function(value) {
          if (!value) return '';
          if (isNaN(value) || value < 0) return 'Salary amount must be a positive number.';
          if (value > 9999999.99) return 'Salary amount is too high.';
          return '';
        }
      };

      // Function to show error for a field
      function showFieldError(field, errorMessage) {
        const wrapper = field.closest('div');
        const container = wrapper.parentElement;
        let errorDiv = container.querySelector('.field-error-message');

        field.classList.add('input-error');
        field.setAttribute('aria-invalid', 'true');

        if (!errorDiv) {
          errorDiv = document.createElement('div');
          errorDiv.className = 'field-error-message error-message';
          errorDiv.id = field.id + '-error';
          errorDiv.setAttribute('role', 'status');
          errorDiv.innerHTML = `<i data-lucide="alert-circle" class="w-4 h-4"></i> ${errorMessage}`;
          container.appendChild(errorDiv);
        } else {
          errorDiv.innerHTML = `<i data-lucide="alert-circle" class="w-4 h-4"></i> ${errorMessage}`;
        }
        const descriptions = new Set((field.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean));
        descriptions.add(errorDiv.id);
        field.setAttribute('aria-describedby', Array.from(descriptions).join(' '));
        lucide.createIcons();
      }

      // Function to remove error for a field
      function removeFieldError(field) {
        const wrapper = field.closest('div');
        const container = wrapper.parentElement;
        const errorDiv = container.querySelector('.field-error-message');

        field.classList.remove('input-error');
        field.removeAttribute('aria-invalid');
        if (errorDiv) {
          const descriptions = (field.getAttribute('aria-describedby') || '').split(/\s+/).filter(id => id && id !== errorDiv.id);
          if (descriptions.length) field.setAttribute('aria-describedby', descriptions.join(' '));
          else field.removeAttribute('aria-describedby');
        }

        if (errorDiv) {
          errorDiv.remove();
        }
      }

      // Add real-time validation to each field
      inputs.forEach(input => {
        const name = input.name;
        if (validators[name]) {
          // Validate on input
          input.addEventListener('input', function() {
            const error = validators[name](this.value);
            if (error) {
              showFieldError(this, error);
            } else {
              removeFieldError(this);
            }
          });

          // Validate on blur
          input.addEventListener('blur', function() {
            const error = validators[name](this.value);
            if (error) {
              showFieldError(this, error);
            } else {
              removeFieldError(this);
            }
          });
        }
      });

      // Special handling for end date that depends on hire date
      const hireDateInput = document.querySelector('input[name="hire_date"]');
      const endDateInput = document.querySelector('input[name="end_date"]');

      if (hireDateInput && endDateInput) {
        function validateEndDate() {
          const error = validators.end_date(endDateInput.value);
          if (error) {
            showFieldError(endDateInput, error);
          } else {
            removeFieldError(endDateInput);
          }
        }

        hireDateInput.addEventListener('change', validateEndDate);
        endDateInput.addEventListener('input', validateEndDate);
        endDateInput.addEventListener('blur', validateEndDate);
      }

      // Form submission validation
      form.addEventListener('submit', function(e) {
        let hasErrors = false;

        // Validate all fields
        inputs.forEach(input => {
          const name = input.name;
          if (validators[name]) {
            const error = validators[name](input.value);
            if (error) {
              showFieldError(input, error);
              hasErrors = true;
            } else {
              removeFieldError(input);
            }
          }
        });

        // Special validation for date relationship
        if (hireDateInput && endDateInput && endDateInput.value) {
          if (hireDateInput.value && endDateInput.value <= hireDateInput.value) {
            showFieldError(endDateInput, 'End date must be after hire date.');
            hasErrors = true;
          }
        }

        if (hasErrors) {
          e.preventDefault();

          // Scroll to first error
          const firstError = document.querySelector('.input-error');
          if (firstError) {
            firstError.scrollIntoView({ behavior: 'smooth', block: 'center' });
          }

          // Show summary message
          const errorSummary = document.createElement('div');
          errorSummary.className = 'mb-6 p-4 rounded-lg bg-red-100 text-red-800 border border-red-200';
          errorSummary.innerHTML = `
            <div class="flex items-center space-x-2 mb-2">
              <i data-lucide="alert-triangle" class="w-5 h-5"></i>
              <span class="font-medium">Please fix the errors below before submitting.</span>
            </div>
          `;

          const existingSummary = document.querySelector('.error-summary');
          if (existingSummary) {
            existingSummary.remove();
          }

          errorSummary.classList.add('error-summary');
          form.insertBefore(errorSummary, form.firstChild);
          lucide.createIcons();
        }
      });

      // Auto-capitalize currency
      const currencyInput = document.querySelector('input[name="salary_currency"]');
      if (currencyInput) {
        currencyInput.addEventListener('input', function() {
          this.value = this.value.toUpperCase();
        });
      }

      // Format phone number as user types (digits only)
      const phoneInput = document.querySelector('input[name="phone"]');
      if (phoneInput) {
        phoneInput.addEventListener('input', function() {
          this.value = this.value.replace(/\D/g, '');
        });
      }
    });
  </script>
</head>
<body class="h-screen overflow-hidden">

  <!-- FLEX LAYOUT: Sidebar + Main -->
  <div class="flex h-full">
<?php hr_shell_open('Employee | Add Employee', 'employee'); ?>

        <!-- Page Body -->
        <div class="hr-card page-panel">

          <!-- Message Display -->
          <?php if ($message): ?>
            <div class="hr-alert flex items-center space-x-2 <?= $messageType == 'success' ? 'hr-alert-success' : 'hr-alert-danger' ?>">
              <i data-lucide="<?= $messageType == 'success' ? 'check-circle' : 'alert-circle' ?>" class="w-5 h-5"></i>
              <span><?= htmlspecialchars($message) ?></span>
            </div>
          <?php endif; ?>

          <!-- Display validation errors (server-side) -->
          <?php if (!empty($errors) && $_SERVER['REQUEST_METHOD'] === 'POST'): ?>
            <div class="mb-6 p-4 rounded-lg bg-red-100 text-red-800 border border-red-200">
              <div class="flex items-center space-x-2 mb-2">
                <i data-lucide="alert-triangle" class="w-5 h-5"></i>
                <span class="font-medium">Please fix the following errors:</span>
              </div>
              <ul class="list-disc list-inside space-y-1 text-sm">
                <?php foreach ($errors as $error): ?>
                  <li><?= htmlspecialchars($error) ?></li>
                <?php endforeach; ?>
              </ul>
            </div>
          <?php endif; ?>

       <form method="post" class="space-y-6" novalidate>

    <!-- Personal Info -->
    <div class="border-b pb-6">
        <h3 class="text-lg font-medium text-gray-800 mb-4 flex items-center">
            <i data-lucide="user" class="w-5 h-5 mr-2"></i>
            Personal Information
        </h3>
        <div class="ui-form-grid grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <label for="employee_code" class="hr-label">Employee Code <span class="text-red-500">*</span></label>
                <div class="input-icon-wrapper ui-field ui-field-has-icon">
                    <i data-lucide="hash" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="text" name="employee_code" id="employee_code" aria-describedby="employee-code-help" placeholder="EMP001"
                           value="<?= htmlspecialchars($formData['employee_code'] ?? '') ?>"
                           class="hr-input ui-input"
                           required>
                </div>
                <p id="employee-code-help" class="text-xs text-gray-500 mt-1">Only letters, numbers, hyphens, and underscores allowed</p>
            </div>
            <div>
                <label for="first_name" class="hr-label">First Name <span class="text-red-500">*</span></label>
                <div class="input-icon-wrapper ui-field ui-field-has-icon">
                    <i data-lucide="user" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="text" name="first_name" id="first_name" placeholder="John"
                           value="<?= htmlspecialchars($formData['first_name'] ?? '') ?>"
                           class="hr-input ui-input" required>
                </div>
            </div>
            <div>
                <label for="middle_name" class="hr-label">Middle Name</label>
                <div class="input-icon-wrapper ui-field ui-field-has-icon">
                    <i data-lucide="user" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="text" name="middle_name" id="middle_name" placeholder="Michael"
                           value="<?= htmlspecialchars($formData['middle_name'] ?? '') ?>"
                           class="hr-input ui-input">
                </div>
            </div>
            <div>
                <label for="last_name" class="hr-label">Last Name <span class="text-red-500">*</span></label>
                <div class="input-icon-wrapper ui-field ui-field-has-icon">
                    <i data-lucide="user" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="text" name="last_name" id="last_name" placeholder="Doe"
                           value="<?= htmlspecialchars($formData['last_name'] ?? '') ?>"
                           class="hr-input ui-input" required>
                </div>
            </div>
            <div>
                <label for="preferred_name" class="hr-label">Preferred Name</label>
                <div class="input-icon-wrapper ui-field ui-field-has-icon">
                    <i data-lucide="star" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="text" name="preferred_name" id="preferred_name" placeholder="Johnny"
                           value="<?= htmlspecialchars($formData['preferred_name'] ?? '') ?>"
                           class="hr-input ui-input">
                </div>
            </div>
            <div>
                <label for="dob" class="hr-label">Date of Birth</label>
                <div class="input-icon-wrapper ui-field ui-field-has-icon">
                    <i data-lucide="calendar" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="date" name="dob" id="dob" aria-describedby="employee-dob-help"
                           value="<?= htmlspecialchars($formData['dob'] ?? '') ?>"
                           class="hr-input ui-input">
                </div>
                <p id="employee-dob-help" class="text-xs text-gray-500 mt-1">Employee must be at least 18 years old</p>
            </div>
            <div>
                <label for="gender" class="hr-label">Gender</label>
                <div class="input-icon-wrapper ui-field ui-field-has-icon">
                    <i data-lucide="users" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <select name="gender" id="gender" class="hr-input ui-input">
                        <option value="">Select Gender</option>
                        <option value="Male" <?= (isset($formData['gender']) && $formData['gender'] == 'Male') ? 'selected' : '' ?>>Male</option>
                        <option value="Female" <?= (isset($formData['gender']) && $formData['gender'] == 'Female') ? 'selected' : '' ?>>Female</option>
                        <option value="Other" <?= (isset($formData['gender']) && $formData['gender'] == 'Other') ? 'selected' : '' ?>>Other</option>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <!-- Contact Info -->
    <div class="border-b pb-6">
        <h3 class="text-lg font-medium text-gray-800 mb-4 flex items-center">
            <i data-lucide="mail" class="w-5 h-5 mr-2"></i>
            Contact Information
        </h3>
        <div class="ui-form-grid grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <label for="personal_email" class="hr-label">Personal Email</label>
                <div class="input-icon-wrapper ui-field ui-field-has-icon">
                    <i data-lucide="mail" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="email" name="personal_email" id="personal_email" placeholder="john@example.com"
                           value="<?= htmlspecialchars($formData['personal_email'] ?? '') ?>"
                           class="hr-input ui-input">
                </div>
            </div>
            <div>
                <label for="phone" class="hr-label">Phone Number <span class="text-red-500">*</span></label>
                <div class="input-icon-wrapper ui-field ui-field-has-icon">
                    <i data-lucide="phone" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="tel" name="phone" id="phone" aria-describedby="employee-phone-help" placeholder="09171234567"
                           value="<?= htmlspecialchars($formData['phone'] ?? '') ?>"
                           class="hr-input ui-input"
                           maxlength="11" inputmode="numeric" required>
                </div>
                <p id="employee-phone-help" class="text-xs text-gray-500 mt-1">Exactly 11 digits, no spaces or special characters</p>
            </div>
        </div>
    </div>

    <!-- Job Info -->
    <div class="border-b pb-6">
        <h3 class="text-lg font-medium text-gray-800 mb-4 flex items-center">
            <i data-lucide="briefcase" class="w-5 h-5 mr-2"></i>
            Employment Details
        </h3>
        <div class="ui-form-grid grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <label for="hire_date" class="hr-label">Hire Date <span class="text-red-500">*</span></label>
                <div class="input-icon-wrapper ui-field ui-field-has-icon">
                    <i data-lucide="calendar" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="date" name="hire_date" id="hire_date"
                           value="<?= htmlspecialchars($formData['hire_date'] ?? '') ?>"
                           class="hr-input ui-input" required>
                </div>
            </div>
            <div>
                <label for="end_date" class="hr-label">End Date</label>
                <div class="input-icon-wrapper ui-field ui-field-has-icon">
                    <i data-lucide="calendar" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="date" name="end_date" id="end_date" aria-describedby="employee-end-date-help"
                           value="<?= htmlspecialchars($formData['end_date'] ?? '') ?>"
                           class="hr-input ui-input">
                </div>
                <p id="employee-end-date-help" class="text-xs text-gray-500 mt-1">Must be after hire date if specified</p>
            </div>
            <div>
                <label for="department_id" class="hr-label">Department <span class="text-red-500">*</span></label>
                <div class="input-icon-wrapper ui-field ui-field-has-icon">
                    <i data-lucide="building" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <select name="department_id" id="department_id" class="hr-input ui-input" required>
                        <option value="">Select Department</option>
                        <?php
                        foreach ($departments as $d): ?>
                            <option value="<?php echo $d['department_id']; ?>"
                                <?= (isset($formData['department_id']) && $formData['department_id'] == $d['department_id']) ? 'selected' : '' ?>>
                                <?php echo htmlspecialchars($d['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div>
                <label for="position_id" class="hr-label">Position <span class="text-red-500">*</span></label>
                <div class="input-icon-wrapper ui-field ui-field-has-icon">
                    <i data-lucide="badge" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <select name="position_id" id="position_id" class="hr-input ui-input" required>
                        <option value="">Select Position</option>
                        <?php
                        foreach ($positions as $p): ?>
                            <?php $positionScope = hr_employee_position_department_scope($p); ?>
                            <option value="<?php echo htmlspecialchars($p['position_id'], ENT_QUOTES, 'UTF-8'); ?>"
                                data-department-id="<?= htmlspecialchars($positionScope ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                <?= (isset($formData['position_id']) && $formData['position_id'] == $p['position_id']) ? 'selected' : '' ?>>
                                <?php echo htmlspecialchars($p['title'] . ($positionScope === null ? ' · All departments' : ''), ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div>
                <label for="contract_type_id" class="hr-label">Employment Type<?php if (hr_scope('employee.edit') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/employee/contractType.php')) ?>">Manage types</a><?php endif; ?></label>
                <div class="input-icon-wrapper ui-field ui-field-has-icon">
                    <i data-lucide="file-text" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <select name="contract_type_id" id="contract_type_id" class="hr-input ui-input">
                        <option value="">Select Contract Type</option>
                        <?php
                        foreach ($contracts as $c): ?>
                            <option value="<?php echo $c['contract_type_id']; ?>"
                                <?= (isset($formData['contract_type_id']) && $formData['contract_type_id'] == $c['contract_type_id']) ? 'selected' : '' ?>>
                                <?php echo htmlspecialchars($c['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div>
                <label for="status" class="hr-label">Status <span class="text-red-500">*</span></label>
                <div class="input-icon-wrapper ui-field ui-field-has-icon">
                    <i data-lucide="activity" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <select name="status" id="status" class="hr-input ui-input" required>
                        <option value="">Select Status</option>
                        <?php
                        foreach ($statuses as $s): ?>
                            <option value="<?php echo $s['status_id']; ?>"
                                <?= (isset($formData['status']) && $formData['status'] == $s['status_id']) ? 'selected' : '' ?>>
                                <?php echo htmlspecialchars($s['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <!-- Salary Info -->
    <div>
        <h3 class="text-lg font-medium text-gray-800 mb-4 flex items-center">
            <i data-lucide="wallet" class="w-5 h-5 mr-2"></i>
            Compensation
        </h3>
        <div class="ui-form-grid grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <label for="salary_currency" class="hr-label">Currency</label>
                <div class="input-icon-wrapper ui-field ui-field-has-icon">
                    <i data-lucide="dollar-sign" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="text" name="salary_currency" id="salary_currency" aria-describedby="employee-currency-help"
                           value="<?= htmlspecialchars($formData['salary_currency'] ?? 'PHP') ?>"
                           class="hr-input ui-input"
                           placeholder="PHP" maxlength="3"
                           title="Please enter a 3-letter currency code">
                </div>
                <p id="employee-currency-help" class="text-xs text-gray-500 mt-1">3-letter currency code (e.g., PHP, USD)</p>
            </div>
            <div>
                <label for="salary_amount" class="hr-label">Salary Amount</label>
                <div class="input-icon-wrapper ui-field ui-field-has-icon">
                    <i data-lucide="credit-card" class="ui-field-icon w-4 h-4" aria-hidden="true"></i>
                    <input type="number" step="0.01" min="0" max="9999999.99" name="salary_amount" id="salary_amount"
                           value="<?= htmlspecialchars($formData['salary_amount'] ?? '') ?>"
                           placeholder="30000.00"
                           class="hr-input ui-input">
                </div>
            </div>
        </div>
    </div>

    <?php if (ua_creator_scope() !== null): ?>
    <label class="hr-check" style="align-items:flex-start;gap:10px">
        <input type="checkbox" name="create_account" value="1" <?= !isset($_POST['first_name']) || !empty($_POST['create_account']) ? 'checked' : '' ?>>
        <span><strong>Create a sign-in account</strong><br><small class="hr-muted">With the Employee role. An invite is emailed to the personal email; without one, a one-time password is shown here. Add more roles later in Create account or Roles.</small></span>
    </label>
    <?php endif; ?>

    <div class="flex flex-wrap items-center gap-3 pt-4">
        <button type="submit" class="ui-button ui-button-primary">
            <i data-lucide="user-plus" class="w-4 h-4"></i>
            <span>Add Employee</span>
        </button>
        <a href="employee.php" class="ui-button ui-button-secondary">
            <i data-lucide="x" class="w-4 h-4"></i>
            <span>Cancel</span>
        </a>
    </div>
</form>

        </div>
<?php hr_shell_close(); ?>
</div>
</body>
</html>
