
<?php
// Include required files
require_once '../dbconn.php';
require_once '../civicare_functions.php';
require_once '../member1_bootstrap.php';

// Initialize authentication and account management
$auth = new Auth($pdo);
$auth->require_role(['citizen']);

$accounts = new MemberAccounts($pdo);

// Get the currently logged-in citizen's ID
$id = (int) $auth->user()['id'];

// Default notification values
$message = '';
$message_type = 'error';

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Validate CSRF token
    $auth->check_csrf();

    // Get form input values
    $values = [];

    $fields = [
        'first_name',
        'middle_name',
        'last_name',
        'email',
        'contact_number',
        'house_street',
        'purok'
    ];

    foreach ($fields as $field) {
        $values[$field] = trim($_POST[$field] ?? '');
    }

    try {
        // Update citizen information
        $accounts->updateProfile($id, $values);

        $message = 'Profile updated successfully.';
        $message_type = 'success';

    } catch (Throwable $e) {
        $message = m1_error($e);
    }
}

// Retrieve citizen information
$citizen = $accounts->citizen($id);

// Set page title
$page_title = 'My Profile';

require '../includes/header.php';
?>

<a class="back-link" href="<?= BASE_URL ?>citizen/dashboard.php">&larr; Back to Home</a>

<div class="page-intro">
    <p class="eyebrow">Account information</p>
    <h1>My profile</h1>
    <p>Keep your personal and contact information up to date.</p>
</div>

<!-- Citizen name and verification status -->
<div class="profile-card">

    <div class="profile-avatar">
        <?= m1h(
            mb_substr($citizen['first_name'] ?? '', 0, 1) .
            mb_substr($citizen['last_name'] ?? '', 0, 1)
        ) ?>
    </div>

    <div>

        <h2>
            <?= m1h(
                ($citizen['first_name'] ?? '') . ' ' .
                ($citizen['last_name'] ?? '')
            ) ?>
        </h2>

        <p>Community Resident</p>

        <span class="status <?= m1h(strtolower($citizen['verification_status'] ?? '')) ?>">
            Verification:
            <?= m1h($citizen['verification_status'] ?? 'Unknown') ?>
        </span>

    </div>

</div>

<!-- Display rejection reason if account was rejected -->
<?php if (($citizen['verification_status'] ?? '') === 'Rejected'): ?>

    <div class="alert alert-error">
        Reason:
        <?= m1h($citizen['verification_remarks']) ?>
    </div>

<?php endif; ?>

<section class="card">

    <h2>Change my details</h2>

    <!-- Profile information notice -->
    <p class="muted">
        The LGU Administrator must verify your account before
        you can submit complaints.

        Birthdate cannot be edited here.
        Contact the LGU office for corrections.
    </p>

    <!-- Citizen profile update form -->
    <form method="post">

        <?= $auth->csrf_field() ?>

        <?php
        $form_fields = [
            'first_name'     => 'First name',
            'middle_name'    => 'Middle name',
            'last_name'      => 'Last name',
            'email'          => 'Email',
            'contact_number' => 'Contact number',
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
                    value="<?= m1h($citizen[$field] ?? '') ?>"
                    <?= in_array(
                        $field,
                        ['middle_name', 'contact_number']
                    ) ? '' : 'required' ?>
                >

            </div>

        <?php endforeach; ?>

        <!-- Birthdate is read-only -->
        <dl class="details">
            <dt>Birthdate</dt>
            <dd><?= m1h($citizen['birthdate']) ?></dd>
        </dl>

        <!-- Save profile button -->
        <div class="card-actions">
            <button type="submit" class="btn btn-primary">
                Save my changes
            </button>
        </div>

    </form>

</section>

<?php require '../includes/footer.php'; ?>
