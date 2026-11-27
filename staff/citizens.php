<?php

require_once "../dbconn.php";
require_once "../civicare_functions.php";

$auth = new Auth($pdo);

$auth->require_role(['system_admin', 'lgu_admin']);

$accounts = new MemberAccounts($pdo);

$policy = new RolePolicy($pdo);

$actor = $auth->user();

// Verification is a barangay decision: somebody checks the resident
// against the barangay records. The System Administrator only keeps the
// accounts working, so that role sees the page with the names and email
// addresses masked and without the Verify and Reject buttons.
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

// Holds the one-time password after a reset, so it can be read off the
// screen and passed to the resident.
$new_password = '';

$message = '';
$message_type = 'error';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $auth->check_csrf();

    try {

        $id = (int) ($_POST['id'] ?? 0);

        if ($id <= 0) {
            throw new InvalidArgumentException(
                'Invalid citizen ID.'
            );
        }

        $action = $_POST['action'] ?? '';

        if ($action === 'verify') {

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

            $new_password = $policy->make_temp_password();

            $accounts->resetPassword(
                $id,
                $new_password,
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

            $message = 'A new password was made. Copy it now: it is shown only this once.';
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

        $message = m1_error($e);
    }
}

$status = trim($_GET['status'] ?? '');
$search = trim($_GET['search'] ?? '');

// The System Administrator reads a shorter row: no contact number, no
// address, no birthdate. Those columns are never fetched.
if ($mask_details) {
    $rows = $accounts->listCitizenAccounts($status, $search);
} else {
    $rows = $accounts->listCitizens($status, $search);
}

$page_title = $can_verify ? 'Citizen Accounts' : 'Resident Accounts';

require '../includes/header.php';

?>

<a class="back-link" href="<?= BASE_URL ?>staff/dashboard.php">&larr; Back to <?= $can_verify ? 'Home' : 'Dashboard' ?></a>

<div class="page-intro">
    <p class="eyebrow"><?= $can_verify ? 'Manage records' : 'Account management' ?></p>
    <h1>Resident accounts</h1>
    <p>
        <?php if ($can_verify): ?>
            Review and verify resident account requests.
        <?php else: ?>
            Turn resident accounts on or off, and reset a password when a
            resident is locked out. Verifying a resident is done by the
            LGU Administrator.
        <?php endif; ?>
    </p>
</div>

<?php if ($new_password !== ''): ?>

    <section class="card">
        <h2>The new password</h2>
        <p>
            Give this to the resident yourself, and tell them to change it
            after they log in. It is shown only on this screen and is not
            kept anywhere in readable form.
        </p>
        <p><strong style="font-size:1.4em;letter-spacing:.08em"><?= m1h($new_password) ?></strong></p>
    </section>

<?php endif; ?>

<section class="card">

    <form method="get" class="res-search">

        <div class="form-group">

            <label for="search">Search name or email</label>

            <input
                id="search"
                name="search"
                value="<?= m1h($search) ?>"
            >

        </div>

        <div class="form-group">

            <label for="status">Verification</label>

            <select id="status" name="status">

                <option value="">All</option>

                <?php foreach (
                    ['Pending', 'Verified', 'Rejected'] as $type
                ): ?>

                    <option
                        value="<?= m1h($type) ?>"
                        <?= $status === $type ? 'selected' : '' ?>
                    >
                        <?= m1h($type) ?>
                    </option>

                <?php endforeach; ?>

            </select>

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
                            Created <?= m1h(date('M j, Y', strtotime($citizen['created_at']))) ?>
                            &middot;
                            Last login:
                            <?= $citizen['last_login_at'] === null
                                ? 'Never'
                                : m1h(date('M j, Y', strtotime($citizen['last_login_at']))) ?>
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

                        <form method="post">

                            <?= $auth->csrf_field() ?>

                            <input type="hidden" name="id" value="<?= m1h($citizen['id']) ?>">
                            <input type="hidden" name="action" value="reset">

                            <button class="btn"
                                    data-confirm="Make a new password for this account?"
                                    data-confirm-note="The old password stops working at once. The new one is shown to you only this once, so write it down before you leave the page."
                                    data-confirm-yes="Yes, make one">Reset password</button>

                        </form>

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

<?php require '../includes/footer.php'; ?>