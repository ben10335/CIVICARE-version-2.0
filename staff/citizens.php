
<?php

// Include required files
require_once '../dbconn.php';
require_once '../civicare_functions.php';
require_once '../member1_bootstrap.php';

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

    <form method="get">

        <div class="field-pair">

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

        </div>

        <button class="btn">
            Show residents
        </button>

    </form>

</section>

<!-- ======================================
     CITIZEN ACCOUNT LIST
====================================== -->

<?php foreach ($rows as $citizen): ?>

    <section class="card">

        <!-- Citizen name and verification status -->
        <div class="card-top">

            <h2>
                <?= m1h(
                    $citizen['first_name'] . ' ' .
                    $citizen['last_name']
                ) ?>
            </h2>

            <span class="status <?= m1h(strtolower($citizen['verification_status'])) ?>">
                <?= m1h($citizen['verification_status']) ?>
            </span>

        </div>

        <!-- Citizen account information -->
        <p class="muted">
            <?= m1h($citizen['email']) ?>

            &middot;

            Account:
            <?= m1h($citizen['account_status']) ?>
        </p>

        <!-- ==================================
             VERIFICATION FORM
        ================================== -->

        <div class="card-actions">

            <form method="post">

                <?= $auth->csrf_field() ?>

                <input
                    type="hidden"
                    name="id"
                    value="<?= m1h($citizen['id']) ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="verify"
                >

                <div class="field-pair">

                    <div class="form-group">

                        <label>Verification decision</label>

                        <select name="status">

                            <option value="Verified">
                                Verify
                            </option>

                            <option value="Rejected">
                                Reject
                            </option>

                        </select>

                    </div>

                    <div class="form-group">

                        <label>Remarks / rejection reason</label>

                        <input
                            name="remarks"
                            maxlength="255"
                            placeholder="Required when rejecting"
                        >

                    </div>

                </div>

                <button class="btn btn-primary">
                    Save decision
                </button>

            </form>

            <!-- ==================================
                 ACCOUNT ACTIVATION / DEACTIVATION
            ================================== -->

            <form method="post">

                <?= $auth->csrf_field() ?>

                <input
                    type="hidden"
                    name="id"
                    value="<?= m1h($citizen['id']) ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="toggle"
                >

                <button
                    class="btn <?= $citizen['account_status'] === 'Active' ? 'btn-danger' : '' ?>"
                    type="submit"
                >

                    <?=
                        $citizen['account_status'] === 'Active'
                        ? 'Deactivate'
                        : 'Reactivate'
                    ?>

                    account

                </button>

            </form>

        </div>

    </section>

<?php endforeach; ?>

<!-- Display message if no citizen accounts are found -->
<?php if (!$rows): ?>

    <section class="card">
        <p class="muted">No citizens found.</p>
    </section>

<?php endif; ?>

<?php require '../includes/footer.php'; ?>
