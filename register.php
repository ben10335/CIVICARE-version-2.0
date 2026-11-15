<?php
    require_once "dbconn.php";
    require_once "civicare_functions.php";

    $auth = new Auth($pdo);
    $users = new Users($pdo);
    $accounts = new MemberAccounts($pdo);
    $message = "";
    $message_type = "error";

    // Logged-in users do not need to register.
    if($auth->user() !== null){
        header("Location: " . BASE_URL . $auth->dashboard_url());
        exit();
    }

    // Empty values so the form can print them before the first submit.
    $first_name = "";
    $middle_name = "";
    $last_name = "";
    $email = "";
    $contact_number = "";
    $birthdate = "";
    $house_street = "";
    $purok = "";

    if(isset($_POST["register"])){
        $auth->check_csrf();

        $first_name       = trim($_POST["first_name"] ?? "");
        $middle_name      = trim($_POST["middle_name"] ?? "");
        $last_name        = trim($_POST["last_name"] ?? "");
        $email            = strtolower(trim($_POST["email"] ?? ""));
        $contact_number   = trim($_POST["contact_number"] ?? "");
        $birthdate        = trim($_POST["birthdate"] ?? "");
        $house_street     = trim($_POST["house_street"] ?? "");
        $purok            = trim($_POST["purok"] ?? "");
        $password         = $_POST["password"] ?? "";
        $confirm_password = $_POST["confirm_password"] ?? "";

        $fields = [$first_name, $last_name, $email, $birthdate, $house_street, $purok, $password];
        $empty = false;

        foreach($fields as $field){
            if($field === ""){
                $empty = true;
            }
        }

        if($empty === true){
            $message = "Please fill in all required fields.";
        }elseif(mb_strlen($first_name) > 50 || mb_strlen($middle_name) > 50 || mb_strlen($last_name) > 50){
            $message = "Names must be 50 characters or fewer.";
        }elseif(!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100){
            $message = "Invalid email address.";
        }elseif(mb_strlen($contact_number) > 20){
            $message = "Contact number is too long.";
        }elseif(!preg_match("/^\d{4}-\d{2}-\d{2}$/", $birthdate) || strtotime($birthdate) === false || $birthdate > date("Y-m-d")){
            $message = "Enter a valid birthdate.";
        }elseif(mb_strlen($house_street) > 150 || mb_strlen($purok) > 50){
            $message = "Address is too long.";
        }elseif(strlen($password) < 10 || strlen($password) > 72){
            $message = "Password must have 10 to 72 characters.";
        }elseif($password !== $confirm_password){
            $message = "Passwords do not match.";
        }else{
            try{
                $rows = $users->show_by_email($email);

                if(count($rows) > 0){
                    $message = "That email address is already registered.";
                }else{
                    $password_hash = password_hash($password, PASSWORD_DEFAULT);

                    $accounts->insert_citizen($first_name, $middle_name, $last_name, $email, $password_hash, $contact_number, $birthdate, $house_street, $purok);

                    header("Location: " . BASE_URL . "login.php?msg=registered");
                    exit();
                }
            }catch(PDOException $e){
                error_log("Registration error: " . $e->getMessage());
                $message = "Unable to create the account. Please try again.";
            }
        }
    }

    $page_title = "Citizen Registration";
    require_once "includes/header.php";
?>

    <section class="card form-card">
        <h1>Create Citizen Account</h1>

        <p class="muted">After registration, your account will be Pending until the LGU Administrator verifies it.</p>

        <form method="POST">
            <?php echo $auth->csrf_field();?>

            <div class="form-group">
                <label for="first_name">First name</label>
                <input type="text" id="first_name" name="first_name" value="<?php echo htmlspecialchars($first_name);?>" maxlength="50" required>
            </div>

            <div class="form-group">
                <label for="middle_name">Middle name (optional)</label>
                <input type="text" id="middle_name" name="middle_name" value="<?php echo htmlspecialchars($middle_name);?>" maxlength="50">
            </div>

            <div class="form-group">
                <label for="last_name">Last name</label>
                <input type="text" id="last_name" name="last_name" value="<?php echo htmlspecialchars($last_name);?>" maxlength="50" required>
            </div>

            <div class="form-group">
                <label for="email">Email address</label>
                <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($email);?>" maxlength="100" required>
            </div>

            <div class="form-group">
                <label for="contact_number">Contact number (optional)</label>
                <input type="text" id="contact_number" name="contact_number" value="<?php echo htmlspecialchars($contact_number);?>" maxlength="20">
            </div>

            <div class="form-group">
                <label for="birthdate">Birthdate</label>
                <input type="date" id="birthdate" name="birthdate" value="<?php echo htmlspecialchars($birthdate);?>" required>
            </div>

            <div class="form-group">
                <label for="house_street">House / Street</label>
                <input type="text" id="house_street" name="house_street" value="<?php echo htmlspecialchars($house_street);?>" maxlength="150" required>
            </div>

            <div class="form-group">
                <label for="purok">Purok</label>
                <input type="text" id="purok" name="purok" value="<?php echo htmlspecialchars($purok);?>" maxlength="50" required>
            </div>

            <div class="form-group">
                <label for="password">Password (10 or more characters)</label>
                <input type="password" id="password" name="password" minlength="10" maxlength="72" autocomplete="new-password" required>
            </div>

            <div class="form-group">
                <label for="confirm_password">Confirm password</label>
                <input type="password" id="confirm_password" name="confirm_password" minlength="10" maxlength="72" autocomplete="new-password" required>
            </div>

            <button name="register" class="btn btn-primary">Register</button>
            <a href="<?php echo BASE_URL;?>login.php">Already have an account?</a>
        </form>
    </section>

<?php require_once "includes/footer.php"; ?>
