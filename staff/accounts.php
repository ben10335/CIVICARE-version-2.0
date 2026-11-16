
<?php

// Include required files
require_once '../dbconn.php';
require_once '../civicare_functions.php';
require_once '../member1_bootstrap.php';

// Initialize authentication
$auth = new Auth($pdo);

// Only System Admin and LGU Admin can access this page
$auth->require_role(['system_admin', 'lgu_admin']);

// Initialize account management
$accounts = new MemberAccounts($pdo);

// Get currently logged-in administrator
$actor = $auth->user();

// Default notification values
$message = '';
$message_type = 'error';

// ==========================================
// HANDLE FORM SUBMISSION
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Validate CSRF token
    $auth->check_csrf();

    try {

        // Determine the submitted action
        $action = $_POST['action'] ?? '';

        // ======================================
        // CREATE STAFF ACCOUNT
        // ======================================

        if ($action === 'create') {

            // Collect form input values
            $values = [];

            $fields = [
                'role',
                'first_name',
                'middle_name',
                'last_name',
                'email',
                'contact_number',
                'department_id',
                'position'
            ];

            foreach ($fields as $field) {
                $values[$field] = trim($_POST[$field] ?? '');
            }

            // Get password
            $values['password'] = $_POST['password'] ?? '';

            // Check if passwords match
            if (
                $values['password'] !==
                ($_POST['confirm_password'] ?? '')
            ) {
                throw new InvalidArgumentException(
                    'Passwords do not match.'
                );
            }

            // Create the staff account
            $accounts->createStaff(
                $values,
                $actor['role']
            );

            $message = 'Staff account created.';

        }

        // ======================================
        // ACTIVATE / DEACTIVATE ACCOUNT
        // ======================================

        elseif ($action === 'toggle') {

            $accounts->toggleUser(
                (int) ($_POST['id'] ?? 0),
                (int) $actor['id'],
                $actor['role']
            );

            $message = 'Account status updated.';

        }

        // Handle invalid action
        else {
            throw new InvalidArgumentException(
                'Invalid action.'
            );
        }

        // Set success notification
        $message_type = 'success';

    } catch (Throwable $e) {

        // Display error message
        $message = m1_error($e);
    }
}

// ==========================================
// RETRIEVE STAFF AND DEPARTMENTS
// ==========================================

// Get existing staff accounts
$staff = $accounts->listStaff();

// Get active departments
$departments = $accounts->departments(true);

// Set page title
$page_title = 'Staff Accounts';

// Include shared header
require '../includes/header.php';

?>

<a class="back-link" href="<?= BASE_URL ?>staff/dashboard.php">&larr; Back to Home</a>

<div class="page-intro">
    <p class="eyebrow">Manage records</p>
    <h1>Staff accounts</h1>
    <p>Manage accounts for barangay administrators, department heads, and personnel.</p>
</div>

<!-- ======================================
     CREATE STAFF ACCOUNT FORM
====================================== -->

<section class="card">

    <h2>Create a staff account</h2>

    <p class="muted">
        System Administrators can create LGU Administrator accounts.
        Both administrative roles can create Department Head
        and Personnel accounts.
    </p>

    <form method="post">

        <?= $auth->csrf_field() ?>

        <input
            type="hidden"
            name="action"
            value="create"
        >

        <!-- Select staff role -->
        <div class="form-group">

            <label>Role</label>

            <select name="role" required>

                <?php if ($actor['role'] === 'system_admin'): ?>

                    <option value="lgu_admin">
                        LGU Administrator
                    </option>

                <?php endif; ?>

                <option value="dept_head">
                    Department Head
                </option>

                <option value="personnel">
                    Government Personnel
                </option>

            </select>

        </div>

        <!-- Staff information fields -->
        <?php
        $form_fields = [
            'first_name'     => 'First name',
            'middle_name'    => 'Middle name',
            'last_name'      => 'Last name',
            'email'          => 'Email',
            'contact_number' => 'Contact number',
            'position'       => 'Position'
        ];
        ?>

        <?php foreach ($form_fields as $field => $label): ?>

            <div class="form-group">

                <label>
                    <?= m1h($label) ?>
                </label>

                <input
                    name="<?= m1h($field) ?>"
                    <?= in_array(
                        $field,
                        ['first_name', 'last_name', 'email']
                    ) ? 'required' : '' ?>
                >

            </div>

        <?php endforeach; ?>

        <!-- Select department -->
        <div class="form-group">

            <label>
                Department (required for heads/personnel)
            </label>

            <select name="department_id">

                <option value="">
                    No department (LGU Admin)
                </option>

                <?php foreach ($departments as $department): ?>

                    <option value="<?= m1h($department['id']) ?>">
                        <?= m1h($department['name']) ?>
                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <!-- Initial password -->
        <div class="form-group">

            <label>
                Initial password (10+ characters)
            </label>

            <input
                name="password"
                type="password"
                minlength="10"
                required
            >

        </div>

        <!-- Confirm password -->
        <div class="form-group">

            <label>Confirm password</label>

            <input
                name="confirm_password"
                type="password"
                minlength="10"
                required
            >

        </div>

        <!-- Submit button -->
        <button class="btn btn-primary">
            Create account
        </button>

    </form>

</section>

<!-- ======================================
     EXISTING STAFF ACCOUNTS
====================================== -->

<div class="section-heading">
    <h2>Existing staff</h2>
</div>

<?php foreach ($staff as $staff_member): ?>

    <section class="card">

        <!-- Staff name and account status -->
        <div class="card-top">

            <h2>
                <?= m1h(
                    $staff_member['first_name'] . ' ' .
                    $staff_member['last_name']
                ) ?>
            </h2>

            <span class="status <?= m1h(strtolower($staff_member['account_status'])) ?>">
                <?= m1h($staff_member['account_status']) ?>
            </span>

        </div>

        <!-- Staff account information -->
        <p class="muted">
            <?= m1h(
                $auth->role_label($staff_member['role'])
            ) ?>

            &middot;

            <?= m1h(
                $staff_member['department_name']
                ?? 'No department'
            ) ?>

            &middot;

            <?= m1h($staff_member['email']) ?>
        </p>

        <!-- ==================================
             ACCOUNT STATUS CONTROL
        ================================== -->

        <?php if (
            $staff_member['role'] !== 'system_admin' &&
            !(
                $actor['role'] !== 'system_admin' &&
                $staff_member['role'] === 'lgu_admin'
            ) &&
            $staff_member['id'] != $actor['id']
        ): ?>

            <div class="card-actions">

                <form method="post">

                    <?= $auth->csrf_field() ?>

                    <input
                        type="hidden"
                        name="action"
                        value="toggle"
                    >

                    <input
                        type="hidden"
                        name="id"
                        value="<?= m1h($staff_member['id']) ?>"
                    >

                    <button class="btn <?= $staff_member['account_status'] === 'Active' ? 'btn-danger' : '' ?>">

                        <?=
                            $staff_member['account_status'] === 'Active'
                            ? 'Deactivate'
                            : 'Reactivate'
                        ?>

                    </button>

                </form>

            </div>

        <?php endif; ?>

    </section>

<?php endforeach; ?>

<?php require '../includes/footer.php'; ?>
