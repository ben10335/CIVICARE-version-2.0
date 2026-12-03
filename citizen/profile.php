<?php
// Include required files
require_once "../dbconn.php";
require_once "../civicare_functions.php";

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
if (isset($_POST['save_details'])) {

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

<?php
$full_name = trim(($citizen['first_name'] ?? '') . ' ' . ($citizen['last_name'] ?? ''));
$initials  = mb_strtoupper(mb_substr($citizen['first_name'] ?? '', 0, 1) . mb_substr($citizen['last_name'] ?? '', 0, 1));
?>

<div class="resident-page profile-page">
    <header class="pg-head">
        <div class="profile-identity">
            <span class="profile-initials" aria-hidden="true"><?= m1h($initials) ?></span>
            <div>
                <h1><?= m1h($full_name !== '' ? $full_name : 'My profile') ?></h1>
                <p class="pg-sub">
                    Resident<?php if (!empty($citizen['purok'])): ?> &middot; <?= m1h($citizen['purok']) ?><?php endif; ?>
                </p>
            </div>
        </div>
    </header>

    <form class="pro-form resident-surface" method="post">
        <?= $auth->csrf_field() ?>

        <h2>Your details</h2>

        <?php
        $profile_groups = [
            'profile_personal' => [
                'title' => 'Personal information',
                'fields' => [
                    'first_name'  => ['First name', true],
                    'last_name'   => ['Last name', true],
                    'middle_name' => ['Middle name', false],
                ],
            ],
            'profile_contact' => [
                'title' => 'Contact and address',
                'fields' => [
                    'email'          => ['Email', true],
                    'contact_number' => ['Mobile number', false],
                    'house_street'   => ['House and street', true],
                    'purok'          => ['Purok', true],
                ],
            ],
        ];
        $birthdate = $citizen['birthdate'] ?? null;
        ?>

        <div class="profile-detail-groups">
            <?php foreach ($profile_groups as $group_id => $group): ?>
                <section class="profile-detail-group" aria-labelledby="<?= m1h($group_id) ?>">
                    <h3 id="<?= m1h($group_id) ?>"><?= m1h($group['title']) ?></h3>

                    <div class="pro-grid profile-detail-grid">
                        <?php foreach ($group['fields'] as $field => [$label, $required]): ?>
                            <div class="pro-field">
                                <label for="<?= m1h($field) ?>"><?= m1h($label) ?></label>
                                <input
                                    id="<?= m1h($field) ?>"
                                    name="<?= m1h($field) ?>"
                                    value="<?= m1h($citizen[$field] ?? '') ?>"
                                    <?= $required ? 'required' : '' ?>
                                >
                            </div>
                        <?php endforeach; ?>

                        <?php if ($group_id === 'profile_personal'): ?>
                            <div class="pro-field">
                                <p class="profile-field-label">Birthdate</p>
                                <p class="pro-fixed">
                                    <?= $birthdate === null ? 'Not recorded' : m1h(date('m/d/Y', strtotime($birthdate))) ?>
                                </p>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>
            <?php endforeach; ?>
        </div>

        <div class="profile-save-row">
            <button type="submit" name="save_details" class="btn btn-primary pro-save">
                Save changes
            </button>
        </div>
    </form>
</div>

<?php require '../includes/footer.php'; ?>