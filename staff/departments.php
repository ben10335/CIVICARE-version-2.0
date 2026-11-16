
<?php

// Include required files
require_once '../dbconn.php';
require_once '../civicare_functions.php';
require_once '../member1_bootstrap.php';

// Initialize authentication
$auth = new Auth($pdo);

// Only System Admin and LGU Admin can access this page
$auth->require_role(['system_admin', 'lgu_admin']);

// Initialize department management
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

        // Get the submitted action
        $action = $_POST['action'] ?? '';

        // ======================================
        // ADD OR UPDATE DEPARTMENT
        // ======================================

        if ($action === 'save') {

            // Get department information
            $id = (int) ($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $description = trim($_POST['description'] ?? '');

            // Save the new or updated department
            $accounts->departmentSave(
                $id ?: null,
                $name,
                $description
            );

            $message = 'Department saved.';

        }

        // ======================================
        // ACTIVATE / DEACTIVATE DEPARTMENT
        // ======================================

        elseif ($action === 'toggle') {

            // Get department ID
            $id = (int) ($_POST['id'] ?? 0);

            // Change department status
            $accounts->departmentToggle($id);

            $message = 'Department saved.';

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

// Get all departments
$rows = $accounts->departments();

// Set page title
$page_title = 'Departments';

// Include shared header
require '../includes/header.php';

?>

<a class="back-link" href="<?= BASE_URL ?>staff/dashboard.php">&larr; Back to Home</a>

<div class="page-intro">
    <p class="eyebrow">Manage records</p>
    <h1>Departments</h1>
    <p>Departments that receive and handle complaints.</p>
</div>

<!-- ======================================
     ADD DEPARTMENT FORM
====================================== -->

<section class="card">

    <h2>Add a department</h2>

    <form method="post">

        <?= $auth->csrf_field() ?>

        <input
            type="hidden"
            name="action"
            value="save"
        >

        <div class="field-pair">

            <!-- Department name -->
            <div class="form-group">

                <label for="new_name">Department name</label>

                <input
                    id="new_name"
                    name="name"
                    maxlength="100"
                    required
                >

            </div>

            <!-- Department description -->
            <div class="form-group">

                <label for="new_description">Description</label>

                <input
                    id="new_description"
                    name="description"
                    maxlength="255"
                >

            </div>

        </div>

        <!-- Add department button -->
        <button class="btn btn-primary">
            Add department
        </button>

    </form>

</section>

<!-- ======================================
     EXISTING DEPARTMENTS
====================================== -->

<div class="section-heading">
    <h2>Existing departments</h2>
</div>

<?php foreach ($rows as $department): ?>

    <section class="card">

        <!-- Department name and status -->
        <div class="card-top">

            <h2><?= m1h($department['name']) ?></h2>

            <span class="status <?= $department['is_active'] ? 'active' : 'inactive' ?>">
                <?= $department['is_active'] ? 'Active' : 'Inactive' ?>
            </span>

        </div>

        <div class="card-actions">

            <!-- ==================================
                 EDIT DEPARTMENT FORM
            ================================== -->

            <form method="post">

                <?= $auth->csrf_field() ?>

                <input
                    type="hidden"
                    name="action"
                    value="save"
                >

                <input
                    type="hidden"
                    name="id"
                    value="<?= m1h($department['id']) ?>"
                >

                <div class="field-pair">

                    <!-- Department name -->
                    <div class="form-group">

                        <label>Department</label>

                        <input
                            name="name"
                            maxlength="100"
                            value="<?= m1h($department['name']) ?>"
                            required
                        >

                    </div>

                    <!-- Department description -->
                    <div class="form-group">

                        <label>Description</label>

                        <input
                            name="description"
                            maxlength="255"
                            value="<?= m1h($department['description']) ?>"
                        >

                    </div>

                </div>

                <!-- Save changes button -->
                <button class="btn">
                    Save changes
                </button>

            </form>

            <!-- ==================================
                 ACTIVATE / DEACTIVATE DEPARTMENT
            ================================== -->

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
                    value="<?= m1h($department['id']) ?>"
                >

                <button class="btn <?= $department['is_active'] ? 'btn-danger' : '' ?>">

                    <?=
                        $department['is_active']
                        ? 'Deactivate'
                        : 'Activate'
                    ?>

                </button>

            </form>

        </div>

    </section>

<?php endforeach; ?>

<?php require '../includes/footer.php'; ?>
