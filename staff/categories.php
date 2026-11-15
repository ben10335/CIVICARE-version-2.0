<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_role(["system_admin", "lgu_admin"]);

    $complaints = new Complaints($pdo);
    $accounts = new MemberAccounts($pdo);
    $message = "";
    $message_type = "error";

    // The page shows one thing at a time: the list, the "add" form
    // (?add=1 in the address), or the "edit" form (?id=... in the address).
    $show_add = isset($_GET["add"]);
    $edit_id = $_GET["id"] ?? "";

    // Empty values so the add form can print them before the first submit.
    $name = "";
    $description = "";
    $department_id = "";

    // Add a new category
    if(isset($_POST["add"])){
        $auth->check_csrf();

        $name          = trim($_POST["name"] ?? "");
        $description   = trim($_POST["description"] ?? "");
        $department_id = trim($_POST["department_id"] ?? "");

        if($name === "" || mb_strlen($name) > 100){
            $message = "Please type a category name (up to 100 characters).";
        }elseif(mb_strlen($description) > 255){
            $message = "The description must be 255 characters or fewer.";
        }elseif($department_id !== "" && !filter_var($department_id, FILTER_VALIDATE_INT)){
            $message = "Please choose a department from the list.";
        }else{
            try{
                $rows = $complaints->show_category_by_name($name);

                // The department is optional. When one is chosen, it must exist.
                $department_ok = true;
                $save_department_id = null;

                if($department_id !== ""){
                    $department = $accounts->show_department($department_id);

                    if(count($department) === 0){
                        $department_ok = false;
                    }else{
                        $save_department_id = $department_id;
                    }
                }

                if(count($rows) > 0){
                    $message = "A category with that name already exists.";
                }elseif($department_ok === false){
                    $message = "Please choose a department from the list.";
                }else{
                    $complaints->insert_category($name, $description, $save_department_id);

                    $message = "The category \"" . $name . "\" was added.";
                    $message_type = "success";

                    // Go back to the list and clear the form.
                    $show_add = false;
                    $name = "";
                    $description = "";
                    $department_id = "";
                }
            }catch(PDOException $e){
                error_log("Category add error: " . $e->getMessage());
                $message = "The category could not be saved. Please try again.";
            }
        }
    }

    // Update an existing category
    if(isset($_POST["update"])){
        $auth->check_csrf();

        $id                 = $_POST["id"] ?? "";
        $new_name           = trim($_POST["name"] ?? "");
        $new_description    = trim($_POST["description"] ?? "");
        $new_department_id  = trim($_POST["department_id"] ?? "");

        if(!filter_var($id, FILTER_VALIDATE_INT)){
            $message = "Category not found.";
        }elseif($new_name === "" || mb_strlen($new_name) > 100){
            $message = "Please type a category name (up to 100 characters).";
        }elseif(mb_strlen($new_description) > 255){
            $message = "The description must be 255 characters or fewer.";
        }elseif($new_department_id !== "" && !filter_var($new_department_id, FILTER_VALIDATE_INT)){
            $message = "Please choose a department from the list.";
        }else{
            try{
                $rows = $complaints->show_category($id);
                $same_name = $complaints->show_category_by_name($new_name);

                $department_ok = true;
                $save_department_id = null;

                if($new_department_id !== ""){
                    $department = $accounts->show_department($new_department_id);

                    if(count($department) === 0){
                        $department_ok = false;
                    }else{
                        $save_department_id = $new_department_id;
                    }
                }

                if(count($rows) === 0){
                    $message = "Category not found.";
                }elseif(count($same_name) > 0 && $same_name[0]["id"] != $id){
                    $message = "A category with that name already exists.";
                }elseif($department_ok === false){
                    $message = "Please choose a department from the list.";
                }else{
                    $complaints->update_category($new_name, $new_description, $save_department_id, $id);

                    $message = "Your changes to \"" . $new_name . "\" were saved.";
                    $message_type = "success";

                    // Go back to the list.
                    $edit_id = "";
                }
            }catch(PDOException $e){
                error_log("Category update error: " . $e->getMessage());
                $message = "The category could not be saved. Please try again.";
            }
        }
    }

    // Show or hide a category on the complaint form
    if(isset($_POST["toggle"])){
        $auth->check_csrf();

        $id = $_POST["id"] ?? "";

        if(!filter_var($id, FILTER_VALIDATE_INT)){
            $message = "Category not found.";
        }else{
            try{
                $rows = $complaints->show_category($id);

                if(count($rows) === 0){
                    $message = "Category not found.";
                }else{
                    // Hidden categories stay in old complaints but are
                    // no longer offered on the complaint form.
                    if($rows[0]["is_active"] == 1){
                        $complaints->set_category_status(0, $id);
                        $message = "\"" . $rows[0]["name"] . "\" is now hidden from residents.";
                    }else{
                        $complaints->set_category_status(1, $id);
                        $message = "\"" . $rows[0]["name"] . "\" is now shown to residents.";
                    }

                    $message_type = "success";
                }
            }catch(PDOException $e){
                error_log("Category status error: " . $e->getMessage());
                $message = "The category could not be saved. Please try again.";
            }
        }
    }

    $rows = [];
    $departments = [];
    $selected = [];

    try{
        $rows = $complaints->show_categories();
        $departments = $accounts->show_active_departments();

        // A category was chosen for editing (?id= in the address).
        if($edit_id !== ""){
            if(filter_var($edit_id, FILTER_VALIDATE_INT)){
                $selected = $complaints->show_category($edit_id);
            }

            if(count($selected) === 0 && $message === ""){
                $message = "Category not found.";
            }
        }
    }catch(PDOException $e){
        error_log("Category list error: " . $e->getMessage());
        $message = "The categories could not be loaded.";
    }

    // Count the categories residents can see.
    $shown_count = 0;

    foreach($rows as $row){
        if($row["is_active"] == 1){
            $shown_count = $shown_count + 1;
        }
    }

    $hidden_count = count($rows) - $shown_count;

    $page_title = "Complaint Categories";
    require_once "../includes/header.php";
?>

    <h1>Complaint Categories</h1>

    <?php
        if($show_add){
    ?>
        <section class="card">
            <h2>Add a New Category</h2>

            <form method="POST">
                <?php echo $auth->csrf_field();?>

                <div class="form-group">
                    <label for="name">1. Name of the category</label>
                    <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($name);?>" maxlength="100" required>
                    <p class="form-hint">Example: Broken Streetlight</p>
                </div>

                <div class="form-group">
                    <label for="description">2. Short description (optional)</label>
                    <input type="text" id="description" name="description" value="<?php echo htmlspecialchars($description);?>" maxlength="255">
                    <p class="form-hint">Example: Streetlights that are off or damaged</p>
                </div>

                <div class="form-group">
                    <label for="department_id">3. Which department usually handles it? (optional)</label>
                    <select id="department_id" name="department_id">
                        <option value="">No usual department</option>
                        <?php
                            foreach($departments as $department){
                        ?>
                            <option value="<?php echo htmlspecialchars($department["id"]);?>" <?php if($department_id == $department["id"]){ echo "selected"; } ?>>
                                <?php echo htmlspecialchars($department["name"]);?>
                            </option>
                        <?php
                            }
                        ?>
                    </select>
                </div>

                <button name="add" class="btn btn-primary">Save Category</button>
                <a href="categories.php" class="btn btn-light">Cancel</a>
            </form>
        </section>
    <?php
        }

        foreach($selected as $row){
    ?>
        <section class="card">
            <h2>Edit Category</h2>

            <form method="POST">
                <?php echo $auth->csrf_field();?>
                <input type="hidden" name="id" value="<?php echo htmlspecialchars($row["id"]);?>">

                <div class="form-group">
                    <label for="name">1. Name of the category</label>
                    <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($row["name"]);?>" maxlength="100" required>
                </div>

                <div class="form-group">
                    <label for="description">2. Short description (optional)</label>
                    <input type="text" id="description" name="description" value="<?php echo htmlspecialchars($row["description"] ?? "");?>" maxlength="255">
                </div>

                <div class="form-group">
                    <label for="department_id">3. Which department usually handles it? (optional)</label>
                    <select id="department_id" name="department_id">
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
                <a href="categories.php" class="btn btn-light">Cancel</a>
            </form>
        </section>
    <?php
        }

        // The list is shown only when no form is open.
        if(!$show_add && count($selected) === 0){
    ?>
        <p>
            These are the choices residents see when they submit a complaint.
            <?php echo htmlspecialchars($shown_count);?> shown, <?php echo htmlspecialchars($hidden_count);?> hidden.
        </p>

        <p><a href="categories.php?add=1" class="btn btn-primary">+ Add a New Category</a></p>

        <?php
            if(count($rows) === 0){
        ?>
            <p>There are no categories yet. Add the first one with the button above.</p>
        <?php
            }

            foreach($rows as $row){
        ?>
            <section class="card">
                <h2><?php echo htmlspecialchars($row["name"]);?></h2>

                <?php
                    if($row["description"] !== null && $row["description"] !== ""){
                ?>
                    <p class="muted"><?php echo htmlspecialchars($row["description"]);?></p>
                <?php
                    }
                ?>

                <p>
                    <strong>Usual department:</strong> <?php echo htmlspecialchars($row["department_name"] ?? "None");?><br>

                    <strong>Status:</strong>
                    <?php
                        if($row["is_active"] == 1){
                            echo "Shown to residents";
                        }else{
                            echo "Hidden from residents";
                        }
                    ?>
                </p>

                <form method="POST">
                    <?php echo $auth->csrf_field();?>
                    <input type="hidden" name="id" value="<?php echo htmlspecialchars($row["id"]);?>">

                    <a href="categories.php?id=<?php echo htmlspecialchars($row["id"]);?>" class="btn btn-primary">Edit</a>

                    <button name="toggle" class="btn btn-light">
                        <?php
                            if($row["is_active"] == 1){
                                echo "Hide from residents";
                            }else{
                                echo "Show to residents";
                            }
                        ?>
                    </button>
                </form>
            </section>
        <?php
            }
        }
    ?>

<?php require_once "../includes/footer.php"; ?>
