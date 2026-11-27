<?php
    require_once "dbconn.php";
    require_once "civicare_functions.php";

    $auth = new Auth($pdo);
    $message = "";
    $message_type = "error";
    $email = "";

    // Already logged in? Go straight to the dashboard.
    if($auth->user() !== null){
        header("Location: " . BASE_URL . $auth->dashboard_url());
        exit();
    }

    if(isset($_POST["login"])){
        $auth->check_csrf();

        $email    = trim($_POST["email"] ?? "");
        $password = $_POST["password"] ?? "";   // passwords are not trimmed

        if($email === "" || $password === ""){
            $message = "Email and password are required.";
        }elseif(!filter_var($email, FILTER_VALIDATE_EMAIL)){
            $message = "Please enter a valid email address.";
        }else{
            try{
                $message = $auth->login($email, $password);

                if($message === ""){
                    header("Location: " . BASE_URL . $auth->dashboard_url());
                    exit();
                }
            }catch(PDOException $e){
                error_log("Login error: " . $e->getMessage());
                $message = "Unable to log in right now. Please try again.";
            }
        }
    }

    $page_title = "Log In";
    require_once "includes/header.php";
?>

    <div class="narrow-page">
        <a class="back-link" href="<?php echo BASE_URL;?>index.php">&larr; Back to Home</a>

        <section class="form-card">
            <p class="eyebrow">Welcome back</p>
            <h1>Log in to <?php echo htmlspecialchars($system_name);?></h1>

            <form method="POST">
                <?php echo $auth->csrf_field();?>

                <div class="form-group">
                    <label for="email">Email address</label>
                    <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($email);?>" placeholder="name@example.com" autocomplete="email" required>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="req-field">
                        <input type="password" id="password" name="password" placeholder="Enter your password" autocomplete="current-password" required>
                        <span class="req">*</span>
                    </div>
                </div>

                <button name="login" class="btn btn-primary btn-block">Log in</button>
            </form>

            <p class="center-link muted">No account yet? Accounts are made at the barangay office. Bring a valid ID.</p>
        </section>
    </div>

<?php require_once "includes/footer.php"; ?>
