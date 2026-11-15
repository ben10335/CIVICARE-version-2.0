<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_role(["citizen"]);

    $users = new Users($pdo);
    $accounts = new MemberAccounts($pdo);
    $message = "";
    $message_type = "error";

    // A citizen can only open their own profile, so the id
    // always comes from the login session, never from the form.
    $id = $auth->user()["id"];

    if(isset($_POST["update"])){
        $auth->check_csrf();

        $first_name     = trim($_POST["first_name"] ?? "");
        $middle_name    = trim($_POST["middle_name"] ?? "");
        $last_name      = trim($_POST["last_name"] ?? "");
        $email          = strtolower(trim($_POST["email"] ?? ""));
        $contact_number = trim($_POST["contact_number"] ?? "");
        $house_street   = trim($_POST["house_street"] ?? "");
        $purok          = trim($_POST["purok"] ?? "");

        if($first_name === "" || $last_name === "" || $email === "" || $house_street === "" || $purok === ""){
            $message = "Please fill in all required fields.";
        }elseif(mb_strlen($first_name) > 50 || mb_strlen($middle_name) > 50 || mb_strlen($last_name) > 50){
            $message = "Names must be 50 characters or fewer.";
        }elseif(!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100){
            $message = "Invalid email address.";
        }elseif(mb_strlen($contact_number) > 20){
            $message = "Contact number is too long.";
        }elseif(mb_strlen($house_street) > 150 || mb_strlen($purok) > 50){
            $message = "Address is too long.";
        }else{
            try{
                // The email must not belong to another account.
                $rows = $users->show_by_email($email);

                if(count($rows) > 0 && $rows[0]["id"] != $id){
                    $message = "That email address is already used by another account.";
                }else{
                    $accounts->update_citizen($first_name, $middle_name, $last_name, $email, $contact_number, $house_street, $purok, $id);

                    $message = "Profile updated successfully.";
                    $message_type = "success";
                }
            }catch(PDOException $e){
                error_log("Profile update error: " . $e->getMessage());
                $message = "Unable to save changes. Please try again.";
            }
        }
    }

    $rows = [];

    try{
        $rows = $accounts->show_citizen($id);

        if(count($rows) === 0){
            $message = "Profile not found.";
        }
    }catch(PDOException $e){
        error_log("Profile error: " . $e->getMessage());
        $message = "Unable to load your profile.";
    }

    $page_title = "My Profile";
    require_once "../includes/header.php";
?>

    <h1>My Citizen Profile</h1>

    <?php
        foreach($rows as $row){
    ?>
        <section class="card">
            <p><strong>Verification:</strong> <?php echo htmlspecialchars($row["verification_status"]);?></p>

            <?php
                if($row["verification_status"] === "Rejected"){
            ?>
                <p><strong>Reason:</strong> <?php echo htmlspecialchars($row["verification_remarks"] ?? "");?></p>
            <?php
                }
            ?>

            <p class="muted">
                The LGU Administrator must verify your account before you can submit complaints.
                Birthdate cannot be edited here. Contact the LGU office for corrections.
            </p>

            <form method="POST">
                <?php echo $auth->csrf_field();?>

                <div class="form-group">
                    <label for="first_name">First name</label>
                    <input type="text" id="first_name" name="first_name" value="<?php echo htmlspecialchars($row["first_name"]);?>" maxlength="50" required>
                </div>

                <div class="form-group">
                    <label for="middle_name">Middle name</label>
                    <input type="text" id="middle_name" name="middle_name" value="<?php echo htmlspecialchars($row["middle_name"] ?? "");?>" maxlength="50">
                </div>

                <div class="form-group">
                    <label for="last_name">Last name</label>
                    <input type="text" id="last_name" name="last_name" value="<?php echo htmlspecialchars($row["last_name"]);?>" maxlength="50" required>
                </div>

                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($row["email"]);?>" maxlength="100" required>
                </div>

                <div class="form-group">
                    <label for="contact_number">Contact number</label>
                    <input type="text" id="contact_number" name="contact_number" value="<?php echo htmlspecialchars($row["contact_number"] ?? "");?>" maxlength="20">
                </div>

                <div class="form-group">
                    <label for="house_street">House / Street</label>
                    <input type="text" id="house_street" name="house_street" value="<?php echo htmlspecialchars($row["house_street"]);?>" maxlength="150" required>
                </div>

                <div class="form-group">
                    <label for="purok">Purok</label>
                    <input type="text" id="purok" name="purok" value="<?php echo htmlspecialchars($row["purok"]);?>" maxlength="50" required>
                </div>

                <p><strong>Birthdate:</strong> <?php echo htmlspecialchars($row["birthdate"]);?></p>

                <button name="update" class="btn btn-primary">Save Profile</button>
            </form>
        </section>
    <?php
        }
    ?>

<?php require_once "../includes/footer.php"; ?>
