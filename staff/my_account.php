<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);

    // Every signed-in member of staff has this page. It shows nobody's
    // details but your own and changes nobody's password but your own,
    // so there is nothing here for a role to be kept out of. It used to
    // be the System Administrator's alone, only because no other role
    // had a way to reach it; the person's own name in the side menu is
    // that way now.
    $auth->require_role(Auth::STAFF_ROLES);

    $users = new Users($pdo);
    $logs = new ActivityLogs($pdo);
    $message = "";
    $message_type = "error";

    $user = $auth->user();

    // Change your own password.
    //
    // The old password is asked for first, so somebody who walks up to
    // an unlocked screen cannot take the account over. Only the hash is
    // written; the password itself is never stored or logged.
    if(isset($_POST["change_password"])){
        $auth->check_csrf();

        $current_password = $_POST["current_password"] ?? "";
        $new_password     = $_POST["new_password"] ?? "";
        $confirm_password = $_POST["confirm_password"] ?? "";

        $rows = $users->show_update_data($user["id"]);

        if(count($rows) === 0){
            $message = "Your account could not be read. Please log in again.";
        }elseif(!password_verify($current_password, $rows[0]["password_hash"])){
            $message = "Your current password is not correct.";
        }elseif(strlen($new_password) < 10 || strlen($new_password) > 72){
            $message = "The new password must have 10 to 72 characters.";
        }elseif($new_password !== $confirm_password){
            $message = "The two new passwords do not match.";
        }elseif($new_password === $current_password){
            $message = "Please choose a password you have not used here before.";
        }else{
            try{
                $users->update_password($user["id"], password_hash($new_password, PASSWORD_DEFAULT));

                // The record says that a password was changed and whose
                // it was. It never holds the password or the hash.
                $logs->insert_data($user["id"], "password_reset", "users", $user["id"], "Changed own password");

                $message = "Your password was changed. Use it the next time you log in.";
                $message_type = "success";
            }catch(PDOException $e){
                error_log("Password change error: " . $e->getMessage());
                $message = "The password could not be saved. Please try again.";
            }
        }
    }

    $rows = [];

    try{
        $rows = $users->show_update_data($user["id"]);
    }catch(PDOException $e){
        error_log("My account error: " . $e->getMessage());
        $message = "Your account could not be loaded.";
    }

    // One thing per screen: the details, or the password form (?change=1).
    $show_form = isset($_GET["change"]);

    if($message_type === "success"){
        $show_form = false;
    }

    if($message_type === "error" && isset($_POST["change_password"])){
        $show_form = true;
    }

    $page_title = "My Account";
    require_once "../includes/header.php";
?>

    <?php
        // Every page of the System Administrator is one click away in
        // the sidebar, so a link back to the dashboard only pushes the
        // heading down. The other staff roles keep theirs.
        if($user["role"] !== "system_admin"){
    ?>
        <a class="back-link" href="<?php echo BASE_URL;?>staff/dashboard.php">&larr; Back to Home</a>
    <?php
        }
    ?>

    <?php
        if($show_form){
    ?>
        <div class="page-intro">
            <p class="eyebrow">Account</p>
            <h1>Change my password</h1>
        </div>

        <section class="card form-card">
            <form method="POST">
                <?php echo $auth->csrf_field();?>

                <div class="form-group">
                    <label for="current_password">1. Your password now</label>
                    <div class="req-field">
                        <input type="password" id="current_password" name="current_password" required autocomplete="current-password">
                        <span class="req">*</span>
                    </div>
                </div>

                <div class="form-group">
                    <label for="new_password">2. Your new password</label>
                    <div class="req-field">
                        <input type="password" id="new_password" name="new_password" required autocomplete="new-password">
                        <span class="req">*</span>
                    </div>
                    <span class="form-hint">10 to 72 characters.</span>
                </div>

                <div class="form-group">
                    <label for="confirm_password">3. Type the new password again</label>
                    <div class="req-field">
                        <input type="password" id="confirm_password" name="confirm_password" required autocomplete="new-password">
                        <span class="req">*</span>
                    </div>
                </div>

                <button name="change_password" class="btn btn-primary btn-block">Save</button>
                <a class="btn btn-light btn-block" href="my_account.php">Cancel</a>
            </form>
        </section>
    <?php
        }else{
    ?>
        <div class="page-intro">
            <h1>My account</h1>
        </div>

        <?php
            foreach($rows as $row){
        ?>
            <section class="card">

                <dl class="details">
                    <dt>Name</dt>
                    <dd><?php echo htmlspecialchars($row["first_name"] . " " . $row["last_name"]);?></dd>

                    <dt>Role</dt>
                    <dd><?php echo htmlspecialchars($auth->role_label($row["role"]));?></dd>

                    <dt>Email</dt>
                    <dd><?php echo htmlspecialchars($row["email"]);?></dd>

                    <dt>Contact number</dt>
                    <dd>
                        <?php
                            if($row["contact_number"] === null || $row["contact_number"] === ""){
                                echo "Not recorded";
                            }else{
                                echo htmlspecialchars($row["contact_number"]);
                            }
                        ?>
                    </dd>

                    <dt>Account status</dt>
                    <dd><?php echo htmlspecialchars($row["account_status"]);?></dd>

                    <dt>Last login</dt>
                    <dd>
                        <?php
                            if($row["last_login_at"] === null){
                                echo "Never";
                            }else{
                                echo htmlspecialchars(date("M j, Y g:i A", strtotime($row["last_login_at"])));
                            }
                        ?>
                    </dd>
                </dl>

                <a class="btn btn-primary btn-block" href="my_account.php?change=1">Change my password</a>
            </section>
        <?php
            }
        ?>

    <?php
        }
    ?>

<?php require_once "../includes/footer.php"; ?>