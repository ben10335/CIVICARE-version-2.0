<?php

// Include required files
require_once "../dbconn.php";
require_once "../civicare_functions.php";

// Initialize authentication
$auth = new Auth($pdo);

// Only System Admin and LGU Admin can access this page
$auth->require_role(['system_admin', 'lgu_admin']);

// Initialize citizen account management
$accounts = new MemberAccounts($pdo);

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

        // Get citizen ID
        $id = (int) ($_POST['id'] ?? 0);

        if ($id <= 0) {
            throw new InvalidArgumentException(
                'Invalid citizen ID.'
            );
        }

        // Determine the submitted action
        $action = $_POST['action'] ?? '';

        // ======================================
        // VERIFY OR REJECT CITIZEN ACCOUNT
        // ======================================

        if ($action === 'verify') {

            // Save citizen verification decision
            $accounts->verify(
                $id,
                (int) $auth->user()['id'],
                $_POST['status'] ?? '',
                trim($_POST['remarks'] ?? '')
            );

            // Record verification activity
            (new ActivityLogs($pdo))->insert_data(
                $auth->user()['id'],
                'citizen_verification',
                'users',
                $id,
                'Verification decision: ' .
                ($_POST['status'] ?? '')
            );

        }

        // ======================================
        // ACTIVATE / DEACTIVATE CITIZEN ACCOUNT
        // ======================================

        elseif ($action === 'toggle') {

            $accounts->toggleUser(
                $id,
                (int) $auth->user()['id'],
                $auth->user()['role']
            );

        }

        // Handle invalid action
        else {
            throw new InvalidArgumentException(
                'Invalid action.'
            );
        }

        // Set success notification
        $message = 'Changes saved.';
        $message_type = 'success';

    } catch (Throwable $e) {

        // Display error notification
        $message = m1_error($e);
    }
}

// ==========================================
// FILTER AND RETRIEVE CITIZEN ACCOUNTS
// ==========================================

// Get search and verification filter values
$status = trim($_GET['status'] ?? '');
$search = trim($_GET['search'] ?? '');

// Retrieve citizen accounts
$rows = $accounts->listCitizens($status, $search);

// Set page title
$page_title = 'Citizen Accounts';

// Include shared header
require '../includes/header.php';

?>

<!-- ======================================
     PAGE STYLES
     Kept on this page so the shared
     stylesheet is left untouched.
====================================== -->

<style>
    /* ---------- One-line search bar ---------- */
    .res-search {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 230px 58px;
        align-items: end;
        gap: 12px;
    }

    .res-search .form-group {
        margin-bottom: 0;
    }

    /* Round icon button at the end of the bar */
    .res-search-btn {
        width: 58px;
        min-height: 58px;
        padding: 0;
        flex: none;
    }

    .res-search-btn .icon {
        width: 22px;
        height: 22px;
    }

    /* ---------- Resident rows ---------- */
    .res-list {
        border: 1px solid var(--line);
        border-radius: 14px;
        background: var(--white);
        box-shadow: 0 5px 18px rgba(36, 78, 55, 0.06);
        overflow: hidden;
    }

    .res-row {
        display: flex;
        align-items: center;
        gap: 16px;
        padding: 16px 22px;
        border-bottom: 1px solid var(--line);
    }

    .res-row:last-child {
        border-bottom: 0;
    }

    .res-row:hover {
        background: #f7faf8;
    }

    /* Green when the account is active, red when it is not */
    .res-dot {
        width: 13px;
        height: 13px;
        flex: none;
        border-radius: 50%;
        background: var(--success);
    }

    .res-dot.inactive {
        background: var(--danger);
    }

    .res-info {
        flex: 1;
        min-width: 0;
    }

    .res-line {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }

    .res-name {
        font-family: Georgia, "Times New Roman", serif;
        font-size: 1.05rem;
        font-weight: 700;
        color: var(--deep);
    }

    .res-line .status {
        min-height: 28px;
        padding: 2px 10px;
        font-size: 0.7rem;
    }

    .res-email {
        margin: 2px 0 0;
        color: var(--muted);
        font-size: 0.85rem;
        overflow-wrap: anywhere;
    }

    .res-actions {
        display: flex;
        align-items: center;
        gap: 8px;
        flex: none;
    }

    .res-actions form {
        margin: 0;
    }

    .res-actions .btn {
        min-height: 44px;
        padding: 6px 16px;
        font-size: 0.88rem;
    }

    /* Deactivate and reactivate sit quietly beside the main two */
    .res-toggle {
        border-color: var(--line);
        color: var(--muted);
    }

    /* ---------- Rejection reason pop-up ---------- */
    .res-dialog {
        width: min(520px, 92vw);
        padding: 0;
        border: 1px solid var(--line);
        border-radius: 14px;
        background: var(--white);
        color: var(--text);
    }

    .res-dialog::backdrop {
        background: rgba(7, 27, 19, 0.6);
    }

    .res-dialog-body {
        padding: 30px;
    }

    .res-dialog h2 {
        font-size: 1.3rem;
    }

    .res-dialog .muted {
        margin-bottom: 20px;
        font-size: 0.9rem;
    }

    .res-dialog .form-group {
        margin-bottom: 20px;
    }

    .res-dialog textarea {
        min-height: 110px;
    }

    /* ---------- Phones ---------- */
    @media (max-width: 899px) {
        .res-search {
            grid-template-columns: 1fr;
        }

        .res-search-btn {
            width: 100%;
        }
    }

    @media (max-width: 640px) {
        .res-row {
            flex-wrap: wrap;
            padding: 16px;
        }

        .res-info {
            flex-basis: calc(100% - 29px);
        }

        .res-actions {
            flex: 1 0 100%;
            margin-top: 12px;
        }

        .res-actions .btn,
        .res-actions form {
            flex: 1;
        }

        .res-actions .btn {
            width: 100%;
        }
    }
</style>

<a class="back-link" href="<?= BASE_URL ?>staff/dashboard.php">&larr; Back to Home</a>

<div class="page-intro">
    <p class="eyebrow">Manage records</p>
    <h1>Resident accounts</h1>
    <p>Review and verify resident account requests.</p>
</div>

<!-- ======================================
     SEARCH AND FILTER CITIZENS
====================================== -->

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

            <!-- Magnifying glass -->
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                <circle cx="11" cy="11" r="7"></circle>
                <line x1="16.5" y1="16.5" x2="21" y2="21"></line>
            </svg>

        </button>

    </form>

</section>

<!-- ======================================
     CITIZEN ACCOUNT LIST
====================================== -->

<?php if ($rows): ?>

    <div class="res-list">

        <?php foreach ($rows as $citizen): ?>

            <?php
            // Everything the row needs, worked out once.
            $is_active   = $citizen['account_status'] === 'Active';
            $full_name   = $citizen['first_name'] . ' ' . $citizen['last_name'];
            $dialog_id   = 'reject-' . (int) $citizen['id'];
            ?>

            <div class="res-row">

                <!-- Green when the account is active, red when it is not -->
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

                    <!-- Verify saves straight away; no reason is needed -->
                    <form method="post">

                        <?= $auth->csrf_field() ?>

                        <input type="hidden" name="id" value="<?= m1h($citizen['id']) ?>">
                        <input type="hidden" name="action" value="verify">
                        <input type="hidden" name="status" value="Verified">
                        <input type="hidden" name="remarks" value="">

                        <button class="btn btn-primary">Verify</button>

                    </form>

                    <!-- Reject opens the pop-up below, where the reason is typed -->
                    <button
                        type="button"
                        class="btn btn-danger"
                        onclick="document.getElementById('<?= $dialog_id ?>').showModal()"
                    >
                        Reject
                    </button>

                    <!-- Turning the account off or back on -->
                    <form method="post">

                        <?= $auth->csrf_field() ?>

                        <input type="hidden" name="id" value="<?= m1h($citizen['id']) ?>">
                        <input type="hidden" name="action" value="toggle">

                        <button class="btn res-toggle">
                            <?= $is_active ? 'Deactivate' : 'Reactivate' ?>
                        </button>

                    </form>

                </div>

            </div>

            <!-- ==================================
                 REJECTION REASON POP-UP
            ================================== -->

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

        <?php endforeach; ?>

    </div>

<?php else: ?>

    <!-- Display message if no citizen accounts are found -->
    <section class="card">
        <p class="muted">No citizens found.</p>
    </section>

<?php endif; ?>

<?php require '../includes/footer.php'; ?>