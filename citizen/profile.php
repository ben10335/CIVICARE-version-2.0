<?php
// Include required files
require_once "../dbconn.php";
require_once "../civicare_functions.php";

// Initialize authentication and account management
$auth = new Auth($pdo);
$auth->require_role(['citizen']);

$accounts = new MemberAccounts($pdo);
$people = new Users($pdo);

// Get the currently logged-in citizen's ID
$id = (int) $auth->user()['id'];

// Default notification values
$message = '';
$message_type = 'error';

// Handle a new profile photo
if (isset($_POST['photo'])) {

    $auth->check_csrf();

    try {

    $folder = __DIR__ . '/../uploads/avatars/';

    if (!is_dir($folder)) {
        mkdir($folder, 0777, true);
    }

    $file = $_FILES['avatar'] ?? null;

    if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
        $message = 'Please choose a photo first.';
    } elseif ($file['size'] > 3 * 1024 * 1024) {
        $message = 'The photo must be 3 MB or smaller.';
    } else {

        $info = getimagesize($file['tmp_name']);

        $kinds = [
            IMAGETYPE_JPEG => '.jpg',
            IMAGETYPE_PNG  => '.png',
            IMAGETYPE_WEBP => '.webp'
        ];

        if (!$info || !isset($kinds[$info[2]])) {
            $message = 'Please choose a JPG, PNG or WEBP picture.';
        } else {

            $owner = $accounts->citizen($id);

            $slug = strtolower(
                ($owner['first_name'] ?? '') . ' ' . ($owner['last_name'] ?? '')
            );

            $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
            $slug = trim($slug, '-');

            if ($slug === '') {
                $slug = 'resident';
            }

            $name = $slug . '-' . $id . '-' . bin2hex(random_bytes(2)) . $kinds[$info[2]];

            if (move_uploaded_file($file['tmp_name'], $folder . $name)) {

                $rows = $people->show_avatar($id);

                if (count($rows) > 0 && $rows[0]['avatar'] !== null
                    && is_file($folder . $rows[0]['avatar'])) {
                    unlink($folder . $rows[0]['avatar']);
                }

                $people->update_avatar($name, $id);

                $message = 'Your profile photo was changed.';
                $message_type = 'success';
            } else {
                $message = 'The photo could not be saved. Please try again.';
            }
        }
    }

    } catch (Throwable $e) {
        error_log('Avatar save error: ' . $e->getMessage());
        $message = 'The photo could not be saved. Run add-avatar.sql first.';
    }
}

// Handle removing the photo
if (isset($_POST['remove_photo'])) {

    $auth->check_csrf();

    $folder = __DIR__ . '/../uploads/avatars/';
    $rows = $people->show_avatar($id);

    if (count($rows) > 0 && $rows[0]['avatar'] !== null
        && is_file($folder . $rows[0]['avatar'])) {
        unlink($folder . $rows[0]['avatar']);
    }

    $people->update_avatar(null, $id);

    $message = 'Your profile photo was removed.';
    $message_type = 'success';
}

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

// Change your own password.
//
// The old password is asked for first, so somebody who sits down at a
// phone that is already signed in cannot take the account over. Only
// the hash is saved; the password itself is never stored or written to
// the activity log.
if (isset($_POST['change_password'])) {

    $auth->check_csrf();

    $current_password = $_POST['current_password'] ?? '';
    $new_password     = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    $rows = $people->show_update_data($id);

    if (count($rows) === 0) {
        $message = 'Your account could not be read. Please log in again.';
    } elseif (!password_verify($current_password, $rows[0]['password_hash'])) {
        $message = 'Your current password is not correct.';
    } elseif (strlen($new_password) < 10 || strlen($new_password) > 72) {
        $message = 'The new password must have 10 to 72 characters.';
    } elseif ($new_password !== $confirm_password) {
        $message = 'The two new passwords do not match.';
    } elseif ($new_password === $current_password) {
        $message = 'Please choose a password you have not used here before.';
    } else {

        try {

            $people->update_password($id, password_hash($new_password, PASSWORD_DEFAULT));

            (new ActivityLogs($pdo))->insert_data(
                $id,
                'password_reset',
                'users',
                $id,
                'Changed own password'
            );

            $message = 'Your password was changed. Use it the next time you log in.';
            $message_type = 'success';

        } catch (PDOException $e) {
            error_log('Resident password change error: ' . $e->getMessage());
            $message = 'The password could not be saved. Please try again.';
        }
    }
}

// Retrieve citizen information
$citizen = $accounts->citizen($id);

// Set page title
$page_title = 'My Profile';

require '../includes/header.php';
?>

<?php
$my_photo = '';
$photo_rows = $people->show_avatar($id);

if (count($photo_rows) > 0 && $photo_rows[0]['avatar'] !== null) {
    $my_photo = $photo_rows[0]['avatar'];
}

$full_name = trim(($citizen['first_name'] ?? '') . ' ' . ($citizen['last_name'] ?? ''));
$initials  = mb_strtoupper(mb_substr($citizen['first_name'] ?? '', 0, 1) . mb_substr($citizen['last_name'] ?? '', 0, 1));
$standing  = $citizen['verification_status'] ?? 'Unknown';
?>

<div class="pro">

    <div class="pro-head">

        <div class="pro-cover"></div>

        <div class="pro-bar">

            <form class="pro-face" method="post" enctype="multipart/form-data">

                <?= $auth->csrf_field() ?>

                <?php if ($my_photo !== ''): ?>
                    <img class="pro-photo" src="<?= BASE_URL ?>uploads/avatars/<?= m1h($my_photo) ?>" alt="">
                <?php else: ?>
                    <span class="pro-photo as-text"><?= m1h($initials) ?></span>
                <?php endif; ?>

                <label class="pro-camera" for="avatar" title="Change photo">
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M4 8h3l2-2h6l2 2h3v12H4z"/><circle cx="12" cy="13" r="3.5"/>
                    </svg>
                    <span class="sr-only">Change photo</span>
                </label>

                <input class="sr-only" type="file" id="avatar" name="avatar"
                       accept="image/jpeg,image/png,image/webp"
                       onchange="this.form.submit()">

                <input type="hidden" name="photo" value="1">

            </form>

            <div class="pro-who">
                <h1><?= m1h($full_name) ?></h1>
                <p>Resident &middot; <?= m1h($citizen['purok'] ?? '') ?></p>
            </div>

            <div class="pro-side">

                <span class="status <?= m1h(strtolower($standing)) ?> pro-chip">
                    <?= m1h($standing) ?>
                </span>

                <?php if ($my_photo !== ''): ?>
                    <form method="post" class="pro-drop">
                        <?= $auth->csrf_field() ?>
                        <button type="submit" name="remove_photo" class="btn btn-small pro-drop-btn"
                                data-confirm="Remove your photo?"
                                data-confirm-yes="Yes, remove">
                            Remove photo
                        </button>
                    </form>
                <?php endif; ?>

            </div>

        </div>


    </div>

    <?php if ($standing === 'Rejected'): ?>
        <div class="alert alert-error">
            Reason: <?= m1h($citizen['verification_remarks']) ?>
        </div>
    <?php endif; ?>

    <form class="pro-form" method="post">

        <?= $auth->csrf_field() ?>

        <h2>Your details</h2>

        <?php
        $form_fields = [
            'first_name'     => ['First name', true],
            'middle_name'    => ['Middle name', false],
            'last_name'      => ['Last name', true],
            'email'          => ['Email', true],
            'contact_number' => ['Mobile number', false],
            'house_street'   => ['House and street', true],
            'purok'          => ['Purok', true]
        ];
        ?>

        <div class="pro-grid">

            <?php foreach ($form_fields as $field => $about): ?>

                <div class="pro-field<?= $field === 'house_street' ? ' wide' : '' ?>">

                    <label for="<?= m1h($field) ?>"><?= m1h($about[0]) ?></label>

                    <input
                        id="<?= m1h($field) ?>"
                        name="<?= m1h($field) ?>"
                        value="<?= m1h($citizen[$field] ?? '') ?>"
                        <?= $about[1] ? 'required' : '' ?>
                    >

                </div>

            <?php endforeach; ?>

            <div class="pro-field">
                <label>Birthdate</label>
                <p class="pro-fixed"><?= m1h($citizen['birthdate'] === null ? '' : date('m/d/Y', strtotime($citizen['birthdate']))) ?></p>
            </div>

        </div>

        <button type="submit" name="save_details" class="btn btn-primary pro-save">
            Save changes
        </button>

    </form>

    <form class="pro-form pro-pass" method="post">

        <?= $auth->csrf_field() ?>

        <h2>Your password</h2>

        <p class="pro-note">
            Type the password you use now, then the new one twice. It must
            be at least 10 characters long.
        </p>

        <div class="pro-grid">

            <div class="pro-field">
                <label for="current_password">Password you use now</label>
                <input id="current_password" name="current_password" type="password" autocomplete="current-password" required>
            </div>

            <div class="pro-field">
                <label for="new_password">New password</label>
                <input id="new_password" name="new_password" type="password" minlength="10" autocomplete="new-password" required>
            </div>

            <div class="pro-field">
                <label for="confirm_password">New password again</label>
                <input id="confirm_password" name="confirm_password" type="password" minlength="10" autocomplete="new-password" required>
            </div>

        </div>

        <button type="submit" name="change_password" class="btn btn-primary pro-save">
            Change my password
        </button>

    </form>

</div>

<?php require '../includes/footer.php'; ?>