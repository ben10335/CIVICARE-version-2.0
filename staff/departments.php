<?php

// Include required files
require_once "../dbconn.php";
require_once "../civicare_functions.php";

// Initialize authentication
$auth = new Auth($pdo);

// Only System Admin and LGU Admin can access this page
$auth->require_role(['system_admin', 'lgu_admin']);

// Initialize committee management
$accounts = new MemberAccounts($pdo);

// Committee management is barangay work. The System Administrator is
// refused the whole page, and the attempt is written to the activity
// log. It still gets the committee NAMES it needs when it assigns a
// staff account to a committee: that comes from the staff accounts
// page, which is a list of options and not this management screen.
$policy = new RolePolicy($pdo);

$actor = $auth->user();

if (!$policy->can_manage_departments($actor['role'])) {
    $policy->block($actor['id'], 'staff/departments.php');
}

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

        // Get the submitted action
        $action = $_POST['action'] ?? '';

        // ======================================
        // ADD OR UPDATE DEPARTMENT
        // ======================================

        if ($action === 'save') {

            // Get committee information
            $id = (int) ($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $description = trim($_POST['description'] ?? '');

            // Save the new or updated committee
            $accounts->departmentSave(
                $id ?: null,
                $name,
                $description
            );

            $message = 'Committee saved.';

            // The row closes itself once it is saved. The address
            // still carries ?edit=, because the form posts back to
            // the page it came from, and without this the same row
            // would open again with the work already done.
            $saved_ok = true;

        }

        // ======================================
        // ACTIVATE / DEACTIVATE DEPARTMENT
        // ======================================

        // ======================================
        // DELETE A DEPARTMENT
        // ======================================
        //
        // Only one that nothing points at. A committee named by a
        // complaint, a rating, a category or a member of staff is
        // refused, and the message says to deactivate it instead.

        elseif ($action === 'delete') {

            $id = (int) ($_POST['id'] ?? 0);

            $accounts->departmentDelete($id);

            $message = 'Committee deleted.';

        }

        elseif ($action === 'toggle') {

            // Get committee ID
            $id = (int) ($_POST['id'] ?? 0);

            // Change committee status
            $accounts->departmentToggle($id);

            $message = 'Committee updated.';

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

        // Display error notification
        $message = m1_error($e);
    }
}

// ==========================================
// RETRIEVE DEPARTMENTS
// ==========================================

// Get all committees
$rows = $accounts->departments();

// How many records point at each committee. A committee nothing
// points at can be deleted outright; one that is already part of the
// barangay's record can only be deactivated.
$usage = $accounts->departmentUsage();

// One row at a time can be opened for editing (?edit= in the address).
$edit_id = $_GET['edit'] ?? '';

if (!filter_var($edit_id, FILTER_VALIDATE_INT)) {
    $edit_id = '';
}

if (isset($saved_ok)) {
    $edit_id = '';
}

// Set page title
$page_title = 'Committees';

// Include shared header
require '../includes/header.php';

?>

<a class="back-link" href="<?= BASE_URL ?>staff/dashboard.php">&larr; Back to Home</a>

<div class="page-intro">
    <p class="eyebrow">Manage records</p>
    <h1>Committees</h1>
</div>

<!-- ======================================
     ADD A DEPARTMENT
     Name, description, and the button, all on one row.
====================================== -->

<div class="section-heading">
    <h2>Add a committee</h2>
</div>

<section class="card">

    <form method="post">

        <?= $auth->csrf_field() ?>

        <input type="hidden" name="action" value="save">

        <div class="filter-grid">

            <div class="form-group">
                <label for="new_name">Committee name</label>
                <div class="req-field">
                    <input id="new_name" name="name" maxlength="100" required>
                    <span class="req">*</span>
                </div>
            </div>

            <div class="form-group wide">
                <label for="new_description">Description</label>
                <input id="new_description" name="description" maxlength="255">
            </div>

            <div class="filter-buttons">

                <button class="btn btn-primary btn-icon"
                        title="Add committee" aria-label="Add committee"
                        data-confirm="Add this committee?"
                        data-confirm-note="It will appear in the list when a complaint is assigned."
                        data-confirm-yes="Yes, add it">
                    <!-- Plus -->
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M12 5v14M5 12h14"/>
                    </svg>
                </button>

            </div>

        </div>

    </form>

</section>

<!-- ======================================
     EXISTING DEPARTMENTS
====================================== -->

<div class="section-heading">
    <h2>Existing committees</h2>
</div>

<?php if ($rows): ?>

    <div class="res-list">

        <?php foreach ($rows as $department): ?>

            <?php
            $is_active = (bool) $department['is_active'];
            $is_editing = ($edit_id !== '' && $edit_id == $department['id']);
            ?>

            <?php if ($is_editing): ?>

                <!-- This row was opened for editing -->
                <form method="post" class="res-row dept-editing">

                    <?= $auth->csrf_field() ?>

                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="id" value="<?= m1h($department['id']) ?>">

                    <span class="res-dot <?= $is_active ? '' : 'inactive' ?>"
                          title="<?= $is_active ? 'Active' : 'Not active' ?>"></span>

                    <div class="dept-fields">

                        <div class="form-group">
                            <label for="name-<?= m1h($department['id']) ?>">Committee name</label>
                            <input id="name-<?= m1h($department['id']) ?>" name="name"
                                   maxlength="100" value="<?= m1h($department['name']) ?>" required>
                        </div>

                        <div class="form-group">
                            <label for="desc-<?= m1h($department['id']) ?>">Description</label>
                            <input id="desc-<?= m1h($department['id']) ?>" name="description"
                                   maxlength="255" value="<?= m1h($department['description']) ?>">
                        </div>

                    </div>

                    <div class="res-actions">

                        <button class="btn btn-primary btn-icon-sm"
                                title="Save changes" aria-label="Save changes"
                                data-confirm="Save these changes?"
                                data-confirm-note="The new name will show everywhere this committee appears."
                                data-confirm-yes="Yes, save">
                            <!-- Tick -->
                            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M5 13l4 4L19 7"/>
                            </svg>
                        </button>

                        <a href="departments.php" class="btn btn-icon-sm"
                           title="Cancel" aria-label="Cancel">
                            <!-- Cross -->
                            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M6 6l12 12M18 6L6 18"/>
                            </svg>
                        </a>

                    </div>

                </form>

            <?php else: ?>

                <div class="res-row">

                    <!-- Green when the committee is active, red when it is not -->
                    <span class="res-dot <?= $is_active ? '' : 'inactive' ?>"
                          title="<?= $is_active ? 'Active' : 'Not active' ?>"></span>

                    <div class="res-info">

                        <div class="res-line">
                            <span class="res-name"><?= m1h($department['name']) ?></span>

                            <?php if (!$is_active): ?>
                                <span class="status inactive">Not active</span>
                            <?php endif; ?>
                        </div>

                        <p class="res-email">
                            <?= $department['description'] !== null && $department['description'] !== ''
                                ? m1h($department['description'])
                                : 'No description' ?>
                        </p>

                    </div>

                    <div class="res-actions">

                        <a href="departments.php?edit=<?= m1h($department['id']) ?>"
                           class="btn btn-icon-sm" title="Edit" aria-label="Edit">
                            <!-- Pencil -->
                            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M14 5l4 4"/>
                            </svg>
                        </a>

                        <form method="post">

                            <?= $auth->csrf_field() ?>

                            <?php if (($usage[(int) $department['id']] ?? 0) === 0): ?>

                                <!-- Nothing points at it, so it can go for good. -->
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= m1h($department['id']) ?>">

                                <button class="btn btn-icon-sm btn-danger"
                                        title="Delete" aria-label="Delete"
                                        data-confirm="Delete this committee?"
                                        data-confirm-note="<?= m1h($department['name']) ?> will be removed for good. Nothing is using it, so nothing else will change."
                                        data-confirm-yes="Yes, delete it">
                                    <!-- Bin -->
                                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                                        <path d="M4 7h16"/><path d="M10 11v6M14 11v6"/>
                                        <path d="M6 7l1 13h10l1-13"/><path d="M9 7V4h6v3"/>
                                    </svg>
                                </button>

                            <?php else: ?>

                                <!-- It is already part of the record, so it is
                                     retired rather than removed. -->
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="id" value="<?= m1h($department['id']) ?>">

                                <button class="btn btn-icon-sm <?= $is_active ? 'btn-danger' : '' ?>"
                                        title="<?= $is_active ? 'Deactivate' : 'Activate' ?>"
                                        aria-label="<?= $is_active ? 'Deactivate' : 'Activate' ?>"
                                        data-confirm="<?= $is_active ? 'Deactivate this committee?' : 'Activate this committee?' ?>"
                                        data-confirm-note="<?= m1h($department['name']) ?><?= $is_active
                                            ? ' will no longer be offered when a complaint is assigned. Complaints already with it are kept.'
                                            : ' will be offered again when a complaint is assigned.' ?>">
                                    <!-- Power -->
                                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                                        <path d="M12 4v8"/><path d="M7.5 7a7 7 0 1 0 9 0"/>
                                    </svg>
                                </button>

                            <?php endif; ?>

                        </form>

                    </div>

                </div>

            <?php endif; ?>

        <?php endforeach; ?>

    </div>

<?php else: ?>

    <section class="card">
        <p class="muted">There are no committees yet. Add the first one above.</p>
    </section>

<?php endif; ?>

<?php require '../includes/footer.php'; ?>