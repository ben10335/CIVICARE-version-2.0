<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    // Member 5's class is not listed in civicare_functions.php yet,
    // so this page loads it on its own.
    require_once "../classes/Announcements.php";

    $auth = new Auth($pdo);
    $auth->require_role(["system_admin", "secretary"]);

    $actor = $auth->user();

    // Announcements are barangay work: what the barangay tells the
    // residents. The System Administrator is refused here, so the page
    // cannot be reached by typing the address either.
    $policy = new RolePolicy($pdo);

    if(!$policy->can_manage_announcements($actor["role"])){
        $policy->block($actor["id"], "staff/announcements.php");
    }

    $announcements = new Announcements($pdo);
    $message = $_SESSION["announcement_notice"] ?? "";
    unset($_SESSION["announcement_notice"]);
    $message_type = $message === "" ? "error" : "success";

    $types = $announcements->types();
    $statuses = $announcements->statuses();
    $filter_status = $_GET["status"] ?? "";
    if(!in_array($filter_status, $statuses, true)){
        $filter_status = "";
    }
    $category = $_GET["category"] ?? "";
    if(!in_array($category, $types, true)){
        $category = "";
    }
    $sort = ($_GET["sort"] ?? "") === "oldest" ? "oldest" : "newest";
    $list_params = ["status" => $filter_status, "sort" => $sort, "category" => $category];
    $list_url = "announcements.php?" . http_build_query($list_params);

    $open_dialog = isset($_GET["add"]);
    $form_error = "";
    $editing_id = "";
    $title = "";
    $content = "";
    $announcement_type = "";

    if($_SERVER["REQUEST_METHOD"] === "GET" && isset($_GET["edit_data"])){
        header("Content-Type: application/json; charset=UTF-8");
        header("Cache-Control: no-store");

        try{
            $id = filter_var($_GET["edit_data"], FILTER_VALIDATE_INT);
            $row = $id ? ($announcements->show_announcement($id)[0] ?? null) : null;
            if($row === null){
                http_response_code(404);
                echo json_encode(["error" => "Announcement not found."]);
            }else{
                echo json_encode([
                    "id" => $row["id"],
                    "title" => $row["title"],
                    "content" => $row["content"],
                    "type" => $row["announcement_type"],
                ], JSON_INVALID_UTF8_SUBSTITUTE);
            }
        }catch(PDOException $e){
            error_log("Announcement editor error: " . $e->getMessage());
            http_response_code(503);
            echo json_encode(["error" => "The announcement could not be loaded."]);
        }
        exit();
    }

    if(isset($_POST["add"]) || isset($_POST["update"])){
        $auth->check_csrf();
        $open_dialog = true;
        $is_edit = isset($_POST["update"]);
        $editing_id = $is_edit ? filter_var($_POST["id"] ?? "", FILTER_VALIDATE_INT) : "";
        $title = trim($_POST["title"] ?? "");
        $content = trim($_POST["content"] ?? "");
        $announcement_type = trim($_POST["announcement_type"] ?? "");

        if($is_edit && !$editing_id){
            $form_error = "Announcement not found.";
        }elseif($title === "" || mb_strlen($title) > 150){
            $form_error = "Please type a title (up to 150 characters).";
        }elseif($content === ""){
            $form_error = "Please type the content of the announcement.";
        }elseif(!in_array($announcement_type, $types, true)){
            $form_error = "Please choose a type from the list.";
        }else{
            try{
                if($is_edit){
                    $existing = $announcements->show_announcement($editing_id)[0] ?? null;
                    if($existing === null){
                        throw new InvalidArgumentException("Announcement not found.");
                    }

                    $has_changes = $title !== trim($existing["title"])
                        || str_replace("\r\n", "\n", $content) !== str_replace("\r\n", "\n", trim($existing["content"]))
                        || $announcement_type !== $existing["announcement_type"];
                    if($has_changes){
                        $announcements->update_announcement($title, $content, $announcement_type, $actor["id"], $editing_id);
                        $_SESSION["announcement_notice"] = "Your changes to \"" . $title . "\" were saved.";
                    }
                }else{
                    $announcements->insert_announcement($title, $content, $announcement_type, "Published", date("Y-m-d H:i:s"), $actor["id"]);
                    $_SESSION["announcement_notice"] = "The announcement \"" . $title . "\" was published.";
                }

                header("Location: " . ($is_edit ? $list_url : "announcements.php"), true, 303);
                exit();
            }catch(InvalidArgumentException $e){
                $form_error = $e->getMessage();
            }catch(PDOException $e){
                error_log("Announcement save error: " . $e->getMessage());
                $form_error = "The announcement could not be saved. Please try again.";
            }
        }
    }elseif(isset($_POST["archive"]) || isset($_POST["delete"])){
        $auth->check_csrf();
        $id = filter_var($_POST["id"] ?? "", FILTER_VALIDATE_INT);
        $archive = isset($_POST["archive"]);

        try{
            $row = $id ? ($announcements->show_announcement($id)[0] ?? null) : null;
            if($row === null){
                $message = "Announcement not found.";
            }elseif($archive){
                $announcements->set_announcement_status("Archived", $actor["id"], $id);
                $_SESSION["announcement_notice"] = "The announcement was archived.";
            }elseif($announcements->delete_announcement($id)){
                $_SESSION["announcement_notice"] = "The announcement was deleted.";
            }else{
                $message = "Announcement not found.";
            }

            if(isset($_SESSION["announcement_notice"])){
                header("Location: " . $list_url, true, 303);
                exit();
            }
        }catch(PDOException $e){
            error_log("Announcement removal error: " . $e->getMessage());
            $message = "The announcement could not be updated. Please try again.";
        }
    }

    $rows = [];
    try{
        $rows = $announcements->show_announcements($filter_status, $sort, $category);

        if($_SERVER["REQUEST_METHOD"] === "GET" && isset($_GET["id"])){
            $id = filter_var($_GET["id"], FILTER_VALIDATE_INT);
            $row = $id ? ($announcements->show_announcement($id)[0] ?? null) : null;
            if($row === null){
                $message = "Announcement not found.";
            }else{
                $open_dialog = true;
                $editing_id = $row["id"];
                $title = $row["title"];
                $content = $row["content"];
                $announcement_type = $row["announcement_type"];
            }
        }
    }catch(PDOException $e){
        error_log("Announcement list error: " . $e->getMessage());
        $message = "The announcements could not be loaded.";
    }


    $page_title = "Announcements";
    require_once "../includes/header.php";
?>

        <dialog id="announcement-post-dialog" class="confirm-dialog announcement-dialog" aria-labelledby="announcement-post-title"<?php if($open_dialog){ echo " data-open-on-load"; } ?>>
            <header class="announcement-dialog-header">
                <h2 id="announcement-post-title"><?php echo $editing_id !== "" ? "Edit announcement" : "Post an announcement";?></h2>
                <button type="button" class="btn" id="cancel-announcement-post" aria-label="Close announcement form">
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                        <path d="m6 6 12 12M18 6 6 18"/>
                    </svg>
                </button>
            </header>
            <form method="POST" action="<?php echo m1h($list_url);?>">
                <?php echo $auth->csrf_field();?>
                <input type="hidden" name="id" value="<?php echo m1h((string)$editing_id);?>">
                <p id="announcement-form-error" class="alert alert-error" role="alert"<?php if($form_error === ""){ echo " hidden"; } ?>><?php echo m1h($form_error);?></p>

                <div class="form-group">
                    <label for="title">Title</label>
                    <input type="text" id="title" name="title" value="<?php echo m1h($title);?>" maxlength="150" required autofocus>
                </div>

                <div class="form-group announcement-content-field">
                    <label for="content">Content</label>
                    <div class="req-field">
                        <textarea id="content" name="content" rows="7" required><?php echo m1h($content);?></textarea>
                        <span class="req">*</span>
                    </div>
                </div>

                <div class="announcement-post-options">
                    <div class="form-group">
                        <label for="announcement_type">Type of announcement</label>
                        <div class="req-field has-icon">
                            <select id="announcement_type" name="announcement_type" required>
                                <option value="" disabled hidden <?php if(!in_array($announcement_type, $types, true)){ echo "selected"; } ?>>Choose a type</option>
                                <?php foreach($types as $type){ ?>
                                    <option value="<?php echo m1h($type);?>" <?php if($announcement_type === $type){ echo "selected"; } ?>>
                                        <?php echo m1h($type);?>
                                    </option>
                                <?php } ?>
                            </select>
                            <span class="req">*</span>
                        </div>
                    </div>

                </div>

                <div class="announcement-post-actions">
                    <button type="submit" name="<?php echo $editing_id !== "" ? "update" : "add";?>" class="btn btn-primary btn-block">
                        <?php echo $editing_id !== "" ? "Save changes" : "Post announcement";?>
                    </button>
                </div>
            </form>
        </dialog>
        <div class="page-intro with-action">
            <div>
                <h1>Announcements</h1>
            </div>
            <button type="button" id="open-announcement-post" class="btn btn-primary" aria-haspopup="dialog">Post an announcement</button>
        </div>

        <nav class="ann-status-filters" aria-label="Filter announcements by status">
            <?php foreach(array_merge([""], $statuses) as $one_status){ ?>
                <a href="announcements.php?<?php echo m1h(http_build_query(array_replace($list_params, ["status" => $one_status])));?>"
                   class="btn btn-small<?php if($filter_status === $one_status){ echo " btn-primary"; } ?>"
                   <?php if($filter_status === $one_status){ echo 'aria-current="page"'; } ?>>
                    <?php echo $one_status === "" ? "All announcements" : m1h($one_status);?>
                </a>
            <?php } ?>
        </nav>

        <div class="ann-sort">
            <form method="get" class="record-category-filter">
                <input type="hidden" name="status" value="<?php echo m1h($filter_status);?>">
                <input type="hidden" name="sort" value="<?php echo $sort;?>">
                <label for="announcement-category-filter">Category</label>
                <select id="announcement-category-filter" name="category" onchange="this.form.submit()">
                    <option value="">All categories</option>
                    <?php foreach($types as $type){ ?>
                        <option value="<?php echo m1h($type);?>" <?php if($category === $type){ echo "selected"; } ?>>
                            <?php echo m1h($type);?>
                        </option>
                    <?php } ?>
                </select>
                <noscript><button class="btn btn-small">Apply</button></noscript>
            </form>
            <?php $sort_label = $sort === "oldest" ? "Sort newest to oldest" : "Sort oldest to newest"; ?>
            <span><?php echo $sort === "oldest" ? "Oldest to newest" : "Newest to oldest";?></span>
            <a class="btn btn-small"
               href="announcements.php?<?php echo m1h(http_build_query(array_replace($list_params, ["sort" => $sort === "oldest" ? "newest" : "oldest"])));?>"
               aria-label="<?php echo $sort_label;?>" title="<?php echo $sort_label;?>">
                <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M4 6h9M4 12h7M4 18h5"/>
                    <path d="<?php echo $sort === "oldest" ? "M18 18V6m-3 3 3-3 3 3" : "M18 6v12m-3-3 3 3 3-3";?>"/>
                </svg>
            </a>
        </div>

        <?php
            if(count($rows) === 0){
        ?>
            <section class="card">
                <p class="muted"><?php echo $filter_status !== "" || $category !== "" ? "No announcements match these filters." : "There are no announcements here yet.";?></p>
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
                    $display_status = $is_scheduled ? "Scheduled" : ($row["status"] === "Draft" ? "Unpublished" : $row["status"]);

            ?>

                <div class="ann-row">

                    <div class="ann-row-main">

                        <div class="ann-row-top">
                            <span class="ann-row-title"><?php echo m1h($row["title"]);?></span>

                            <span class="sr-only"><?php echo m1h($display_status);?></span>
                        </div>

                        <p class="ann-row-meta">
                            <?php echo m1h($row["announcement_type"]);?>
                            &middot;
                            <?php
                                if($row["publish_at"] === null){
                                    echo "No publish date yet";
                                }else{
                                    echo m1h(date("m/d/Y g:i A", strtotime($row["publish_at"])));
                                }
                            ?>
                            &middot;
                            <?php echo m1h($row["created_by_name"]);?>
                        </p>

                    </div>

                    <div class="ann-row-actions">

                        <a href="<?php echo m1h($list_url);?>&amp;id=<?php echo m1h($row["id"]);?>"
                           class="btn btn-icon-sm" title="Edit" aria-label="Edit" aria-haspopup="dialog" data-edit-announcement="<?php echo m1h($row["id"]);?>">
                            <!-- Pencil -->
                            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M14 5l4 4"/>
                            </svg>
                        </a>

                        <form method="POST" action="<?php echo m1h($list_url);?>">
                            <?php echo $auth->csrf_field();?>
                            <input type="hidden" name="id" value="<?php echo m1h($row["id"]);?>">

                            <?php
                                if($row["status"] !== "Archived"){
                            ?>
                                <button name="archive" class="btn btn-icon-sm" title="Archive" aria-label="Archive"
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
                            <button name="delete" class="btn btn-icon-sm btn-danger" title="Delete" aria-label="Delete"
                                    data-confirm="Delete this announcement?"
                                    data-confirm-note="This permanently removes the announcement."
                                    data-confirm-yes="Yes, delete">
                                <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                                    <path d="M4 7h16m-10 0V4h4v3M6 7l1 13h10l1-13m-8 4v5m4-5v5"/>
                                </svg>
                            </button>
                        </form>

                    </div>

                </div>

            <?php
                }
            ?>

        </div>

        <?php
            }
    ?>

    <script>
        (() => {
            const dialog = document.getElementById("announcement-post-dialog");
            if(typeof dialog.showModal !== "function"){
                return;
            }

            const form = dialog.querySelector("form");
            const heading = document.getElementById("announcement-post-title");
            const submit = form.querySelector("button[type=submit]");
            const error = document.getElementById("announcement-form-error");

            function openComposer(announcement){
                const editing = announcement !== null;
                heading.textContent = editing ? "Edit announcement" : "Post an announcement";
                submit.name = editing ? "update" : "add";
                submit.textContent = editing ? "Save changes" : "Post announcement";
                form.elements.namedItem("id").value = editing ? announcement.id : "";
                form.elements.namedItem("title").value = editing ? announcement.title : "";
                form.elements.namedItem("content").value = editing ? announcement.content : "";
                form.elements.namedItem("announcement_type").value = editing ? announcement.type : "";
                error.hidden = true;
                dialog.showModal();
            }

            document.getElementById("open-announcement-post").addEventListener("click", () => openComposer(null));
            document.getElementById("cancel-announcement-post").addEventListener("click", () => dialog.close());

            let loading = false;
            document.querySelector(".ann-rows")?.addEventListener("click", async (event) => {
                const link = event.target.closest("[data-edit-announcement]");
                if(!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey){
                    return;
                }
                event.preventDefault();
                if(loading){
                    return;
                }

                loading = true;
                try{
                    const url = new URL(link.href);
                    url.searchParams.delete("id");
                    url.searchParams.set("edit_data", link.dataset.editAnnouncement);
                    const response = await fetch(url);
                    if(!response.ok){
                        throw new Error("Announcement could not be loaded.");
                    }
                    openComposer(await response.json());
                }catch(error){
                    window.location.assign(link.href);
                }finally{
                    loading = false;
                }
            });

            if(dialog.hasAttribute("data-open-on-load")){
                dialog.showModal();
            }
        })();
    </script>

<?php require_once "../includes/footer.php"; ?>
