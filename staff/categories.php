<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_role(["system_admin", "lgu_admin"]);

    $complaints = new Complaints($pdo);
    $message = "";
    $message_type = "error";

    // Complaint categories are what the barangay offers residents to
    // choose from, so they are barangay work. The System Administrator
    // is refused the whole page, and the attempt is written to the
    // activity log.
    $policy = new RolePolicy($pdo);

    $actor = $auth->user();

    if(!$policy->can_manage_categories($actor["role"])){
        $policy->block($actor["id"], "staff/categories.php");
    }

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
                    $department = $complaints->show_department($department_id);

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
                    $department = $complaints->show_department($new_department_id);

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
        $departments = $complaints->show_active_departments();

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

    <?php
        if($show_add){
    ?>
        <a class="back-link" href="categories.php">&larr; Back to Complaint categories</a>

        <div class="page-intro">
            <p class="eyebrow">Manage records</p>
            <h1>Add a category</h1>
            <p>Residents will see this choice when they submit a complaint.</p>
        </div>

        <section class="card wide-form">
            <form method="POST" class="row-form">
                <?php echo $auth->csrf_field();?>

                <div class="form-row cols-2">

                <div class="form-group">
                    <label for="name">1. Name of the category</label>
                    <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($name);?>" maxlength="100" required>
                    <span class="form-hint">Example: Broken Streetlight</span>
                </div>

                <div class="form-group">
                    <label for="description">2. Short description <span class="optional">Optional</span></label>
                    <input type="text" id="description" name="description" value="<?php echo htmlspecialchars($description);?>" maxlength="255">
                    <span class="form-hint">Example: Streetlights that are off or damaged</span>
                </div>

                </div>

                <div class="form-row">

                <div class="form-group">
                    <label for="department_id">3. Which department usually handles it? <span class="optional">Optional</span></label>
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

                </div>

                <div class="button-row">
                    <button name="add" class="btn btn-primary"
                            data-confirm="Add this category?"
                            data-confirm-note="Residents will be able to choose it when reporting a concern."
                            data-confirm-yes="Yes, add it">Save category</button>
                    <a href="categories.php" class="btn">Cancel</a>
                </div>
            </form>
        </section>
    <?php
        }

        foreach($selected as $row){
    ?>
        <a class="back-link" href="categories.php">&larr; Back to Complaint categories</a>

        <div class="page-intro">
            <p class="eyebrow">Manage records</p>
            <h1>Edit category</h1>
            <p>Change the name, description, or usual department of this category.</p>
        </div>

        <section class="card wide-form">
            <form method="POST" class="row-form">
                <?php echo $auth->csrf_field();?>
                <input type="hidden" name="id" value="<?php echo htmlspecialchars($row["id"]);?>">

                <div class="form-row cols-2">

                <div class="form-group">
                    <label for="name">1. Name of the category</label>
                    <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($row["name"]);?>" maxlength="100" required>
                </div>

                <div class="form-group">
                    <label for="description">2. Short description <span class="optional">Optional</span></label>
                    <input type="text" id="description" name="description" value="<?php echo htmlspecialchars($row["description"] ?? "");?>" maxlength="255">
                </div>

                </div>

                <div class="form-row">

                <div class="form-group">
                    <label for="department_id">3. Which department usually handles it? <span class="optional">Optional</span></label>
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

                </div>

                <div class="button-row">
                    <button name="update" class="btn btn-primary"
                            data-confirm="Save these changes?"
                            data-confirm-note="The new wording shows everywhere this category appears."
                            data-confirm-yes="Yes, save">Save changes</button>
                    <a href="categories.php" class="btn">Cancel</a>
                </div>
            </form>
        </section>
    <?php
        }

        // The list is shown only when no form is open.
        if(!$show_add && count($selected) === 0){
    ?>
        <a class="back-link" href="<?php echo BASE_URL;?>staff/dashboard.php">&larr; Back to Home</a>

        <div class="page-intro with-action">
            <div>
                <p class="eyebrow">Manage records</p>
                <h1>Complaint categories</h1>
                <p>
                    Categories residents can choose when reporting a concern.
                    <?php echo htmlspecialchars($shown_count);?> shown, <?php echo htmlspecialchars($hidden_count);?> hidden.
                </p>
            </div>
            <a href="categories.php?add=1" class="btn btn-primary">Add a category</a>
        </div>

        <?php
            if(count($rows) === 0){
        ?>
            <section class="card">
                <p class="muted">There are no categories yet. Add the first one with the "Add a category" button.</p>
            </section>
        <?php
            }else{
        ?>

        <div class="cat-list">

            <?php
                foreach($rows as $row){
            ?>
                <div class="cat-row<?php if($row["is_active"] != 1){ echo " cat-hidden"; } ?>">

                    <!-- First line: the name, and whether residents see it -->
                    <span class="cat-name"><?php echo htmlspecialchars($row["name"]);?></span>

                    <span class="cat-status">
                        <?php
                            if($row["is_active"] == 1){
                        ?>
                            <span class="status">Shown to residents</span>
                        <?php
                            }else{
                        ?>
                            <span class="status inactive">Hidden from residents</span>
                        <?php
                            }
                        ?>
                    </span>

                    <!-- Second line: what it is for, and the two buttons -->
                    <span class="cat-desc">
                        <?php
                            if($row["description"] !== null && $row["description"] !== ""){
                                echo htmlspecialchars($row["description"]);
                            }else{
                                echo "No description";
                            }
                        ?>
                    </span>

                    <span class="cat-actions">

                        <a href="categories.php?id=<?php echo htmlspecialchars($row["id"]);?>"
                           class="btn btn-icon-sm" title="Edit" aria-label="Edit">
                            <!-- Pencil -->
                            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M14 5l4 4"/>
                            </svg>
                        </a>

                        <form method="POST" action="categories.php">
                            <?php echo $auth->csrf_field();?>
                            <input type="hidden" name="id" value="<?php echo htmlspecialchars($row["id"]);?>">

                            <?php
                                if($row["is_active"] == 1){
                            ?>
                                <button name="toggle" class="btn btn-icon-sm btn-danger"
                                        title="Hide from residents" aria-label="Hide from residents"
                                        data-confirm="Hide this category?"
                                        data-confirm-note="Residents will no longer be able to choose it. Complaints already using it are kept."
                                        data-confirm-yes="Yes, hide it">
                                    <!-- Crossed-out eye -->
                                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                                        <path d="M2 12s4-6 10-6 10 6 10 6-4 6-10 6S2 12 2 12z"/>
                                        <circle cx="12" cy="12" r="3"/>
                                        <path d="M3 3l18 18"/>
                                    </svg>
                                </button>
                            <?php
                                }else{
                            ?>
                                <button name="toggle" class="btn btn-icon-sm"
                                        title="Show to residents" aria-label="Show to residents"
                                        data-confirm="Show this category again?"
                                        data-confirm-note="Residents will be able to choose it when reporting a concern.">
                                    <!-- Eye -->
                                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                                        <path d="M2 12s4-6 10-6 10 6 10 6-4 6-10 6S2 12 2 12z"/>
                                        <circle cx="12" cy="12" r="3"/>
                                    </svg>
                                </button>
                            <?php
                                }
                            ?>
                        </form>

                    </span>

                    <!-- Third line: where it usually goes -->
                    <span class="cat-dept">
                        Usual department:
                        <span class="cat-dept-name"><?php echo htmlspecialchars($row["department_name"] ?? "None set");?></span>
                    </span>

                </div>
            <?php
                }
            ?>

        </div>

        <?php
            }
        }
    ?>

<?php require_once "../includes/footer.php"; ?>