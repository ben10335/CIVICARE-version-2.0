<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    // Member 5's class is not listed in civicare_functions.php yet,
    // so this page loads it on its own.
    require_once "../classes/Announcements.php";

    $auth = new Auth($pdo);
    $auth->require_role(["system_admin", "lgu_admin"]);

    $actor = $auth->user();

    // Announcements are barangay work: what the barangay tells the
    // residents. The System Administrator is refused here, so the page
    // cannot be reached by typing the address either.
    $policy = new RolePolicy($pdo);

    if(!$policy->can_manage_announcements($actor["role"])){
        $policy->block($actor["id"], "staff/announcements.php");
    }

    $announcements = new Announcements($pdo);
    $message = "";
    $message_type = "error";

    // The page shows one thing at a time: the list, the "add" form
    // (?add=1 in the address), or the "edit" form (?id=... in the address).
    $show_add = isset($_GET["add"]);
    $edit_id = $_GET["id"] ?? "";

    // Empty values so the add form can print them before the first submit.
    $title = "";
    $content = "";
    $announcement_type = "";
    $status = "Draft";
    $publish_at = "";

    $types = $announcements->types();
    $statuses = $announcements->statuses();

    // ---------------------------------------------------------------
    // Checks used by both the add form and the edit form.
    // Returns an error message, or "" when everything is in order.
    // ---------------------------------------------------------------
    function m5_check_announcement($title, $content, $type, $status, $publish_at, $types, $statuses){

        if($title === "" || mb_strlen($title) > 150){
            return "Please type a title (up to 150 characters).";
        }

        if($content === ""){
            return "Please type the content of the announcement.";
        }

        if(!in_array($type, $types, true)){
            return "Please choose a type from the list.";
        }

        if(!in_array($status, $statuses, true)){
            return "Please choose a status from the list.";
        }

        if($publish_at !== "" && strtotime($publish_at) === false){
            return "Please give a valid publish date and time.";
        }

        // A published announcement with no date would never appear.
        if($status === "Published" && $publish_at === ""){
            return "A published announcement needs a publish date and time.";
        }

        return "";
    }

    // Turn the datetime-local value into what MySQL stores, or NULL.
    function m5_publish_value($publish_at){

        if($publish_at === ""){
            return null;
        }

        return date("Y-m-d H:i:s", strtotime($publish_at));
    }

    // Add a new announcement
    if(isset($_POST["add"])){
        $auth->check_csrf();

        $title             = trim($_POST["title"] ?? "");
        $content           = trim($_POST["content"] ?? "");
        $announcement_type = trim($_POST["announcement_type"] ?? "");
        $status            = trim($_POST["status"] ?? "Draft");
        $publish_at        = trim($_POST["publish_at"] ?? "");

        $message = m5_check_announcement($title, $content, $announcement_type, $status, $publish_at, $types, $statuses);

        if($message === ""){
            try{
                $announcements->insert_announcement(
                    $title,
                    $content,
                    $announcement_type,
                    $status,
                    m5_publish_value($publish_at),
                    $actor["id"]
                );

                $message = "The announcement \"" . $title . "\" was saved.";
                $message_type = "success";

                // Go back to the list and clear the form.
                $show_add = false;
                $title = "";
                $content = "";
                $announcement_type = "";
                $status = "Draft";
                $publish_at = "";
            }catch(PDOException $e){
                error_log("Announcement add error: " . $e->getMessage());
                $message = "The announcement could not be saved. Please try again.";
            }
        }
    }

    // Update an existing announcement
    if(isset($_POST["update"])){
        $auth->check_csrf();

        $id                    = $_POST["id"] ?? "";
        $new_title             = trim($_POST["title"] ?? "");
        $new_content           = trim($_POST["content"] ?? "");
        $new_announcement_type = trim($_POST["announcement_type"] ?? "");
        $new_status            = trim($_POST["status"] ?? "Draft");
        $new_publish_at        = trim($_POST["publish_at"] ?? "");

        if(!filter_var($id, FILTER_VALIDATE_INT)){
            $message = "Announcement not found.";
        }else{
            $message = m5_check_announcement($new_title, $new_content, $new_announcement_type, $new_status, $new_publish_at, $types, $statuses);

            if($message === ""){
                try{
                    $rows = $announcements->show_announcement($id);

                    if(count($rows) === 0){
                        $message = "Announcement not found.";
                    }else{
                        $announcements->update_announcement(
                            $new_title,
                            $new_content,
                            $new_announcement_type,
                            $new_status,
                            m5_publish_value($new_publish_at),
                            $actor["id"],
                            $id
                        );

                        $message = "Your changes to \"" . $new_title . "\" were saved.";
                        $message_type = "success";

                        // Go back to the list.
                        $edit_id = "";
                    }
                }catch(PDOException $e){
                    error_log("Announcement update error: " . $e->getMessage());
                    $message = "The announcement could not be saved. Please try again.";
                }
            }
        }
    }

    // Archive an announcement, or put an archived one back as a draft
    if(isset($_POST["toggle"])){
        $auth->check_csrf();

        $id = $_POST["id"] ?? "";

        if(!filter_var($id, FILTER_VALIDATE_INT)){
            $message = "Announcement not found.";
        }else{
            try{
                $rows = $announcements->show_announcement($id);

                if(count($rows) === 0){
                    $message = "Announcement not found.";
                }else{
                    // Archiving never deletes the row, so the record of
                    // who posted it is kept.
                    if($rows[0]["status"] === "Archived"){
                        $announcements->set_announcement_status("Draft", $actor["id"], $id);
                        $message = "\"" . $rows[0]["title"] . "\" was moved back to drafts.";
                    }else{
                        $announcements->set_announcement_status("Archived", $actor["id"], $id);
                        $message = "\"" . $rows[0]["title"] . "\" is now archived.";
                    }

                    $message_type = "success";
                }
            }catch(PDOException $e){
                error_log("Announcement status error: " . $e->getMessage());
                $message = "The announcement could not be saved. Please try again.";
            }
        }
    }

    $rows = [];
    $selected = [];
    $counts = ["Draft" => 0, "Published" => 0, "Archived" => 0];

    // Filter the list by status (?status= in the address).
    $filter_status = $_GET["status"] ?? "";

    if(!in_array($filter_status, $statuses, true)){
        $filter_status = "";
    }

    try{
        $rows = $announcements->show_announcements($filter_status);
        $counts = $announcements->count_by_status();

        // An announcement was chosen for editing (?id= in the address).
        if($edit_id !== ""){
            if(filter_var($edit_id, FILTER_VALIDATE_INT)){
                $selected = $announcements->show_announcement($edit_id);
            }

            if(count($selected) === 0 && $message === ""){
                $message = "Announcement not found.";
            }
        }
    }catch(PDOException $e){
        error_log("Announcement list error: " . $e->getMessage());
        $message = "The announcements could not be loaded.";
    }

    $page_title = "Announcements";
    require_once "../includes/header.php";
?>

    <?php
        if($show_add){
    ?>
        <a class="back-link" href="announcements.php">&larr; Back to Announcements</a>

        <div class="page-intro">
            <p class="eyebrow">Manage records</p>
            <h1>Post an announcement</h1>
        </div>

        <section class="card wide-form">
            <form method="POST">
                <?php echo $auth->csrf_field();?>

                <div class="form-group">
                    <label for="title">1. Title</label>
                    <input type="text" id="title" name="title" value="<?php echo m1h($title);?>" maxlength="150" required>
                    <span class="form-hint">Example: Water interruption on Purok 3, November 25</span>
                </div>

                <div class="form-group">
                    <label for="announcement_type">2. Type of announcement</label>
                    <div class="req-field has-icon">
                        <select id="announcement_type" name="announcement_type" required>
                        <span class="req">*</span>
                    </div>
                        <option value="">Choose a type</option>
                        <?php
                            foreach($types as $type){
                        ?>
                            <option value="<?php echo m1h($type);?>" <?php if($announcement_type === $type){ echo "selected"; } ?>>
                                <?php echo m1h($type);?>
                            </option>
                        <?php
                            }
                        ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="content">3. Content</label>
                    <div class="req-field">
                        <textarea id="content" name="content" rows="10" required>
                        <span class="req">*</span>
                    </div><?php echo m1h($content);?></textarea>
                    <span class="form-hint">Write it plainly. Line breaks are kept.</span>
                </div>

                <div class="form-group">
                    <label for="status">4. Status</label>
                    <div class="req-field has-icon">
                        <select id="status" name="status" required>
                        <span class="req">*</span>
                    </div>
                        <?php
                            foreach($statuses as $one_status){
                        ?>
                            <option value="<?php echo m1h($one_status);?>" <?php if($status === $one_status){ echo "selected"; } ?>>
                                <?php echo m1h($one_status);?>
                            </option>
                        <?php
                            }
                        ?>
                    </select>
                    <span class="form-hint">Keep it as a Draft until it is ready.</span>
                </div>

                <div class="form-group">
                    <label for="publish_at">5. Publish date and time <span class="optional">Required when published</span></label>
                    <input type="datetime-local" id="publish_at" name="publish_at" value="<?php echo m1h($publish_at);?>">
                    <span class="form-hint">Set a future time to let it appear on its own.</span>
                </div>

                <div class="button-row">
                    <button name="add" class="btn btn-primary"
                            data-confirm="Save this announcement?"
                            data-confirm-note="Residents see it once the status is Published and the publish time has passed."
                            data-confirm-yes="Yes, save">Save announcement</button>
                    <a href="announcements.php" class="btn">Cancel</a>
                </div>
            </form>
        </section>
    <?php
        }

        foreach($selected as $row){

            // The database keeps "2026-11-25 09:00:00"; the date field
            // needs "2026-11-25T09:00".
            $edit_publish_at = "";

            if($row["publish_at"] !== null){
                $edit_publish_at = date("Y-m-d\TH:i", strtotime($row["publish_at"]));
            }
    ?>
        <a class="back-link" href="announcements.php">&larr; Back to Announcements</a>

        <div class="page-intro">
            <p class="eyebrow">Manage records</p>
            <h1>Edit announcement</h1>
        </div>

        <section class="card wide-form">
            <form method="POST">
                <?php echo $auth->csrf_field();?>
                <input type="hidden" name="id" value="<?php echo m1h($row["id"]);?>">

                <div class="form-group">
                    <label for="title">1. Title</label>
                    <input type="text" id="title" name="title" value="<?php echo m1h($row["title"]);?>" maxlength="150" required>
                </div>

                <div class="form-group">
                    <label for="announcement_type">2. Type of announcement</label>
                    <div class="req-field has-icon">
                        <select id="announcement_type" name="announcement_type" required>
                        <span class="req">*</span>
                    </div>
                        <?php
                            foreach($types as $type){
                        ?>
                            <option value="<?php echo m1h($type);?>" <?php if($row["announcement_type"] === $type){ echo "selected"; } ?>>
                                <?php echo m1h($type);?>
                            </option>
                        <?php
                            }
                        ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="content">3. Content</label>
                    <div class="req-field">
                        <textarea id="content" name="content" rows="10" required>
                        <span class="req">*</span>
                    </div><?php echo m1h($row["content"]);?></textarea>
                </div>

                <div class="form-group">
                    <label for="status">4. Status</label>
                    <div class="req-field has-icon">
                        <select id="status" name="status" required>
                        <span class="req">*</span>
                    </div>
                        <?php
                            foreach($statuses as $one_status){
                        ?>
                            <option value="<?php echo m1h($one_status);?>" <?php if($row["status"] === $one_status){ echo "selected"; } ?>>
                                <?php echo m1h($one_status);?>
                            </option>
                        <?php
                            }
                        ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="publish_at">5. Publish date and time <span class="optional">Required when published</span></label>
                    <input type="datetime-local" id="publish_at" name="publish_at" value="<?php echo m1h($edit_publish_at);?>">
                </div>

                <div class="button-row">
                    <button name="update" class="btn btn-primary"
                            data-confirm="Save these changes?"
                            data-confirm-yes="Yes, save">Save changes</button>
                    <a href="announcements.php" class="btn">Cancel</a>
                </div>
            </form>
        </section>
    <?php
        }

        // The list is shown only when no form is open.
        if(!$show_add && count($selected) === 0){
    ?>
        <a class="back-link" href="<?php echo BASE_URL;?>staff/dashboard.php">&larr; Back to Home</a>

        <div class="page-intro">
            <p class="eyebrow">Manage records</p>
            <h1>Announcements</h1>
            <p>
                <?php echo m1h($counts["Published"]);?> published,
                <?php echo m1h($counts["Draft"]);?> draft,
                <?php echo m1h($counts["Archived"]);?> archived.
            </p>
        </div>

        <!-- The filter and the way to post sit on the same row -->
        <section class="card">
            <div class="filter-grid">

                <form method="GET" class="form-group wide">
                    <label for="status_filter">Show</label>
                    <select id="status_filter" name="status" onchange="this.form.submit()">
                        <option value="">All announcements</option>
                        <?php
                            foreach($statuses as $one_status){
                        ?>
                            <option value="<?php echo m1h($one_status);?>" <?php if($filter_status === $one_status){ echo "selected"; } ?>>
                                <?php echo m1h($one_status);?>
                            </option>
                        <?php
                            }
                        ?>
                    </select>
                </form>

                <div class="filter-buttons">
                    <a href="announcements.php?add=1" class="btn btn-primary">Post an announcement</a>
                </div>

            </div>
        </section>

        <?php
            if(count($rows) === 0){
        ?>
            <section class="card">
                <p class="muted">There are no announcements here yet. Add the first one with the "Post an announcement" button.</p>
            </section>
        <?php
            }else{
        ?>

        <div class="ann-rows">

            <?php
                foreach($rows as $row){

                    // A published announcement with a future date is
                    // written down but not yet public.
                    $is_scheduled = $row["status"] === "Published"
                        && $row["publish_at"] !== null
                        && strtotime($row["publish_at"]) > time();

                    // "Service Advisory" becomes "service-advisory",
                    // which gives the row its light background.
                    $type_class = strtolower(str_replace(" ", "-", $row["announcement_type"]));
            ?>

                <div class="ann-row <?php echo m1h($type_class);?>">

                    <div class="ann-row-main">

                        <div class="ann-row-top">
                            <span class="ann-row-title"><?php echo m1h($row["title"]);?></span>

                            <?php
                                if($row["status"] === "Published"){
                            ?>
                                <span class="status active">Published</span>
                            <?php
                                }elseif($row["status"] === "Draft"){
                            ?>
                                <span class="status">Draft</span>
                            <?php
                                }else{
                            ?>
                                <span class="status inactive">Archived</span>
                            <?php
                                }

                                if($is_scheduled){
                            ?>
                                <span class="mark waiting">Scheduled</span>
                            <?php
                                }
                            ?>
                        </div>

                        <p class="ann-row-meta">
                            <?php echo m1h($row["announcement_type"]);?>
                            &middot;
                            <?php
                                if($row["publish_at"] === null){
                                    echo "No publish date yet";
                                }else{
                                    echo m1h(date("M d, Y g:i A", strtotime($row["publish_at"])));
                                }
                            ?>
                            &middot;
                            <?php echo m1h($row["created_by_name"]);?>
                        </p>

                    </div>

                    <div class="ann-row-actions">

                        <a href="announcements.php?id=<?php echo m1h($row["id"]);?>" class="btn btn-icon-sm" title="Edit" aria-label="Edit">
                            <!-- Pencil -->
                            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M14 5l4 4"/>
                            </svg>
                        </a>

                        <form method="POST" action="announcements.php">
                            <?php echo $auth->csrf_field();?>
                            <input type="hidden" name="id" value="<?php echo m1h($row["id"]);?>">

                            <?php
                                if($row["status"] === "Archived"){
                            ?>
                                <button name="toggle" class="btn btn-icon-sm" title="Move back to drafts" aria-label="Move back to drafts"
                                        data-confirm="Move this back to drafts?"
                                        data-confirm-note="Residents will no longer see it.">
                                    <!-- Arrow out of a box -->
                                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                                        <path d="M3 8h18v12H3z"/><path d="M12 16V5M8 9l4-4 4 4"/>
                                    </svg>
                                </button>
                            <?php
                                }else{
                            ?>
                                <button name="toggle" class="btn btn-icon-sm btn-danger" title="Archive" aria-label="Archive"
                                        data-confirm="Archive this announcement?"
                                        data-confirm-note="It is kept, but residents will no longer see it."
                                        data-confirm-yes="Yes, archive">
                                    <!-- Arrow into a box -->
                                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                                        <path d="M3 4h18v4H3z"/><path d="M5 8v12h14V8"/><path d="M10 12h4"/>
                                    </svg>
                                </button>
                            <?php
                                }
                            ?>
                        </form>

                    </div>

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