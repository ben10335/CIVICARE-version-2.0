<?php

require_once "../dbconn.php";
require_once "../civicare_functions.php";

$auth = new Auth($pdo);

$auth->require_role(['system_admin', 'lgu_admin']);

$accounts = new MemberAccounts($pdo);

$policy = new RolePolicy($pdo);

$actor = $auth->user();

// New accounts are made Verified, so the Verify and Reject buttons only
// appear on the older rows that are still Pending or Rejected, and only
// for the LGU Administrator. Deciding whether somebody really lives in
// the barangay is barangay work.
$can_verify = $policy->can_verify_citizens($actor['role']);

$mask_details = !$policy->can_view_citizen_details($actor['role']);

// The name and the email are shown in full to whoever manages the
// accounts. $mask_details still decides which columns are read from
// the database, so the contact number is not fetched at all.
$show_email = $policy->can_view_account_email($actor['role']);
$show_name = $policy->can_view_account_name($actor['role']);

// The System Administrator may give a locked-out resident a new
// password. The password is made by the system, shown once on this
// page, and never stored in readable form or written to the log.
$can_reset = $policy->can_reset_password($actor['role'], 'citizen');

// Residents no longer sign themselves up: the barangay office makes the
// account for them. Both administrators can do it, because both sit in
// that office and both already hold the records the form is copied
// from.
//
// The account is created Verified. Whoever fills in the form has
// already identified the person from the barangay's own records, so
// there is nobody left to check them against; leaving it Pending would
// only lock out a resident the office itself vouched for.
$can_create = $policy->can_manage_accounts($actor['role']);

// Which account is having its password changed, when the reset form is
// open. Nothing is generated: the resident types their own password,
// the same as on the new-account form.
$reset_id = 0;

// What was typed into the new-account form, so nothing is lost when the
// form comes back with an error.
$values = [
    'first_name'     => '',
    'middle_name'    => '',
    'last_name'      => '',
    'email'          => '',
    'contact_number' => '',
    'birthdate'      => '',
    'house_street'   => '',
    'purok'          => '',
];

$message = '';
$message_type = 'error';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $auth->check_csrf();

    try {

        $action = $_POST['action'] ?? '';

        // Creating an account has no id to check yet; everything else
        // acts on an account that already exists.
        if ($action !== 'create') {

            $id = (int) ($_POST['id'] ?? 0);

            if ($id <= 0) {
                throw new InvalidArgumentException(
                    'Invalid citizen ID.'
                );
            }
        }

        if ($action === 'create') {

            if (!$can_create) {
                $policy->block($actor['id'], 'creating a resident account');
            }

            foreach (array_keys($values) as $field) {
                $values[$field] = trim($_POST[$field] ?? '');
            }

            // The first password is typed here, the same as on the staff
            // account form. Only the hash is saved; the password itself
            // is never stored or written to the log.
            $values['password'] = $_POST['password'] ?? '';

            if (
                $values['password'] !==
                ($_POST['confirm_password'] ?? '')
            ) {
                throw new InvalidArgumentException(
                    'Passwords do not match.'
                );
            }

            // The box is typed as MM/DD/YYYY, which is how this system
            // shows a date. The database keeps YYYY-MM-DD, so it is
            // turned round before the account is made. The typed text
            // is left alone, so the form comes back as the person wrote
            // it if anything else is wrong.
            $to_save = $values;

            if ($to_save['birthdate'] !== '' && strtotime($to_save['birthdate']) !== false) {
                $to_save['birthdate'] = date('Y-m-d', strtotime($to_save['birthdate']));
            }

            $accounts->register($to_save);

            (new ActivityLogs($pdo))->insert_data(
                $actor['id'],
                'citizen_registered',
                'users',
                null,
                'Created a resident account for ' . $values['email']
            );

            $message = 'The account was created. The resident can log in and send a complaint right away.';
            $message_type = 'success';

            // Start the form empty again. The password is not among
            // the fields the form fills back in, so there is nothing to
            // clear there.
            foreach (array_keys($values) as $field) {
                $values[$field] = '';
            }

        }

        elseif ($action === 'verify') {

            // Checked on the server, so a hand-made POST cannot slip a
            // verification decision past the hidden buttons.
            if (!$can_verify) {
                $policy->block($actor['id'], 'resident verification');
            }

            $accounts->verify(
                $id,
                (int) $actor['id'],
                $_POST['status'] ?? '',
                trim($_POST['remarks'] ?? '')
            );

            (new ActivityLogs($pdo))->insert_data(
                $actor['id'],
                'citizen_verification',
                'users',
                $id,
                'Verification decision: ' .
                ($_POST['status'] ?? '')
            );

        }

        elseif ($action === 'reset') {

            if (!$can_reset) {
                $policy->block($actor['id'], 'resident password reset');
            }

            $password = $_POST['password'] ?? '';

            if (
                $password !==
                ($_POST['confirm_password'] ?? '')
            ) {
                $reset_id = $id;

                throw new InvalidArgumentException(
                    'Passwords do not match.'
                );
            }

            $accounts->resetPassword(
                $id,
                $password,
                $actor['role']
            );

            // The record says whose password was reset and by whom. It
            // never holds the password or the hash.
            (new ActivityLogs($pdo))->insert_data(
                $actor['id'],
                'password_reset',
                'users',
                $id,
                'Reset the password of resident account ' . $id
            );

            $message = 'The password was changed. The resident can use it the next time they log in.';
            $message_type = 'success';

        }

        elseif ($action === 'toggle') {

            $accounts->toggleUser(
                $id,
                (int) $actor['id'],
                $actor['role']
            );

            // Turning an account on or off is account administration, so
            // it is written to the activity log with the account number
            // only, never with a name or a password.
            (new ActivityLogs($pdo))->insert_data(
                $actor['id'],
                'account_status_changed',
                'users',
                $id,
                'Resident account turned on or off'
            );

        }

        else {
            throw new InvalidArgumentException(
                'Invalid action.'
            );
        }

        if ($message === '') {
            $message = 'Changes saved.';
            $message_type = 'success';
        }

    } catch (Throwable $e) {

        // Keep the reset form open so the password can be typed again.
        if (($_POST['action'] ?? '') === 'reset') {
            $reset_id = (int) ($_POST['id'] ?? 0);
        }

        $message = m1_error($e);
    }
}

// One thing per screen: the list, the new-account form (?add=1), or the
// password form for one account (?reset=<id>).
$show_add = isset($_GET['add']) && $can_create;

if ($message_type === 'error' && ($_POST['action'] ?? '') === 'create') {
    $show_add = true;
}

if ($reset_id === 0 && $can_reset && isset($_GET['reset'])) {
    $reset_id = (int) $_GET['reset'];
}

if (!$can_reset || $message_type === 'success') {
    $reset_id = 0;
}

if ($reset_id > 0) {
    $show_add = false;
}

// No verification filter on the page any more; an empty status means
// every resident. The two list methods still take the argument, so it
// is passed as it is.
$status = '';
$search = trim($_GET['search'] ?? '');

// The System Administrator reads a shorter row: no contact number, no
// address, no birthdate. Those columns are never fetched.
if ($mask_details) {
    $rows = $accounts->listCitizenAccounts($status, $search);
} else {
    $rows = $accounts->listCitizens($status, $search);
}

// Suggestions for the search box.
//
// Only for a role that is allowed to read a resident's real name. Where
// the names are masked on this page there are no suggestions at all: a
// list of J*** D*** helps nobody, and a list of the real ones would
// hand over exactly what the masking is there to withhold.
$search_suggestions = [];

if ($show_name) {

    foreach ($accounts->listCitizens() as $one_suggestion) {

        $search_suggestions[] = $one_suggestion['first_name'] . ' ' . $one_suggestion['last_name'];

        if ($one_suggestion['email'] !== '') {
            $search_suggestions[] = $one_suggestion['email'];
        }
    }

    $search_suggestions = array_values(array_unique($search_suggestions));
}

$page_title = $can_verify ? 'Citizen Accounts' : 'Resident Accounts';

require '../includes/header.php';

?>

<?php if ($actor['role'] !== 'system_admin'): ?>
    <a class="back-link" href="<?= BASE_URL ?>staff/dashboard.php">&larr; Back to Home</a>
<?php endif; ?>

<div class="page-intro<?= $can_create ? ' with-action' : '' ?>">

    <div>
        <p class="eyebrow"><?= $can_verify ? 'Manage records' : 'Account management' ?></p>
        <h1>Resident accounts</h1>
    </div>

    <?php if ($can_create && !$show_add): ?>
        <a href="citizens.php?add=1" class="btn btn-primary">Create a resident account</a>
    <?php endif; ?>

</div>

<?php if ($reset_id > 0): ?>

<!-- ======================================
     CHANGE ONE RESIDENT'S PASSWORD
     The resident types it in front of you. Nothing is generated and
     nothing is shown back on the screen afterwards.
====================================== -->

<?php
$reset_name = '';

foreach ($rows as $one) {
    if ((int) $one['id'] === $reset_id) {
        $reset_name = $show_name
            ? $one['first_name'] . ' ' . $one['last_name']
            : $policy->mask_name($one['first_name'] . ' ' . $one['last_name']);
    }
}
?>

<section class="card form-card">

    <h2>New password<?= $reset_name !== '' ? ' for ' . m1h($reset_name) : '' ?></h2>

    <form method="post">

        <?= $auth->csrf_field() ?>

        <input type="hidden" name="action" value="reset">
        <input type="hidden" name="id" value="<?= m1h($reset_id) ?>">

        <div class="form-group">
            <label for="reset_password">1. New password</label>
            <div class="req-field">
                <input id="reset_password" name="password" type="password" minlength="10" required autocomplete="new-password">
                <span class="req">*</span>
            </div>
        </div>

        <div class="form-group">
            <label for="reset_confirm">2. Confirm password</label>
            <div class="req-field">
                <input id="reset_confirm" name="confirm_password" type="password" minlength="10" required autocomplete="new-password">
                <span class="req">*</span>
            </div>
        </div>

        <div class="button-row">

            <button class="btn btn-primary"
                    data-confirm="Change this password?"
                    data-confirm-note="The old password stops working at once."
                    data-confirm-yes="Yes, change it">Save password</button>

            <a href="citizens.php" class="btn">Cancel</a>

        </div>

    </form>

</section>

<?php elseif ($show_add): ?>

<!-- ======================================
     NEW RESIDENT ACCOUNT
     The same MemberAccounts::register() the public sign-up page used
     to call, so the rules and the checks are unchanged.
====================================== -->

<section class="card form-card wide-form">

    <form method="post" class="row-form">

        <?= $auth->csrf_field() ?>

        <input type="hidden" name="action" value="create">

        <!-- The three parts of the name sit on one line. They drop to
             one per line on a narrow screen; .form-row already does
             that. -->
        <div class="form-row cols-3">

            <div class="form-group">
                <label for="first_name">1. First name</label>
                <div class="req-field">
                    <input id="first_name" name="first_name" maxlength="50" required
                           value="<?= m1h($values['first_name']) ?>">
                    <span class="req">*</span>
                </div>
            </div>

            <div class="form-group">
                <label for="middle_name">2. Middle name</label>
                <input id="middle_name" name="middle_name" maxlength="50"
                       value="<?= m1h($values['middle_name']) ?>">
            </div>

            <div class="form-group">
                <label for="last_name">3. Last name</label>
                <div class="req-field">
                    <input id="last_name" name="last_name" maxlength="50" required
                           value="<?= m1h($values['last_name']) ?>">
                    <span class="req">*</span>
                </div>
            </div>

        </div>

        <!-- How to reach them -->
        <div class="form-row cols-2">

            <div class="form-group">
                <label for="email">4. Email address</label>
                <div class="req-field">
                    <input type="email" id="email" name="email" maxlength="100" required
                           value="<?= m1h($values['email']) ?>">
                    <span class="req">*</span>
                </div>
            </div>

            <div class="form-group">
                <label for="contact_number">5. Mobile number</label>
                <input id="contact_number" name="contact_number" maxlength="20"
                       value="<?= m1h($values['contact_number']) ?>">
            </div>

        </div>

        <!-- Where they live -->
        <div class="form-row cols-2">

            <div class="form-group">
                <label for="house_street">6. House number and street</label>
                <div class="req-field">
                    <input id="house_street" name="house_street" maxlength="150" required
                           value="<?= m1h($values['house_street']) ?>">
                    <span class="req">*</span>
                </div>
            </div>

            <div class="form-group">
                <label for="purok">7. Purok</label>
                <div class="req-field">
                    <input id="purok" name="purok" maxlength="50" required
                           value="<?= m1h($values['purok']) ?>">
                    <span class="req">*</span>
                </div>
            </div>

        </div>

        <!-- On its own line: a date box beside a text box looks wrong,
             and this is the one field that is easiest to mistype. -->
        <div class="form-group">
            <label for="birthdate">8. Birthdate</label>
            <div class="req-field has-icon">
                <input type="text" id="birthdate" name="birthdate" required
                       class="date-box" placeholder="MM/DD/YYYY" inputmode="numeric"
                       maxlength="10" pattern="(0[1-9]|1[0-2])/(0[1-9]|[12][0-9]|3[01])/[0-9]{4}"
                       title="Type the date as MM/DD/YYYY"
                       value="<?= m1h($values['birthdate']) ?>">
                <span class="req">*</span>
            </div>
        </div>

        <!-- The password they will be given, the same two boxes as the
             staff account form. It is never filled back in after an
             error: the person types it again. -->
        <div class="form-row cols-2">

            <div class="form-group">
                <label for="password">9. Initial password</label>
                <div class="req-field">
                    <input id="password" name="password" type="password" minlength="10" required>
                    <span class="req">*</span>
                </div>
            </div>

            <div class="form-group">
                <label for="confirm_password">10. Confirm password</label>
                <div class="req-field">
                    <input id="confirm_password" name="confirm_password" type="password" minlength="10" required>
                    <span class="req">*</span>
                </div>
            </div>

        </div>

        <div class="button-row">

            <button class="btn btn-primary"
                    data-confirm="Create this account?"
                    data-confirm-note="A password will be shown to you once. Write it down before you leave the page."
                    data-confirm-yes="Yes, create it">Create account</button>

            <a href="citizens.php" class="btn"
               data-confirm="Leave this form?"
               data-confirm-note="Anything you have typed will be lost."
               data-confirm-yes="Yes, leave">Cancel</a>

        </div>

    </form>

</section>

<?php else: ?>

<section class="card">

    <form method="get" class="res-search">

        <div class="form-group">

            <label for="search">Search name or email</label>

            <input
                id="search"
                name="search"
                value="<?= m1h($search) ?>"
                maxlength="100"
                <?= count($search_suggestions) > 0 ? 'list="search_suggestions" autocomplete="off"' : '' ?>
            >

            <?php if (count($search_suggestions) > 0): ?>

                <datalist id="search_suggestions">

                    <?php foreach ($search_suggestions as $one_suggestion): ?>

                        <option value="<?= m1h($one_suggestion) ?>"></option>

                    <?php endforeach; ?>

                </datalist>

            <?php endif; ?>

        </div>

        <button class="btn res-search-btn" title="Show residents" aria-label="Show residents">

            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                <circle cx="11" cy="11" r="7"></circle>
                <line x1="16.5" y1="16.5" x2="21" y2="21"></line>
            </svg>

        </button>

    </form>

</section>

<?php if ($rows): ?>

    <div class="res-list">

        <?php foreach ($rows as $citizen): ?>

            <?php
            $is_active   = $citizen['account_status'] === 'Active';
            $is_verified = $citizen['verification_status'] === 'Verified';
            $full_name   = $citizen['first_name'] . ' ' . $citizen['last_name'];
            $dialog_id   = 'reject-' . (int) $citizen['id'];

            // What is printed on the page. For the System Administrator
            // the masking happens here, on the server, so the real name
            // is not in the HTML source either.
            $shown_name  = $show_name ? $full_name : $policy->mask_name($full_name);
            $shown_email = $show_email ? $citizen['email'] : $policy->mask_email($citizen['email']);
            ?>

            <div class="res-row">

                <span
                    class="res-dot <?= $is_active ? '' : 'inactive' ?>"
                    title="Account: <?= m1h($citizen['account_status']) ?>"
                ></span>

                <?php if ($show_name): ?>

                    <?php if (($citizen['avatar'] ?? null) !== null): ?>
                        <img class="res-face" src="<?= BASE_URL ?>uploads/avatars/<?= m1h($citizen['avatar']) ?>" alt="">
                    <?php else: ?>
                        <span class="res-face as-text">
                            <?= m1h(mb_strtoupper(mb_substr($citizen['first_name'], 0, 1) . mb_substr($citizen['last_name'], 0, 1))) ?>
                        </span>
                    <?php endif; ?>

                <?php endif; ?>

                <div class="res-info">

                    <div class="res-line">

                        <span class="res-name">
                            <?= m1h($shown_name) ?>
                        </span>

                        <span class="status <?= m1h(strtolower($citizen['verification_status'])) ?>">
                            <?= m1h($citizen['verification_status']) ?>
                        </span>

                    </div>

                    <p class="res-email">
                        <?= m1h($shown_email) ?>
                    </p>

                    <?php if ($mask_details): ?>

                        <p class="res-email muted">
                            Account no. <?= m1h($citizen['id']) ?>
                            &middot;
                            Created <?= m1h(date('m/d/Y', strtotime($citizen['created_at']))) ?>
                            &middot;
                            Last login:
                            <?= $citizen['last_login_at'] === null
                                ? 'Never'
                                : m1h(date('m/d/Y', strtotime($citizen['last_login_at']))) ?>
                        </p>

                    <?php endif; ?>

                </div>

                <div class="res-actions">

                    <?php if ($can_verify && !$is_verified): ?>

                        <form method="post">

                            <?= $auth->csrf_field() ?>

                            <input type="hidden" name="id" value="<?= m1h($citizen['id']) ?>">
                            <input type="hidden" name="action" value="verify">
                            <input type="hidden" name="status" value="Verified">
                            <input type="hidden" name="remarks" value="">

                            <button class="btn btn-primary"
                                    data-confirm="Verify this resident?"
                                    data-confirm-note="<?= m1h($full_name) ?> will be able to submit complaints."
                                    data-confirm-yes="Yes, verify">Verify</button>

                        </form>

                        <button
                            type="button"
                            class="btn btn-danger"
                            onclick="document.getElementById('<?= $dialog_id ?>').showModal()"
                        >
                            Reject
                        </button>

                    <?php endif; ?>

                    <?php if ($can_reset): ?>

                        <a class="btn" href="citizens.php?reset=<?= m1h($citizen['id']) ?>">Reset password</a>

                    <?php endif; ?>

                    <form method="post">

                        <?= $auth->csrf_field() ?>

                        <input type="hidden" name="id" value="<?= m1h($citizen['id']) ?>">
                        <input type="hidden" name="action" value="toggle">

                        <button class="btn res-toggle"
                                data-confirm="<?= $is_active ? 'Deactivate this account?' : 'Reactivate this account?' ?>"
                                data-confirm-note="<?= m1h($shown_name) ?><?= $is_active
                                    ? ' will not be able to log in until the account is turned back on.'
                                    : ' will be able to log in again.' ?>">
                            <?= $is_active ? 'Deactivate' : 'Reactivate' ?>
                        </button>

                    </form>

                </div>

            </div>

            <?php if ($can_verify && !$is_verified): ?>

                <dialog id="<?= $dialog_id ?>" class="res-dialog">

                    <div class="res-dialog-body">

                        <h2>Reject this account</h2>

                        <p class="muted">
                            <?= m1h($full_name) ?> will see this reason, so please
                            say plainly what is missing or wrong.
                        </p>

                        <form method="post">

                            <?= $auth->csrf_field() ?>

                            <input type="hidden" name="id" value="<?= m1h($citizen['id']) ?>">
                            <input type="hidden" name="action" value="verify">
                            <input type="hidden" name="status" value="Rejected">

                            <div class="form-group">

                                <label for="remarks-<?= m1h($citizen['id']) ?>">
                                    Reason for rejecting
                                </label>

                                <textarea
                                    id="remarks-<?= m1h($citizen['id']) ?>"
                                    name="remarks"
                                    maxlength="255"
                                    required
                                    placeholder="Example: The purok and street address do not match our records."
                                ></textarea>

                                <span class="form-hint">Up to 255 characters.</span>

                            </div>

                            <div class="button-row">

                                <button class="btn btn-danger">Reject account</button>

                                <button
                                    type="button"
                                    class="btn"
                                    onclick="document.getElementById('<?= $dialog_id ?>').close()"
                                >
                                    Cancel
                                </button>

                            </div>

                        </form>

                    </div>

                </dialog>

            <?php endif; ?>

        <?php endforeach; ?>

    </div>

<?php else: ?>

    <section class="card">
        <p class="muted">No citizens found.</p>
    </section>

<?php endif; ?>

<?php endif; /* the new-account form, or the list */ ?>

<?php require '../includes/footer.php'; ?>