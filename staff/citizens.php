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

    $decisions = ["Verified", "Rejected"];
    $statuses = ["Pending", "Verified", "Rejected"];

    // Verify or reject a citizen account
    if(isset($_POST["verify"])){
        $auth->check_csrf();

        $id      = $_POST["id"] ?? "";
        $status  = $_POST["status"] ?? "";
        $remarks = trim($_POST["remarks"] ?? "");

        if(!filter_var($id, FILTER_VALIDATE_INT)){
            $message = "Invalid citizen ID.";
        }elseif(!in_array($status, $decisions)){
            $message = "Invalid decision.";
        }elseif($status === "Rejected" && $remarks === ""){
            $message = "Please enter a rejection reason.";
        }elseif(mb_strlen($remarks) > 255){
            $message = "Remarks must be 255 characters or fewer.";
        }else{
            try{
                $rows = $accounts->show_citizen($id);

                if(count($rows) === 0){
                    $message = "Citizen not found.";
                }else{
                    // Empty remarks are saved as NULL.
                    if($remarks === ""){
                        $remarks = null;
                    }

                    $accounts->verify_citizen($status, $remarks, $admin["id"], $id);

                    $logs = new ActivityLogs($pdo);
                    $logs->insert_data($admin["id"], "citizen_verification", "users", $id, "Verification decision: " . $status);

                    $message = "Changes saved.";
                    $message_type = "success";
                }
            }catch(PDOException $e){
                error_log("Citizen verification error: " . $e->getMessage());
                $message = "Unable to save changes. Please try again.";
            }
        }
    }

    // Activate or deactivate a citizen account
    if(isset($_POST["toggle"])){
        $auth->check_csrf();

        $id = $_POST["id"] ?? "";

        if(!filter_var($id, FILTER_VALIDATE_INT)){
            $message = "Invalid citizen ID.";
        }else{
            try{
                $rows = $users->show_update_data($id);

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

                    $message = "Changes saved.";
                    $message_type = "success";
                }
            }catch(PDOException $e){
                error_log("Citizen account error: " . $e->getMessage());
                $message = "Unable to save changes. Please try again.";
            }
        }
    }

    // Search and filter values from the address (?search=...&status=...)
    $search = trim($_GET["search"] ?? "");
    $status = trim($_GET["status"] ?? "");

    // Any other value means "show all".
    if(!in_array($status, $statuses)){
        $status = "";
    }

    $rows = [];

    try{
        $rows = $accounts->show_citizens($status, $search);
    }catch(PDOException $e){
        error_log("Citizen list error: " . $e->getMessage());
        $message = "Unable to load citizens.";
    }

    $page_title = "Citizen Accounts";
    require_once "../includes/header.php";
?>

    <h1>Citizen Accounts and Verification</h1>

    <section class="card">
        <form method="GET">
            <div class="form-group">
                <label for="search">Search name or email</label>
                <input type="text" id="search" name="search" value="<?php echo htmlspecialchars($search);?>">
            </div>

            <div class="form-group">
                <label for="status">Verification</label>
                <select id="status" name="status">
                    <option value="">All</option>
                    <?php
                        foreach($statuses as $type){
                    ?>
                        <option value="<?php echo htmlspecialchars($type);?>" <?php if($status === $type){ echo "selected"; } ?>>
                            <?php echo htmlspecialchars($type);?>
                        </option>
                    <?php
                        }
                    ?>
                </select>
            </div>

            <button class="btn btn-primary">Filter</button>
        </form>
    </section>

    <?php
        if(count($rows) === 0){
    ?>
        <p>No citizens found.</p>
    <?php
        }

        foreach($rows as $row){
    ?>
        <section class="card">
            <h2><?php echo htmlspecialchars($row["first_name"] . " " . $row["last_name"]);?></h2>

            <p>
                <?php echo htmlspecialchars($row["email"]);?> |
                <?php echo htmlspecialchars($row["verification_status"]);?> |
                Account: <?php echo htmlspecialchars($row["account_status"]);?>
            </p>

            <form method="POST">
                <?php echo $auth->csrf_field();?>
                <input type="hidden" name="id" value="<?php echo htmlspecialchars($row["id"]);?>">

                <div class="form-group">
                    <label>Verification decision</label>
                    <select name="status">
                        <option value="Verified">Verify</option>
                        <option value="Rejected">Reject</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Remarks / rejection reason</label>
                    <input type="text" name="remarks" maxlength="255" placeholder="Required when rejecting">
                </div>

                <button name="verify" class="btn btn-primary">Save decision</button>
            </form>

            <br>

            <form method="POST">
                <?php echo $auth->csrf_field();?>
                <input type="hidden" name="id" value="<?php echo htmlspecialchars($row["id"]);?>">

                <button name="toggle" class="btn btn-light">
                    <?php
                        if($row["account_status"] === "Active"){
                            echo "Deactivate account";
                        }else{
                            echo "Reactivate account";
                        }
                    ?>
                </button>
            </form>
        </section>
    <?php
        }
    ?>

<?php require_once "../includes/footer.php"; ?>
