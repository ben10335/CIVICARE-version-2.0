<?php

require_once "../dbconn.php";
require_once "../civicare_functions.php";

$auth = new Auth($pdo);

$auth->require_role(['system_admin', 'lgu_admin']);

$accounts = new MemberAccounts($pdo);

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

            $accounts->verify(
                $id,
                (int) $auth->user()['id'],
                $_POST['status'] ?? '',
                trim($_POST['remarks'] ?? '')
            );

            (new ActivityLogs($pdo))->insert_data(
                $auth->user()['id'],
                'citizen_verification',
                'users',
                $id,
                'Verification decision: ' .
                ($_POST['status'] ?? '')
            );

        }

        elseif ($action === 'toggle') {

            $accounts->toggleUser(
                $id,
                (int) $auth->user()['id'],
                $auth->user()['role']
            );

        }

        else {
            throw new InvalidArgumentException(
                'Invalid action.'
            );
        }

        $message = 'Changes saved.';
        $message_type = 'success';

    } catch (Throwable $e) {

        $message = m1_error($e);
    }
}

$status = trim($_GET['status'] ?? '');
$search = trim($_GET['search'] ?? '');

$rows = $accounts->listCitizens($status, $search);

$page_title = 'Citizen Accounts';

require '../includes/header.php';

?>

<a class="back-link" href="<?= BASE_URL ?>staff/dashboard.php">&larr; Back to Home</a>

<div class="page-intro">
    <p class="eyebrow">Manage records</p>
    <h1>Resident accounts</h1>
    <p>Review and verify resident account requests.</p>
</div>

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
            ?>

            <div class="res-row">

                <span
                    class="res-dot <?= $is_active ? '' : 'inactive' ?>"
                    title="Account: <?= m1h($citizen['account_status']) ?>"
                ></span>

                <div class="res-info">

                    <div class="res-line">

                        <span class="res-name">
                            <?= m1h($full_name) ?>
                        </span>

                        <span class="status <?= m1h(strtolower($citizen['verification_status'])) ?>">
                            <?= m1h($citizen['verification_status']) ?>
                        </span>

                    </div>

                    <p class="res-email">
                        <?= m1h($citizen['email']) ?>
                    </p>

                </div>

                <div class="res-actions">

                    <?php if (!$is_verified): ?>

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

                    <form method="post">

                        <?= $auth->csrf_field() ?>

                        <input type="hidden" name="id" value="<?= m1h($citizen['id']) ?>">
                        <input type="hidden" name="action" value="toggle">

                        <button class="btn res-toggle"
                                data-confirm="<?= $is_active ? 'Deactivate this account?' : 'Reactivate this account?' ?>"
                                data-confirm-note="<?= m1h($full_name) ?><?= $is_active
                                    ? ' will not be able to log in until the account is turned back on.'
                                    : ' will be able to log in again.' ?>">
                            <?= $is_active ? 'Deactivate' : 'Reactivate' ?>
                        </button>

                    </form>

                </div>

            </div>

            <?php if (!$is_verified): ?>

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