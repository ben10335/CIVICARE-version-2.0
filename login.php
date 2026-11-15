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

    <section class="card form-card">
        <h1>Log In</h1>
        <p class="muted">Log in to submit and track complaints, or to manage barangay services.</p>

        <form method="POST">
            <?php echo $auth->csrf_field();?>

            <div class="form-group">
                <label for="email">Email address</label>
                <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($email);?>" autocomplete="email" required>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" autocomplete="current-password" required>
            </div>

            <button name="login" class="btn btn-primary btn-block">Log In</button>
        </form>
        <p><a href="<?php echo BASE_URL;?>register.php">Create a citizen account</a></p>
    </section>

<?php require_once "includes/footer.php"; ?>
