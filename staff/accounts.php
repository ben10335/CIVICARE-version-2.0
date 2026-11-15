<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_role(["system_admin", "lgu_admin"]);

    $users = new Users($pdo);
    $accounts = new MemberAccounts($pdo);
    $message = "";
    $message_type = "error";

    $admin = $auth->user();

    // Roles the logged-in administrator is allowed to create.
    if($admin["role"] === "system_admin"){
        $allowed_roles = ["lgu_admin", "dept_head", "personnel"];
    }else{
        $allowed_roles = ["dept_head", "personnel"];
    }

    // These roles must belong to a department.
    $department_roles = ["dept_head", "personnel"];

    // Create a staff account
    if(isset($_POST["add"])){
        $auth->check_csrf();

        $role             = trim($_POST["role"] ?? "");
        $first_name       = trim($_POST["first_name"] ?? "");
        $middle_name      = trim($_POST["middle_name"] ?? "");
        $last_name        = trim($_POST["last_name"] ?? "");
        $email            = strtolower(trim($_POST["email"] ?? ""));
        $contact_number   = trim($_POST["contact_number"] ?? "");
        $department_id    = trim($_POST["department_id"] ?? "");
        $position         = trim($_POST["position"] ?? "");
        $password         = $_POST["password"] ?? "";
        $confirm_password = $_POST["confirm_password"] ?? "";

        if(!in_array($role, $allowed_roles)){
            $message = "You cannot create that role.";
        }elseif($first_name === "" || $last_name === "" || $email === ""){
            $message = "Please fill in the name and email fields.";
        }elseif(mb_strlen($first_name) > 50 || mb_strlen($middle_name) > 50 || mb_strlen($last_name) > 50){
            $message = "Names must be 50 characters or fewer.";
        }elseif(!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100){
            $message = "Invalid email address.";
        }elseif(mb_strlen($contact_number) > 20 || mb_strlen($position) > 100){
            $message = "A field is too long.";
        }elseif(strlen($password) < 10 || strlen($password) > 72){
            $message = "Password must have 10 to 72 characters.";
        }elseif($password !== $confirm_password){
            $message = "Passwords do not match.";
        }elseif(in_array($role, $department_roles) && !filter_var($department_id, FILTER_VALIDATE_INT)){
            $message = "Select an active department.";
        }else{
            try{
                $same_email = $users->show_by_email($email);

                // Only department roles keep a department.
                $department_ok = true;

                if(in_array($role, $department_roles)){
                    $department = $accounts->show_department($department_id);

                    if(count($department) === 0 || $department[0]["is_active"] != 1){
                        $department_ok = false;
                    }
                }else{
                    $department_id = null;
                }

                if(count($same_email) > 0){
                    $message = "That email address is already used by another account.";
                }elseif($department_ok === false){
                    $message = "Select an active department.";
                }else{
                    // An empty position is saved as NULL.
                    if($position === ""){
                        $position = null;
                    }

                    $password_hash = password_hash($password, PASSWORD_DEFAULT);

                    $accounts->insert_staff($role, $first_name, $middle_name, $last_name, $email, $password_hash, $contact_number, $department_id, $position);

                    $message = "Staff account created.";
                    $message_type = "success";
                }
            }catch(PDOException $e){
                error_log("Staff account error: " . $e->getMessage());
                $message = "Unable to save changes. Please try again.";
            }
        }
    }

    // Activate or deactivate a staff account
    if(isset($_POST["toggle"])){
        $auth->check_csrf();

        $id = $_POST["id"] ?? "";

        if(!filter_var($id, FILTER_VALIDATE_INT)){
            $message = "Invalid account ID.";
        }else{
            try{
                $rows = $users->show_update_data($id);

                // The rule is checked again here on the server. Hiding
                // the button in the list below is not enough.
                if(count($rows) === 0){
                    $message = "Account not found.";
                }elseif(!$accounts->can_change_account($rows[0]["id"], $rows[0]["role"], $admin["id"], $admin["role"])){
                    $message = "You cannot change this account.";
                }else{
                    if($rows[0]["account_status"] === "Active"){
                        $new_status = "Inactive";
                    }else{
                        $new_status = "Active";
                    }

                    $accounts->set_account_status($new_status, $id);

                    $message = "Account status updated.";
                    $message_type = "success";
                }
            }catch(PDOException $e){
                error_log("Staff status error: " . $e->getMessage());
                $message = "Unable to save changes. Please try again.";
            }
        }
    }

    $rows = [];
    $departments = [];

    try{
        $rows = $accounts->show_staff();
        $departments = $accounts->show_active_departments();
    }catch(PDOException $e){
        error_log("Staff list error: " . $e->getMessage());
        $message = "Unable to load staff accounts.";
    }

    $page_title = "Staff Accounts";
    require_once "../includes/header.php";
?>

    <h1>Staff and Administrator Accounts</h1>

    <section class="card">
        <h2>Create Staff Account</h2>

        <p class="muted">
            System Administrators can create LGU Administrator accounts.
            Both administrative roles can create Department Head and Personnel accounts.
        </p>

        <form method="POST">
            <?php echo $auth->csrf_field();?>

            <div class="form-group">
                <label for="role">Role</label>
                <select id="role" name="role" required>
                    <?php
                        foreach($allowed_roles as $allowed_role){
                    ?>
                        <option value="<?php echo htmlspecialchars($allowed_role);?>">
                            <?php echo htmlspecialchars($auth->role_label($allowed_role));?>
                        </option>
                    <?php
                        }
                    ?>
                </select>
            </div>

            <div class="form-group">
                <label for="first_name">First name</label>
                <input type="text" id="first_name" name="first_name" maxlength="50" required>
            </div>

            <div class="form-group">
                <label for="middle_name">Middle name</label>
                <input type="text" id="middle_name" name="middle_name" maxlength="50">
            </div>

            <div class="form-group">
                <label for="last_name">Last name</label>
                <input type="text" id="last_name" name="last_name" maxlength="50" required>
            </div>

            <div class="form-group">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" maxlength="100" required>
            </div>

            <div class="form-group">
                <label for="contact_number">Contact number</label>
                <input type="text" id="contact_number" name="contact_number" maxlength="20">
            </div>

            <div class="form-group">
                <label for="position">Position</label>
                <input type="text" id="position" name="position" maxlength="100">
            </div>

            <div class="form-group">
                <label for="department_id">Department (required for heads/personnel)</label>
                <select id="department_id" name="department_id">
                    <option value="">No department (LGU Admin)</option>
                    <?php
                        foreach($departments as $department){
                    ?>
                        <option value="<?php echo htmlspecialchars($department["id"]);?>">
                            <?php echo htmlspecialchars($department["name"]);?>
                        </option>
                    <?php
                        }
                    ?>
                </select>
            </div>

            <div class="form-group">
                <label for="password">Initial password (10 or more characters)</label>
                <input type="password" id="password" name="password" minlength="10" maxlength="72" autocomplete="new-password" required>
            </div>

            <div class="form-group">
                <label for="confirm_password">Confirm password</label>
                <input type="password" id="confirm_password" name="confirm_password" minlength="10" maxlength="72" autocomplete="new-password" required>
            </div>

            <button name="add" class="btn btn-primary">Create Account</button>
        </form>
    </section>

    <h2>Existing Staff</h2>

    <?php
        foreach($rows as $row){
    ?>
        <section class="card">
            <p>
                <strong><?php echo htmlspecialchars($row["first_name"] . " " . $row["last_name"]);?></strong> |
                <?php echo htmlspecialchars($auth->role_label($row["role"]));?>
            </p>

            <p>
                <?php echo htmlspecialchars($row["email"]);?> |
                <?php echo htmlspecialchars($row["department_name"] ?? "No department");?> |
                <?php echo htmlspecialchars($row["account_status"]);?>
            </p>

            <?php
                if($accounts->can_change_account($row["id"], $row["role"], $admin["id"], $admin["role"])){
            ?>
                <form method="POST">
                    <?php echo $auth->csrf_field();?>
                    <input type="hidden" name="id" value="<?php echo htmlspecialchars($row["id"]);?>">

                    <button name="toggle" class="btn btn-light">
                        <?php
                            if($row["account_status"] === "Active"){
                                echo "Deactivate";
                            }else{
                                echo "Reactivate";
                            }
                        ?>
                    </button>
                </form>
            <?php
                }
            ?>
        </section>
    <?php
        }
    ?>

<?php require_once "../includes/footer.php"; ?>
