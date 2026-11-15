<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_role(["system_admin", "lgu_admin"]);

    $accounts = new MemberAccounts($pdo);
    $message = "";
    $message_type = "error";

    // Add a new department
    if(isset($_POST["add"])){
        $auth->check_csrf();

        $name        = trim($_POST["name"] ?? "");
        $description = trim($_POST["description"] ?? "");

        if($name === "" || mb_strlen($name) > 100){
            $message = "Enter a department name (max 100 characters).";
        }elseif(mb_strlen($description) > 255){
            $message = "Description must be 255 characters or fewer.";
        }else{
            try{
                $rows = $accounts->show_department_by_name($name);

                if(count($rows) > 0){
                    $message = "That department name already exists.";
                }else{
                    $accounts->insert_department($name, $description);

                    $message = "Department saved.";
                    $message_type = "success";
                }
            }catch(PDOException $e){
                error_log("Department add error: " . $e->getMessage());
                $message = "Unable to save changes. Please try again.";
            }
        }
    }

    // Update an existing department
    if(isset($_POST["update"])){
        $auth->check_csrf();

        $id          = $_POST["id"] ?? "";
        $name        = trim($_POST["name"] ?? "");
        $description = trim($_POST["description"] ?? "");

        if(!filter_var($id, FILTER_VALIDATE_INT)){
            $message = "Invalid department ID.";
        }elseif($name === "" || mb_strlen($name) > 100){
            $message = "Enter a department name (max 100 characters).";
        }elseif(mb_strlen($description) > 255){
            $message = "Description must be 255 characters or fewer.";
        }else{
            try{
                $rows = $accounts->show_department($id);
                $same_name = $accounts->show_department_by_name($name);

                if(count($rows) === 0){
                    $message = "Department not found.";
                }elseif(count($same_name) > 0 && $same_name[0]["id"] != $id){
                    $message = "That department name already exists.";
                }else{
                    $accounts->update_department($name, $description, $id);

                    $message = "Department saved.";
                    $message_type = "success";
                }
            }catch(PDOException $e){
                error_log("Department update error: " . $e->getMessage());
                $message = "Unable to save changes. Please try again.";
            }
        }
    }

    // Activate or deactivate a department
    if(isset($_POST["toggle"])){
        $auth->check_csrf();

        $id = $_POST["id"] ?? "";

        if(!filter_var($id, FILTER_VALIDATE_INT)){
            $message = "Invalid department ID.";
        }else{
            try{
                $rows = $accounts->show_department($id);

                if(count($rows) === 0){
                    $message = "Department not found.";
                }elseif($rows[0]["is_active"] == 1){
                    // A department with active staff cannot be deactivated.
                    $staff = $accounts->show_active_staff($id);

                    if(count($staff) > 0){
                        $message = "Deactivate or move active staff first.";
                    }else{
                        $accounts->set_department_status(0, $id);

                        $message = "Department saved.";
                        $message_type = "success";
                    }
                }else{
                    $accounts->set_department_status(1, $id);

                    $message = "Department saved.";
                    $message_type = "success";
                }
            }catch(PDOException $e){
                error_log("Department status error: " . $e->getMessage());
                $message = "Unable to save changes. Please try again.";
            }
        }
    }

    $rows = [];

    try{
        $rows = $accounts->show_departments();
    }catch(PDOException $e){
        error_log("Department list error: " . $e->getMessage());
        $message = "Unable to load departments.";
    }

    $page_title = "Departments";
    require_once "../includes/header.php";
?>

    <h1>Department Management</h1>

    <section class="card">
        <h2>Add Department</h2>

        <form method="POST">
            <?php echo $auth->csrf_field();?>

            <div class="form-group">
                <label for="name">Department name</label>
                <input type="text" id="name" name="name" maxlength="100" required>
            </div>

            <div class="form-group">
                <label for="description">Description</label>
                <input type="text" id="description" name="description" maxlength="255">
            </div>

            <button name="add" class="btn btn-primary">Add Department</button>
        </form>
    </section>

    <?php
        foreach($rows as $row){
    ?>
        <section class="card">
            <p>
                Status:
                <?php
                    if($row["is_active"] == 1){
                        echo "Active";
                    }else{
                        echo "Inactive";
                    }
                ?>
            </p>

            <form method="POST">
                <?php echo $auth->csrf_field();?>
                <input type="hidden" name="id" value="<?php echo htmlspecialchars($row["id"]);?>">

                <div class="form-group">
                    <label>Department</label>
                    <input type="text" name="name" maxlength="100" value="<?php echo htmlspecialchars($row["name"]);?>" required>
                </div>

                <div class="form-group">
                    <label>Description</label>
                    <input type="text" name="description" maxlength="255" value="<?php echo htmlspecialchars($row["description"] ?? "");?>">
                </div>

                <button name="update" class="btn btn-primary">Save Changes</button>
            </form>

            <br>

            <form method="POST">
                <?php echo $auth->csrf_field();?>
                <input type="hidden" name="id" value="<?php echo htmlspecialchars($row["id"]);?>">

                <button name="toggle" class="btn btn-light">
                    <?php
                        if($row["is_active"] == 1){
                            echo "Deactivate";
                        }else{
                            echo "Activate";
                        }
                    ?>
                </button>
            </form>
        </section>
    <?php
        }
    ?>

<?php require_once "../includes/footer.php"; ?>
