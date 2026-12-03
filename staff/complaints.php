<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_role(Auth::STAFF_ROLES);

    $complaints = new Complaints($pdo);
    $message = "";
    $message_type = "error";

    $user = $auth->user();

    // Complaint records carry the resident's words, their purok, and
    // their photos. The System Administrator does not need them to keep
    // the system running, so the page is refused here and not merely
    // hidden from the menu.
    $policy = new RolePolicy($pdo);

    if(!$policy->can_view_complaint_records($user["role"])){
        $policy->block($user["id"], "staff/complaints.php");
    }

    if(isset($_GET["msg"]) && $_GET["msg"] === "not_found"){
        $message = "Complaint not found, or you are not allowed to open it.";
    }

    // Sent back here after a complaint was saved.
    if(isset($_GET["msg"]) && $_GET["msg"] === "saved"){
        $message = "The complaint was updated.";
        $message_type = "success";
    }

    if(isset($_GET["msg"]) && $_GET["msg"] === "forwarded"){
        $message = "The complaint was passed up to the Punong Barangay. It stays on your list.";
        $message_type = "success";
    }

    if(isset($_GET["msg"]) && $_GET["msg"] === "withdrawn"){
        $message = "The complaint was taken back off the Punong Barangay's desk.";
        $message_type = "success";
    }

    $statuses = ["Pending", "Resolved"];

    // Statuses where the complaint is finished.
    $closed_statuses = ["Resolved", "Rejected"];

    // Only these two roles assign complaints, so only they have a
    // "needs action" list. The text tells the user what to do.
    $has_committee_queue = $user["role"] === "secretary";

    // The Punong Barangay has a queue too, but it is a queue of things
    // to sign off rather than things to assign, so it carries its own
    // label.
    $has_signature_queue = $user["role"] === "kapitan";
    $todo_label = "Assign a committee";

    $todo_button = "";
    $intro = "These are the complaints assigned to you.";

    if($user["role"] === "secretary"){
        $todo_button = "Assign committee";
        $intro = "Your task: give each new complaint a committee and a priority level.";
    }elseif($user["role"] === "kapitan"){
        $todo_label = "Waiting for my signature";
        $todo_button = "Review and sign off";
        $intro = "Your task: go through the complaints the Secretary passed up and the ones the committee has finished, then close the ones that are done.";
    }elseif($user["role"] === "dept_head"){
        $todo_button = "Update stage";
        $intro = "Your task: handle each complaint sent to your committee and record its stage.";
    }elseif($user["role"] === "system_admin"){
        $intro = "You can view all complaints. Assigning is done by the Barangay Secretary.";
    }

    // Filter by queue or status from the address.
    $show = trim($_GET["show"] ?? "");

    if($show === ""){
        if($has_committee_queue || $has_signature_queue){
            $show = "todo";
        }else{
            $show = "all";
        }
    }

    if($show === "todo" && !$has_committee_queue){
        $show = "all";
    }

    if($show !== "todo" && $show !== "all" && $show !== "overdue" && !in_array($show, $statuses, true)){
        $show = "all";
    }

    $all_rows = [];

    try{
        // Each role gets a different list from the database.
        if($user["role"] === "system_admin" || $user["role"] === "secretary"){
            $all_rows = $complaints->show_complaints();
        }elseif($user["role"] === "kapitan"){
            $all_rows = $complaints->show_kapitan_complaints();
        }elseif($user["role"] === "dept_head"){
            $all_rows = $complaints->show_department_complaints($user["department_id"]);
        }
    }catch(PDOException $e){
        error_log("Complaint list error: " . $e->getMessage());
        $message = "Unable to load complaints.";
    }

    $categories = array_values(array_unique(array_column($all_rows, "category_name")));
    natcasesort($categories);
    $selected_category = $_GET["category"] ?? "";
    if(!in_array($selected_category, $categories, true)){
        $selected_category = "";
    }
    if($selected_category !== ""){
        $all_rows = array_filter($all_rows, static fn($row) => $row["category_name"] === $selected_category);
    }
    $category_query = $selected_category === "" ? "" : "&amp;category=" . rawurlencode($selected_category);

    $now = date("Y-m-d H:i:s");

    // How many complaints sit at each stage, so the list on the filter
    // says what is behind every choice before it is made.
    $status_counts = [];

    foreach($statuses as $one_status){
        $status_counts[$one_status] = 0;
    }

    // Find the complaints that wait for this user's action, and the
    // complaints that are past their deadline and still open.
    $todo_ids = [];
    $overdue_ids = [];
    $rows = [];

    foreach($all_rows as $row){
        $is_open = !in_array($row["status"], $closed_statuses, true);
        $needs_assignment = $is_open && $has_committee_queue && $row["department_id"] === null;
        $is_overdue = $is_open && $row["deadline_at"] !== null && $row["deadline_at"] < $now;

        // Everything still open on the Punong Barangay's list is
        // waiting for a signature: that list is already narrowed down
        // to forwarded complaints and finished work, so nothing more
        // needs testing here.
        if($needs_assignment || ($is_open && in_array($user["role"], ["dept_head", "kapitan"]))){
            $todo_ids[] = $row["id"];
        }
        if($is_overdue){
            $overdue_ids[] = $row["id"];
        }

        $filter_status = $is_overdue ? "overdue" : $row["status"];
        if($filter_status === "Pending" && $row["department_id"] === null){
            $filter_status = "";
        }
        if(isset($status_counts[$filter_status])){
            $status_counts[$filter_status]++;
        }
        if($show === "all" || ($show === "todo" && $needs_assignment) || $show === $filter_status){
            $rows[] = $row;
        }
    }

    $sort = ($_GET["sort"] ?? "") === "oldest" ? "oldest" : "newest";
    $direction = $sort === "oldest" ? 1 : -1;
    usort($rows, static function($first, $second) use ($direction){
        $date_order = strcmp($first["created_at"], $second["created_at"]);
        return $direction * ($date_order ?: ($first["id"] <=> $second["id"]));
    });

    $photo_ids = [];
    $photos_unavailable = false;
    try{
        $photo_ids = $complaints->list_photo_ids_by_stage(array_column($rows, "id"));
    }catch(PDOException $e){
        error_log("Complaint evidence list error: " . $e->getMessage());
        $photos_unavailable = true;
    }

    $page_title = "Complaints";
    require_once "../includes/header.php";
?>


    <div class="page-intro">
        <h1>Complaints</h1>
    </div>

    <?php
        $filters = ["all" => ["All complaints", count($all_rows)]];
        if($has_committee_queue || $has_signature_queue){
            $filters["todo"] = [$todo_label, count($todo_ids)];
        }
        $filters["overdue"] = ["Overdue", count($overdue_ids)];
        foreach($statuses as $status){
            $filters[$status] = [$status, $status_counts[$status]];
        }
    ?>
    <nav class="cmp-filters" aria-label="Filter complaints">
        <?php foreach($filters as $value => [$label, $count]){ ?>
            <a href="?show=<?php echo rawurlencode($value);?>&amp;sort=<?php echo $sort . $category_query;?>"
               class="btn btn-small cmp-filter-<?php echo htmlspecialchars(strtolower($value));?>"
               <?php if($show === $value){ echo 'aria-current="page"'; } ?>>
                <?php echo htmlspecialchars($label);?> (<?php echo $count;?>)
            </a>
        <?php } ?>
    </nav>

    <div class="cmp-sort-bar">
        <form method="get" class="record-category-filter">
            <input type="hidden" name="show" value="<?php echo htmlspecialchars($show);?>">
            <input type="hidden" name="sort" value="<?php echo $sort;?>">
            <label for="complaint-category-filter">Category</label>
            <select id="complaint-category-filter" name="category" onchange="this.form.submit()">
                <option value="">All categories</option>
                <?php foreach($categories as $category){ ?>
                    <option value="<?php echo htmlspecialchars($category);?>" <?php if($selected_category === $category){ echo "selected"; } ?>>
                        <?php echo htmlspecialchars($category);?>
                    </option>
                <?php } ?>
            </select>
            <noscript><button class="btn btn-small">Apply</button></noscript>
        </form>
        <span><?php echo $sort === "oldest" ? "Oldest to newest" : "Newest to oldest";?></span>
        <a class="btn btn-small cmp-sort"
           href="?show=<?php echo rawurlencode($show);?>&amp;sort=<?php echo ($sort === "oldest" ? "newest" : "oldest") . $category_query;?>"
           aria-label="Sort <?php echo $sort === "oldest" ? "newest to oldest" : "oldest to newest";?>"
           title="Sort <?php echo $sort === "oldest" ? "newest to oldest" : "oldest to newest";?>">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M4 6h9M4 12h7M4 18h5"/>
                <path d="<?php echo $sort === "oldest" ? "M18 18V6m-3 3 3-3 3 3" : "M18 6v12m-3-3 3 3 3-3";?>"/>
            </svg>
        </a>
    </div>

    <?php
        if(count($rows) === 0){
            if($show === "todo"){
    ?>
        <div class="alert alert-success">Nothing needs your action right now.</div>
    <?php
            }else{
    ?>
        <section class="card">
            <p class="muted">No complaints found.</p>
        </section>
    <?php
            }
        }
    ?>

    <div class="cmp-list">
        <?php
            foreach($rows as $row){
                $needs_action = in_array($row["id"], $todo_ids);
                $is_overdue = in_array($row["id"], $overdue_ids);
                $complaint_photos = $photo_ids[$row["id"]] ?? [];
                $can_assign_committee = $user["role"] === "secretary" && !in_array($row["status"], $closed_statuses);
                $is_reassignment = $can_assign_committee && $row["department_id"] !== null;
                $action_label = $is_reassignment
                    ? "Change committee"
                    : $todo_button;

                // Used for the colour of the status label, example: "under-investigation".
                $status_class = str_replace(" ", "-", strtolower($row["status"]));

                $status_text = $row["status"];

                if($row["status"] === "Rejected"){
                    $status_text = "Rejected / Invalid";
                }
        ?>
            <article class="cmp-row<?php
                if($is_overdue){
                    echo " cmp-row-overdue";
                }elseif($row["status"] === "Resolved"){
                    echo " cmp-row-resolved";
                }elseif($row["status"] === "Pending" && $row["department_id"] !== null){
                    echo " cmp-row-pending";
                }
            ?>">

                <div class="cmp-summary<?php if($is_overdue){ echo " cmp-summary-overdue"; } ?>">

                    <h2 class="cmp-title">
                        <a href="view_complaint.php?id=<?php echo htmlspecialchars($row["id"]);?>"><?php echo htmlspecialchars($row["subject"]);?></a>
                    </h2>

                    <span class="cmp-badges">
                        <?php if($row["status"] !== "Pending"){ ?>
                            <span class="status <?php echo htmlspecialchars($status_class);?>"><?php echo htmlspecialchars($status_text);?></span>
                        <?php } ?>

                        <?php
                            if($is_overdue){
                        ?>
                            <span class="sr-only">Overdue</span>
                        <?php
                            }
                        ?>
                        <?php if($needs_action || $can_assign_committee){ ?>
                            <a href="view_complaint.php?id=<?php echo htmlspecialchars($row["id"]);?>"
                               class="btn btn-small<?php echo $is_reassignment ? " cmp-change-committee" : " btn-primary";?>"
                               <?php if($can_assign_committee){ echo 'data-assign-committee aria-haspopup="dialog"'; } ?>>
                                <?php echo htmlspecialchars($action_label);?>
                            </a>
                        <?php } ?>

                        <!-- Always a plain link, never caught by the
                             dialog script. This is the only way to the
                             full complaint page, and everything that
                             lives there - the forwarding, the before and
                             after photos, the whole history - is
                             unreachable without it. -->
                        <a href="view_complaint.php?id=<?php echo htmlspecialchars($row["id"]);?>"
                           class="btn btn-small">Open</a>
                    </span>

                    <!-- Second line, left: where it came from -->
                    <span class="cmp-meta">
                        <?php echo htmlspecialchars($row["reference_no"]);?>
                        &middot;
                        <?php echo htmlspecialchars($row["category_name"]);?>
                        &middot;
                        Submitted <?php echo htmlspecialchars(date("m/d/Y", strtotime($row["created_at"])));?>
                    </span>

                </div>

                <div class="cmp-details">
                    <p class="cmp-said"><?php echo htmlspecialchars($row["description"]);?></p>

                    <div class="cmp-field">
                        <small>Where it is</small>
                        <b>
                            <?php
                                $place = [];
                                if(($row["street"] ?? "") !== ""){
                                    $place[] = $row["street"];
                                }
                                $place[] = "Purok " . $row["purok"];
                                if(($row["landmark"] ?? "") !== ""){
                                    $place[] = "near " . $row["landmark"];
                                }
                                echo htmlspecialchars(implode(", ", $place));
                            ?>
                        </b>
                    </div>

                    <div class="cmp-field">
                        <small>Committee</small>
                        <b><?php echo htmlspecialchars($row["department_name"] ?? "Not assigned yet");?></b>
                    </div>

                    <div class="cmp-field">
                        <small>Priority</small>
                        <b><?php echo $row["deadline_at"] === null ? "Not set" : htmlspecialchars($row["priority"]);?></b>
                    </div>

                    <div class="cmp-field">
                        <small>Deadline</small>
                        <b><?php echo $row["deadline_at"] === null ? "Not set" : htmlspecialchars(date("m/d/Y", strtotime($row["deadline_at"])));?></b>
                    </div>

                    <?php
                        // Shown only once a complaint has been passed up.
                        // One that never was has nothing to say here, so
                        // the field is left out rather than printed empty.
                        if(($row["forwarded_at"] ?? null) !== null){
                    ?>
                        <div class="cmp-field">
                            <small>Punong Barangay</small>
                            <b><?php echo htmlspecialchars(date("m/d/Y", strtotime($row["forwarded_at"])));?></b>
                        </div>
                    <?php
                        }
                    ?>

                </div>

                <div class="cmp-evidence">
                    <h3>Photo evidence</h3>
                    <?php if($photos_unavailable){ ?>
                        <p class="muted">Photos are unavailable.</p>
                    <?php }elseif(empty($complaint_photos["Report"])){ ?>
                        <p class="muted">No photos uploaded.</p>
                    <?php }else{ ?>
                        <div class="photo-list">
                            <?php foreach($complaint_photos["Report"] as $index => $photo_id){ ?>
                                <?php $photo_url = BASE_URL . "evidence.php?id=" . rawurlencode($photo_id); ?>
                                <a href="<?php echo htmlspecialchars($photo_url);?>">
                                    <img src="<?php echo htmlspecialchars($photo_url);?>" loading="lazy"
                                         alt="View evidence photo <?php echo $index + 1;?>">
                                </a>
                            <?php } ?>
                        </div>
                    <?php } ?>
                </div>

                <?php if($row["status"] === "Resolved"){ ?>
                    <div class="cmp-work-photos">
                        <div class="work-photo-pair">
                            <?php foreach(["Before", "After"] as $stage){ ?>
                                <section class="work-photo-half">
                                    <h3><?php echo $stage;?> photos</h3>
                                    <?php if($photos_unavailable){ ?>
                                        <p class="muted">Photos are unavailable.</p>
                                    <?php }elseif(empty($complaint_photos[$stage])){ ?>
                                        <p class="muted">No photos uploaded.</p>
                                    <?php }else{ ?>
                                        <div class="photo-list">
                                            <?php foreach($complaint_photos[$stage] as $index => $photo_id){ ?>
                                                <?php $photo_url = BASE_URL . "evidence.php?id=" . rawurlencode($photo_id); ?>
                                                <a href="<?php echo htmlspecialchars($photo_url);?>">
                                                    <img src="<?php echo htmlspecialchars($photo_url);?>"
                                                         loading="lazy" alt="<?php echo $stage;?> photo <?php echo $index + 1;?>">
                                                </a>
                                            <?php } ?>
                                        </div>
                                    <?php } ?>
                                </section>
                            <?php } ?>
                        </div>
                    </div>
                <?php } ?>

            </article>
        <?php
            }
        ?>
    </div>

    <dialog id="complaint-photo-preview" class="confirm-dialog cmp-photo-dialog" aria-label="Complaint photo preview">
        <form method="dialog">
            <button class="btn cmp-photo-close" aria-label="Close photo preview" autofocus>
                <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="m6 6 12 12M18 6 6 18"/>
                </svg>
            </button>
        </form>
        <img alt="">
    </dialog>

    <script>
        (() => {
            const preview = document.getElementById("complaint-photo-preview");
            if(typeof preview.showModal !== "function"){
                return;
            }

            const image = preview.querySelector("img");
            document.querySelector(".cmp-list").addEventListener("click", (event) => {
                const link = event.target.closest(".photo-list a");
                if(!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey){
                    return;
                }

                event.preventDefault();
                image.src = link.href;
                image.alt = link.querySelector("img").alt;
                preview.showModal();
            });

            preview.addEventListener("close", () => image.removeAttribute("src"));
        })();
    </script>

    <?php if($has_committee_queue){ ?>
        <dialog id="assign-committee-dialog" class="confirm-dialog assign-dialog" aria-labelledby="assign-committee-title">
            <div class="assign-dialog-form"></div>
        </dialog>

        <script>
            (() => {
                const dialog = document.getElementById("assign-committee-dialog");
                const content = dialog.querySelector(".assign-dialog-form");
                if(typeof dialog.showModal !== "function"){
                    return;
                }

                let loading = false;
                document.querySelector(".cmp-list").addEventListener("click", async (event) => {
                    const link = event.target.closest("a[data-assign-committee]");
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
                        url.searchParams.set("form", "assign_committee");
                        const response = await fetch(url);
                        if(!response.ok){
                            throw new Error("Could not load the committee form.");
                        }

                        const markup = new DOMParser().parseFromString(await response.text(), "text/html");
                        const card = markup.querySelector(".assign-card");
                        if(!card){
                            throw new Error("Committee form is unavailable.");
                        }

                        card.querySelector("form").action = link.href;
                        content.replaceChildren(card);
                        dialog.showModal();
                    }catch(error){
                        window.location.assign(link.href);
                    }finally{
                        loading = false;
                    }
                });

                dialog.addEventListener("click", (event) => {
                    if(event.target.closest("[data-close-assignment]")){
                        dialog.close();
                    }
                });
                dialog.addEventListener("close", () => content.replaceChildren());
            })();
        </script>
    <?php } ?>

<?php require_once "../includes/footer.php"; ?>
