<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_role(["system_admin", "lgu_admin"]);

    $complaints = new Complaints($pdo);
    $accounts = new MemberAccounts($pdo);
    $message = "";
    $message_type = "error";

    // Add a new category
    if(isset($_POST["add"])){
        $auth->check_csrf();

        $name          = trim($_POST["name"] ?? "");
        $description   = trim($_POST["description"] ?? "");
        $department_id = trim($_POST["department_id"] ?? "");

        if($name === "" || mb_strlen($name) > 100){
            $message = "Enter a category name (max 100 characters).";
        }elseif(mb_strlen($description) > 255){
            $message = "Description must be 255 characters or fewer.";
        }elseif($department_id !== "" && !filter_var($department_id, FILTER_VALIDATE_INT)){
            $message = "Invalid department.";
        }else{
            try{
                $rows = $complaints->show_category_by_name($name);

                // The department is optional. When one is chosen, it must exist.
                $department_ok = true;

                if($department_id === ""){
                    $department_id = null;
                }else{
                    $department = $accounts->show_department($department_id);

                    if(count($department) === 0){
                        $department_ok = false;
                    }
                }

                if(count($rows) > 0){
                    $message = "That category name already exists.";
                }elseif($department_ok === false){
                    $message = "Invalid department.";
                }else{
                    $complaints->insert_category($name, $description, $department_id);

                    $message = "Category saved.";
                    $message_type = "success";
                }
            }catch(PDOException $e){
                error_log("Category add error: " . $e->getMessage());
                $message = "Unable to save changes. Please try again.";
            }
        }
    }

    // Update an existing category
    if(isset($_POST["update"])){
        $auth->check_csrf();

        $id            = $_POST["id"] ?? "";
        $name          = trim($_POST["name"] ?? "");
        $description   = trim($_POST["description"] ?? "");
        $department_id = trim($_POST["department_id"] ?? "");

        if(!filter_var($id, FILTER_VALIDATE_INT)){
            $message = "Invalid category ID.";
        }elseif($name === "" || mb_strlen($name) > 100){
            $message = "Enter a category name (max 100 characters).";
        }elseif(mb_strlen($description) > 255){
            $message = "Description must be 255 characters or fewer.";
        }elseif($department_id !== "" && !filter_var($department_id, FILTER_VALIDATE_INT)){
            $message = "Invalid department.";
        }else{
            try{
                $rows = $complaints->show_category($id);
                $same_name = $complaints->show_category_by_name($name);

                $department_ok = true;

                if($department_id === ""){
                    $department_id = null;
                }else{
                    $department = $accounts->show_department($department_id);

                    if(count($department) === 0){
                        $department_ok = false;
                    }
                }

                if(count($rows) === 0){
                    $message = "Category not found.";
                }elseif(count($same_name) > 0 && $same_name[0]["id"] != $id){
                    $message = "That category name already exists.";
                }elseif($department_ok === false){
                    $message = "Invalid department.";
                }else{
                    $complaints->update_category($name, $description, $department_id, $id);

                    $message = "Category saved.";
                    $message_type = "success";
                }
            }catch(PDOException $e){
                error_log("Category update error: " . $e->getMessage());
                $message = "Unable to save changes. Please try again.";
            }
        }
    }

    // Activate or deactivate a category
    if(isset($_POST["toggle"])){
        $auth->check_csrf();

        $id = $_POST["id"] ?? "";

        if(!filter_var($id, FILTER_VALIDATE_INT)){
            $message = "Invalid category ID.";
        }else{
            try{
                $rows = $complaints->show_category($id);

                if(count($rows) === 0){
                    $message = "Category not found.";
                }else{
                    // Inactive categories stay in old complaints but
                    // are no longer offered on the complaint form.
                    if($rows[0]["is_active"] == 1){
                        $complaints->set_category_status(0, $id);
                    }else{
                        $complaints->set_category_status(1, $id);
                    }

                    $message = "Category saved.";
                    $message_type = "success";
                }
            }catch(PDOException $e){
                error_log("Category status error: " . $e->getMessage());
                $message = "Unable to save changes. Please try again.";
            }
        }
    }

    $rows = [];
    $departments = [];

    try{
        $rows = $complaints->show_categories();
        $departments = $accounts->show_active_departments();
    }catch(PDOException $e){
        error_log("Category list error: " . $e->getMessage());
        $message = "Unable to load categories.";
    }

    $page_title = "Complaint Categories";
    require_once "../includes/header.php";
?>

    <h1>Complaint Category Management</h1>

    <section class="card">
        <h2>Add Category</h2>

        <form method="POST">
            <?php echo $auth->csrf_field();?>

            <div class="form-group">
                <label for="name">Category name</label>
                <input type="text" id="name" name="name" maxlength="100" required>
            </div>

            <div class="form-group">
                <label for="description">Description</label>
                <input type="text" id="description" name="description" maxlength="255">
            </div>

            <div class="form-group">
                <label for="department_id">Usual department (optional)</label>
                <select id="department_id" name="department_id">
                    <option value="">No usual department</option>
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

            <button name="add" class="btn btn-primary">Add Category</button>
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
                    <label>Category</label>
                    <input type="text" name="name" maxlength="100" value="<?php echo htmlspecialchars($row["name"]);?>" required>
                </div>

                <div class="form-group">
                    <label>Description</label>
                    <input type="text" name="description" maxlength="255" value="<?php echo htmlspecialchars($row["description"] ?? "");?>">
                </div>

                <div class="form-group">
                    <label>Usual department (optional)</label>
                    <select name="department_id">
                        <option value="">No usual department</option>
                        <?php
                            foreach($departments as $department){
                        ?>
                            <option value="<?php echo htmlspecialchars($department["id"]);?>" <?php if($row["default_department_id"] == $department["id"]){ echo "selected"; } ?>>
                                <?php echo htmlspecialchars($department["name"]);?>
                            </option>
                        <?php
                            }
                        ?>
                    </select>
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