
<?php

// ==========================================
// INCLUDE REQUIRED FILES
// ==========================================

require_once "dbconn.php";
require_once "civicare_functions.php";

// Initialize authentication and account management
$auth = new Auth($pdo);
$accounts = new MemberAccounts($pdo);

// Redirect users who are already logged in
if ($auth->user()) {

    header(
        'Location: ' . BASE_URL . $auth->dashboard_url()
    );

    exit;
}

// Residents no longer sign themselves up. The barangay office makes the
// account, so this page is closed. Removing the link is not enough on
// its own: without this the address could still be typed in.
//
// The file is kept rather than deleted because MemberAccounts::register()
// is the same method the System Administrator's "Create a resident
// account" form calls, and because deleting a page from the repository
// would break anyone's bookmark with a blank 404 instead of a sentence
// that tells them what to do.
header(
    'Location: ' . BASE_URL . 'login.php?msg=no_self_signup'
);

exit;

// Default notification values
$message = '';
$message_type = 'error';

// ==========================================
// HANDLE REGISTRATION FORM
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Validate CSRF token
    $auth->check_csrf();

    // Collect registration information
    $values = [];

    $fields = [
        'first_name',
        'middle_name',
        'last_name',
        'email',
        'contact_number',
        'birthdate',
        'house_street',
        'purok'
    ];

    foreach ($fields as $field) {
        $values[$field] = trim($_POST[$field] ?? '');
    }

    // Get the submitted password
    $values['password'] = $_POST['password'] ?? '';

    try {

        // Check if passwords match
        if (
            $values['password'] !==
            ($_POST['confirm_password'] ?? '')
        ) {
            throw new InvalidArgumentException(
                'Passwords do not match.'
            );
        }

        // Register the citizen
        $accounts->register($values);

        // Redirect to login after successful registration
        header(
            'Location: ' . BASE_URL . 'login.php?msg=registered'
        );

        exit;

    } catch (Throwable $e) {

        // Display registration error
        $message = m1_error($e);
    }
}

// ==========================================
// PAGE SETTINGS
// ==========================================

$page_title = 'Citizen Registration';

// Include shared header
require 'includes/header.php';

?>

<!-- ======================================
     CITIZEN REGISTRATION FORM
====================================== -->

<div class="narrow-page">

    <a class="back-link" href="<?= BASE_URL ?>index.php">&larr; Back to Home</a>

    <section class="form-card">

        <p class="eyebrow">Resident registration</p>

        <h1>Create your account</h1>

        <p class="muted">
            After registration, your account will be Pending
            until the LGU Administrator verifies it.
        </p>

        <form method="post">

            <?= $auth->csrf_field() ?>

            <!-- ==================================
                 CITIZEN INFORMATION FIELDS
            ================================== -->

            <?php
            $form_fields = [
                'first_name'     => 'First name',
                'middle_name'    => 'Middle name (optional)',
                'last_name'      => 'Last name',
                'email'          => 'Email address',
                'contact_number' => 'Contact number',
                'birthdate'      => 'Birthdate',
                'house_street'   => 'House / Street',
                'purok'          => 'Purok'
            ];
            ?>

            <?php foreach ($form_fields as $field => $label): ?>

                <div class="form-group">

                    <label for="<?= m1h($field) ?>">
                        <?= m1h($label) ?>
                    </label>

                    <input
                        id="<?= m1h($field) ?>"
                        name="<?= m1h($field) ?>"
                        type="<?=
                            $field === 'email'
                            ? 'email'
                            : (
                                $field === 'birthdate'
                                ? 'date'
                                : 'text'
                            )
                        ?>"
                        value="<?= m1h($_POST[$field] ?? '') ?>"
                        <?= in_array(
                            $field,
                            ['middle_name', 'contact_number']
                        ) ? '' : 'required' ?>
                    >

                </div>

            <?php endforeach; ?>

            <!-- ==================================
                 PASSWORD FIELDS
            ================================== -->

            <div class="field-pair">

                <div class="form-group">

                    <label for="password">Password</label>

                    <div class="req-field">
                        <input
                            id="password"
                            name="password"
                            type="password"
                            minlength="10"
                            maxlength="72"
                            autocomplete="new-password"
                            required
                        >
                        <span class="req">*</span>
                    </div>

                    <span class="form-hint">At least 10 characters</span>

                </div>

                <div class="form-group">

                    <label for="confirm_password">Confirm password</label>

                    <div class="req-field">
                        <input
                            id="confirm_password"
                            name="confirm_password"
                            type="password"
                            minlength="10"
                            autocomplete="new-password"
                            required
                        >
                        <span class="req">*</span>
                    </div>

                </div>

            </div>

            <!-- ==================================
                 REGISTRATION BUTTON
            ================================== -->

            <button
                class="btn btn-primary btn-block"
                type="submit"
            >
                Create my account
            </button>

        </form>

        <p class="center-link">
            <a href="<?= BASE_URL ?>login.php">
                Already have an account? Log in
            </a>
        </p>

    </section>

</div>

<?php require 'includes/footer.php'; ?>
