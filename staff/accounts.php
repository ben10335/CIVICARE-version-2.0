<?php

// Include required files
require_once "../dbconn.php";
require_once "../civicare_functions.php";

// Initialize authentication
$auth = new Auth($pdo);

// Only System Admin and Barangay Secretary can access this page
$auth->require_role(['system_admin', 'secretary']);

// Initialize account management
$accounts = new MemberAccounts($pdo);

// Get currently logged-in administrator
$actor = $auth->user();

$policy = new RolePolicy($pdo);

// Holds the one-time password after a reset, so it can be read off the
// screen and handed to the staff member.
$new_password = '';
$new_password_for = '';

// Default notification values
$message = '';
$message_type = 'error';

// The page shows one thing at a time: the list of staff, or the
// form for making a new account (?add=1 in the address).
$show_add = isset($_GET['add']);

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

            // Written to the activity log so account creation can be
            // traced later. The role and the email are enough for that;
            // the password is never written anywhere but the hash.
            (new ActivityLogs($pdo))->insert_data(
                $actor['id'],
                'staff_created',
                'users',
                null,
                'Created a ' . $auth->role_label($values['role']) . ' account for ' . $values['email']
            );

            $message = 'Staff account created.';

            // Saved, so go back to the list.
            $show_add = false;

        }

        // ======================================
        // RESET A STAFF PASSWORD
        //
        // Only the System Administrator may do this, and only for a
        // Committee Head. An Barangay Secretary
        // password cannot be reset here: that would be a way into the
        // complaints and the residents' records through the front door,
        // which is what the role separation is meant to prevent.
        // ======================================

        elseif ($action === 'reset') {

            $reset_id = (int) ($_POST['id'] ?? 0);

            $new_password = $policy->make_temp_password();

            $reset_role = $accounts->resetPassword(
                $reset_id,
                $new_password,
                $actor['role']
            );

            $new_password_for = $auth->role_label($reset_role);

            // The record says whose password was reset and by whom. It
            // never holds the password or the hash.
            (new ActivityLogs($pdo))->insert_data(
                $actor['id'],
                'password_reset',
                'users',
                $reset_id,
                'Reset the password of staff account ' . $reset_id
            );

            $message = 'A new password was made. Copy it now: it is shown only this once.';
            $message_type = 'success';

        }

        // ======================================
        // ACTIVATE / DEACTIVATE ACCOUNT
        // ======================================

        elseif ($action === 'delete') {

            $delete_id = (int) ($_POST['id'] ?? 0);

            $accounts->deleteUser(
                $delete_id,
                (int) $actor['id'],
                $actor['role']
            );

            (new ActivityLogs($pdo))->insert_data(
                $actor['id'],
                'account_deleted',
                'users',
                $delete_id,
                'Staff account deleted'
            );

            $message = 'The account was deleted.';

        }

        elseif ($action === 'toggle') {

            $toggle_id = (int) ($_POST['id'] ?? 0);

            $accounts->toggleUser(
                $toggle_id,
                (int) $actor['id'],
                $actor['role']
            );

            (new ActivityLogs($pdo))->insert_data(
                $actor['id'],
                'account_status_changed',
                'users',
                $toggle_id,
                'Staff account turned on or off'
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
        if ($message_type !== 'success') {
            $message_type = 'success';
        }

    } catch (Throwable $e) {

        // Display error message
        $message = m1_error($e);

        // Something was wrong with the form, so keep it open and let
        // the administrator correct it.
        if (($_POST['action'] ?? '') === 'create') {
            $show_add = true;
        }
    }
}

// ==========================================
// RETRIEVE STAFF AND DEPARTMENTS
// ==========================================

// Get active committees, used both for the new-account form and for
// the committee filter. This is a list of names and ids only; it does
// not open committee management.
$departments = $accounts->departments(true);

// ==========================================
// SEARCH AND FILTER
// The narrowing is done in the query now, so role and committee can
// be filtered as well as status and the search words.
// ==========================================

$status = trim($_GET['status'] ?? '');
$search = trim($_GET['search'] ?? '');
$role_filter = trim($_GET['role_filter'] ?? '');
$department_filter = trim($_GET['department_filter'] ?? '');

if (!in_array($status, ['Active', 'Inactive'], true)) {
    $status = '';
}

if (
    !in_array(
        $role_filter,
        ['system_admin', 'secretary', 'kapitan', 'dept_head'],
        true
    )
) {
    $role_filter = '';
}

if (!ctype_digit($department_filter)) {
    $department_filter = '';
}

if (mb_strlen($search) > 100) {
    $search = mb_substr($search, 0, 100);
}

$shown_staff = $accounts->listStaff(
    $role_filter,
    $department_filter,
    $status,
    $search
);

// Suggestions for the search box.
//
// Every staff name and email, with no filter, so the list still offers
// a person the current filter is hiding. The browser does the matching
// itself through <datalist>; nothing is sent while the person types and
// there is no script on the page.
$search_suggestions = [];

foreach ($accounts->listStaff() as $one_suggestion) {

    $search_suggestions[] = $one_suggestion['first_name'] . ' ' . $one_suggestion['last_name'];

    if ($one_suggestion['email'] !== '') {
        $search_suggestions[] = $one_suggestion['email'];
    }
}

$search_suggestions = array_values(array_unique($search_suggestions));

// Set page title
$page_title = 'Staff Accounts';

// Include shared header
require '../includes/header.php';

?>

<?php if ($show_add): ?>

<!-- ======================================
     CREATE STAFF ACCOUNT FORM
     Shown only after the button is pressed.
====================================== -->


<div class="page-intro">
    <h1>Create a staff account</h1>
</div>

<section class="card wide-form">

    <p class="muted">
        System Administrators can create Barangay Secretary accounts.
        Both administrative roles can create Committee Head
        accounts.
    </p>

    <form method="post" class="row-form">

        <?= $auth->csrf_field() ?>

        <input type="hidden" name="action" value="create">

        <!-- Role, on a row of its own -->
        <div class="form-row">

            <div class="form-group">

                <label for="role">Role</label>

                <div class="req-field">

                    <select id="role" name="role" required>

                        <?php if ($actor['role'] === 'system_admin'): ?>
                            <option value="secretary">Barangay Secretary</option>
                            <option value="kapitan">Punong Barangay</option>
                        <?php endif; ?>

                        <option value="dept_head">Committee Head</option>

                    </select>

                    <span class="req">*</span>

                </div>

            </div>

        </div>

        <!-- The person's name, three to a row -->
        <div class="form-row cols-3">

            <div class="form-group">
                <label for="first_name">First name</label>
                <div class="req-field">
                    <input id="first_name" name="first_name" required>
                    <span class="req">*</span>
                </div>
            </div>

            <div class="form-group">
                <label for="middle_name">Middle name</label>
                <input id="middle_name" name="middle_name">
            </div>

            <div class="form-group">
                <label for="last_name">Last name</label>
                <div class="req-field">
                    <input id="last_name" name="last_name" required>
                    <span class="req">*</span>
                </div>
            </div>

        </div>

        <!-- How to reach them -->
        <div class="form-row cols-2">

            <div class="form-group">
                <label for="email">Email</label>
                <div class="req-field">
                    <input id="email" name="email" type="email" required>
                    <span class="req">*</span>
                </div>
            </div>

            <div class="form-group">
                <label for="contact_number">Contact number</label>
                <input id="contact_number" name="contact_number">
            </div>

        </div>

        <!-- Where they work -->
        <div class="form-row cols-2">

            <div class="form-group">

                <label for="department_id">Committee <span class="optional">Required for committee heads</span></label>

                <select id="department_id" name="department_id">

                    <option value="">No committee (Secretary or Punong Barangay)</option>

                    <?php foreach ($departments as $department): ?>
                        <option value="<?= m1h($department['id']) ?>">
                            <?= m1h($department['name']) ?>
                        </option>
                    <?php endforeach; ?>

                </select>


            </div>

            <div class="form-group">
                <label for="position">Position</label>
                <input id="position" name="position">
            </div>

        </div>

        <hr class="form-divider">

        <!-- The password they will be given, each on its own row -->
        <div class="form-row">

            <div class="form-group">
                <label for="password">Initial password <span class="optional">At least 10 characters</span></label>
                <div class="req-field">
                    <input id="password" name="password" type="password" minlength="10" required>
                    <span class="req">*</span>
                </div>
            </div>

        </div>

        <div class="form-row">

            <div class="form-group">
                <label for="confirm_password">Confirm password</label>
                <div class="req-field">
                    <input id="confirm_password" name="confirm_password" type="password" minlength="10" required>
                    <span class="req">*</span>
                </div>
            </div>

        </div>

        <div class="button-row">

            <button class="btn btn-primary"
                    data-confirm="Create this account?"
                    data-confirm-note="The person can log in straight away with the password you typed."
                    data-confirm-yes="Yes, create it">Create account</button>

            <a href="accounts.php" class="btn"
               data-confirm="Leave this form?"
               data-confirm-note="Anything you have typed will be lost."
               data-confirm-yes="Yes, leave">Cancel</a>

        </div>

    </form>

</section>

<?php else: ?>

<!-- ======================================
     EXISTING STAFF
====================================== -->


<div class="page-intro with-action">
    <div>
        <h1>Staff accounts</h1>
    </div>
    <a href="accounts.php?add=1" class="btn btn-primary" style="background:#176344;color:#fff;border:2px solid #176344;min-height:48px;padding:12px 20px;font-weight:700;display:inline-flex;align-items:center;justify-content:center;gap:8px;box-shadow:0 3px 10px #123c2d26"><span aria-hidden="true">+</span> Create a staff account</a>
</div>

<!-- Search and filter, all on one line -->
<section class="card">

    <form method="get" class="res-search filters-4">

        <div class="form-group">

            <label for="search">Search staff</label>

            <input
                id="search"
                name="search"
                value="<?= m1h($search) ?>"
                maxlength="100"
                placeholder="Name or email"
                list="search_suggestions"
                autocomplete="off"
            >

            <datalist id="search_suggestions">

                <?php foreach ($search_suggestions as $one_suggestion): ?>

                    <option value="<?= m1h($one_suggestion) ?>"></option>

                <?php endforeach; ?>

            </datalist>

        </div>

        <div class="form-group">

            <label for="role_filter">Role</label>

            <select id="role_filter" name="role_filter">

                <option value="">All roles</option>

                <?php foreach (
                    ['system_admin', 'secretary', 'kapitan', 'dept_head'] as $one_role
                ): ?>

                    <option
                        value="<?= m1h($one_role) ?>"
                        <?= $role_filter === $one_role ? 'selected' : '' ?>
                    >
                        <?= m1h($auth->role_label($one_role)) ?>
                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <div class="form-group">

            <label for="department_filter">Committee</label>

            <select id="department_filter" name="department_filter">

                <option value="">All committees</option>

                <?php foreach ($departments as $one_department): ?>

                    <option
                        value="<?= m1h($one_department['id']) ?>"
                        <?= $department_filter === (string) $one_department['id'] ? 'selected' : '' ?>
                    >
                        <?= m1h($one_department['name']) ?>
                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <div class="form-group">

            <label for="status">Status</label>

            <select id="status" name="status">

                <option value="">All</option>

                <option value="Active" <?= $status === 'Active' ? 'selected' : '' ?>>
                    Active
                </option>

                <option value="Inactive" <?= $status === 'Inactive' ? 'selected' : '' ?>>
                    Deactivated
                </option>

            </select>

        </div>

        <!-- Clears the search and every filter at once -->
        <a href="accounts.php" class="btn btn-icon res-clear-btn" title="Clear search" aria-label="Clear search">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M6 6l12 12M18 6L6 18"/>
            </svg>
        </a>

        <button class="btn res-search-btn" title="Search staff" aria-label="Search staff">

            <!-- Magnifying glass -->
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                <circle cx="11" cy="11" r="7"></circle>
                <line x1="16.5" y1="16.5" x2="21" y2="21"></line>
            </svg>

        </button>

    </form>

</section>

<?php if ($new_password !== ''): ?>

    <section class="card">
        <h2>The new password</h2>
        <p>
            For the <?= m1h($new_password_for) ?> account you just reset. Give it to
            them yourself and tell them to change it after they log in. It is
            shown only on this screen and is not kept anywhere in readable form.
        </p>
        <p><strong style="font-size:1.4em;letter-spacing:.08em"><?= m1h($new_password) ?></strong></p>
    </section>

<?php endif; ?>

<!-- ======================================
     STAFF LIST
====================================== -->

<?php if ($shown_staff): ?>

    <div class="res-list">

        <?php foreach ($shown_staff as $staff_member): ?>

            <?php
            // Everything the row needs, worked out once.
            $is_active = $staff_member['account_status'] === 'Active';
            $full_name = $staff_member['first_name'] . ' ' . $staff_member['last_name'];

            // A System Administrator cannot be switched off, nobody can
            // switch themselves off, and an Barangay Secretary cannot switch off
            // another Barangay Secretary.
            $can_toggle =
                $staff_member['role'] !== 'system_admin' &&
                $staff_member['id'] != $actor['id'] &&
                !(
                    $actor['role'] !== 'system_admin' &&
                    $staff_member['role'] === 'secretary'
                );

            // Only a Committee Head password may be reset
            // from here, and only by the System Administrator.
            $can_reset = $policy->can_reset_password(
                $actor['role'],
                $staff_member['role']
            );
            ?>

            <div class="res-row<?= $staff_member['id'] == $actor['id'] ? ' is-you' : '' ?><?= $staff_member['role'] === 'system_admin' ? ' is-protected' : '' ?>">

                <!-- Green when the account is active, red when it is not -->
                <span
                    class="res-dot <?= $is_active ? '' : 'inactive' ?>"
                    title="Account: <?= m1h($staff_member['account_status']) ?>"
                ></span>

                <span class="res-face as-text">
                    <?= m1h(mb_strtoupper(mb_substr($staff_member['first_name'], 0, 1) . mb_substr($staff_member['last_name'], 0, 1))) ?>
                </span>

                <div class="res-info">

                    <div class="res-line">

                        <span class="res-name">
                            <?= m1h($full_name) ?>
                        </span>

                    </div>

                    <p class="res-email">
                        <?= m1h($auth->role_label($staff_member['role'])) ?>
                        &middot;
                        <?= m1h($staff_member['department_name'] ?? 'No committee') ?>
                        &middot;
                        <?= m1h($staff_member['email']) ?>
                    </p>

                    <p class="res-email muted">
                        Created <?= m1h(date('m/d/Y', strtotime($staff_member['created_at']))) ?>
                        &middot;
                        Last login:
                        <?= $staff_member['last_login_at'] === null
                            ? 'Never'
                            : m1h(date('m/d/Y', strtotime($staff_member['last_login_at']))) ?>
                    </p>

                </div>

                <div class="res-actions">

                    <?php if ($can_reset): ?>

                        <form method="post">

                            <?= $auth->csrf_field() ?>

                            <input type="hidden" name="id" value="<?= m1h($staff_member['id']) ?>">
                            <input type="hidden" name="action" value="reset">

                            <button class="btn"
                                    data-confirm="Make a new password for this account?"
                                    data-confirm-note="The old password stops working at once. The new one is shown to you only this once, so write it down before you leave the page."
                                    data-confirm-yes="Yes, make one">Reset password</button>

                        </form>

                    <?php endif; ?>

                    <?php if ($can_toggle): ?>

                        <form method="post">

                            <?= $auth->csrf_field() ?>

                            <input type="hidden" name="id" value="<?= m1h($staff_member['id']) ?>">
                            <input type="hidden" name="action" value="toggle">

                            <button class="btn <?= $is_active ? 'btn-danger' : '' ?>"
                                    data-confirm="<?= $is_active ? 'Deactivate this account?' : 'Reactivate this account?' ?>"
                                    data-confirm-note="<?= m1h($full_name) ?><?= $is_active
                                        ? ' will not be able to log in until the account is turned back on.'
                                        : ' will be able to log in again.' ?>">
                                <?= $is_active ? 'Deactivate' : 'Reactivate' ?>
                            </button>

                        </form>

                        <form method="post">

                            <?= $auth->csrf_field() ?>

                            <input type="hidden" name="id" value="<?= m1h($staff_member['id']) ?>">
                            <input type="hidden" name="action" value="delete">

                            <button class="btn btn-danger"
                                    data-confirm="Delete this account?"
                                    data-confirm-note="<?= m1h($full_name) ?> will be removed from the list and can never log in again. The complaints and records they worked on are kept."
                                    data-confirm-yes="Yes, delete it">
                                Delete
                            </button>

                        </form>

                    <?php elseif ($staff_member['id'] == $actor['id']): ?>

                    <?php else: ?>

                        <span class="muted">No action</span>

                    <?php endif; ?>

                </div>

            </div>

        <?php endforeach; ?>

    </div>

<?php else: ?>

    <section class="card">
        <p class="muted">
            <?= ($status !== '' || $search !== '')
                ? 'No staff member matches your search.'
                : 'There are no staff accounts yet.' ?>
        </p>
    </section>

<?php endif; ?>

<?php endif; ?>

<?php require '../includes/footer.php'; ?>
