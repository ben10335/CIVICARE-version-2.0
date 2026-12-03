<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_role(["citizen"]);

    $complaints = new Complaints($pdo);
    $message = "";
    $message_type = "error";

    // A citizen only sees their own complaints, so the id
    // always comes from the login session.
    $citizen_id = $auth->user()["id"];

    $search = trim($_GET["search"] ?? "");

    $rows = [];
    $selected = [];
    $photos = [];
    $history = [];
    $just_submitted = false;

    try{
        // A complaint was chosen from the list (?id= in the address).
        if(isset($_GET["id"])){
            $url_id = $_GET["id"];

            if(!filter_var($url_id, FILTER_VALIDATE_INT)){
                $message = "Invalid complaint ID.";
            }else{
                $selected = $complaints->show_citizen_complaint($url_id, $citizen_id);

                if(count($selected) === 0){
                    $message = "Complaint not found.";
                }else{
                    $photos = $complaints->show_evidence($url_id);
                    $history = $complaints->show_history($url_id);

                    // Coming from the complaint form: show the reference number.
                    if(isset($_GET["msg"]) && $_GET["msg"] === "submitted"){
                        $just_submitted = true;
                    }
                }
            }
        }

        // The list is only needed when no complaint is open.
        if(count($selected) === 0){
            $rows = $complaints->show_citizen_complaints($citizen_id, $search);
        }
    }catch(PDOException $e){
        error_log("Complaint list error: " . $e->getMessage());
        $message = "Unable to load your complaints.";
    }

    $page_title = "My Complaints";
    require_once "../includes/header.php";

    // The page shows one thing at a time: one complaint (?id= in the
    // address) or the list of complaints.
?>

<div class="resident-page">

<?php
    foreach($selected as $row){
        // Used for the colour of the status label, example: "under-investigation".
        $status_class = str_replace(" ", "-", strtolower($row["status"]));

        $status_text = $row["status"];

        if($row["status"] === "Rejected"){
            $status_text = "Rejected / Invalid";
        }
?>

    <a class="back-link" href="complaints.php">&larr; Back to My complaints</a>

    <?php
        if($just_submitted){
    ?>
        <section class="success-card">
            <div class="success-check">&#10003;</div>
            <p class="eyebrow">Complaint received</p>
            <h1>Your reference number is<br><span><?php echo htmlspecialchars($row["reference_no"]);?></span></h1>
            <p>Keep this number. You can use it to follow your complaint.</p>
            <a href="complaints.php" class="btn btn-primary">View my complaints</a>
        </section>
    <?php
        }
    ?>

    <div class="pg-head">
        <div>
            <h1><?php echo htmlspecialchars($row["subject"]);?></h1>
            <p class="pg-sub"><?php echo htmlspecialchars($row["reference_no"]);?></p>
        </div>
        <span class="status <?php echo htmlspecialchars($status_class);?>"><?php echo htmlspecialchars($status_text);?></span>
    </div>

    <section class="card">
        <h2>Complaint details</h2>

        <dl class="details">
            <dt>Category</dt>
            <dd><?php echo htmlspecialchars($row["category_name"]);?></dd>

            <dt>Description</dt>
            <dd><?php echo nl2br(htmlspecialchars($row["description"]));?></dd>

            <dt>Location</dt>
            <dd>
                <?php
                    echo htmlspecialchars($row["purok"]);

                    if($row["street"] !== null){
                        echo ", " . htmlspecialchars($row["street"]);
                    }

                    if($row["landmark"] !== null){
                        echo " (near " . htmlspecialchars($row["landmark"]) . ")";
                    }
                ?>
            </dd>

            <dt>Submitted</dt>
            <dd><?php echo htmlspecialchars(date("m/d/Y g:i A", strtotime($row["created_at"])));?></dd>

            <dt>Committee</dt>
            <dd><?php echo htmlspecialchars($row["department_name"] ?? "Not yet assigned");?></dd>

            <?php
                if($row["status"] === "Rejected"){
            ?>
                <dt>Reason</dt>
                <dd><?php echo nl2br(htmlspecialchars($row["rejection_reason"] ?? ""));?></dd>
            <?php
                }

                if($row["status"] === "Resolved"){
            ?>
                <dt>Resolution</dt>
                <dd><?php echo nl2br(htmlspecialchars($row["resolution_details"] ?? ""));?></dd>
            <?php
                }
            ?>
        </dl>
    </section>

    <section class="card">
        <h2>Photo evidence</h2>

        <?php
            if(count($photos) === 0){
        ?>
            <p class="muted">No photos were uploaded.</p>
        <?php
            }
        ?>

        <div class="photo-list">
            <?php
                foreach($photos as $photo){
            ?>
                <a href="<?php echo BASE_URL;?>evidence.php?id=<?php echo htmlspecialchars($photo["id"]);?>">
                    <img src="<?php echo BASE_URL;?>evidence.php?id=<?php echo htmlspecialchars($photo["id"]);?>" alt="Photo evidence">
                </a>
            <?php
                }
            ?>
        </div>
    </section>

    <section class="card">
        <h2>Complaint updates</h2>

        <ul class="update-list">
            <?php
                foreach($history as $update){
                    $update_class = str_replace(" ", "-", strtolower($update["new_status"]));
            ?>
                <li>
                    <span class="status <?php echo htmlspecialchars($update_class);?>"><?php echo htmlspecialchars($update["new_status"]);?></span>
                    <span class="muted"><?php echo htmlspecialchars(date("m/d/Y g:i A", strtotime($update["created_at"])));?></span>
                    <p><?php echo nl2br(htmlspecialchars($update["public_remarks"] ?? ""));?></p>
                </li>
            <?php
                }
            ?>
        </ul>
    </section>

<?php
    }

    // The list is shown only when no complaint is open.
    if(count($selected) === 0){
?>


    <div class="pg-head">
        <div>
            <h1>My reports</h1>
            <p class="pg-sub">Check the status and updates of your submitted reports.</p>
        </div>
        <a href="submit_complaint.php" class="btn btn-primary">Report a problem</a>
    </div>

    <form class="rl-search resident-surface" method="GET">
        <label class="sr-only" for="search">Search by reference number</label>
        <input type="text" id="search" name="search" value="<?php echo htmlspecialchars($search);?>" placeholder="Search a reference number, like CMP-2026-000001">
        <button class="btn btn-primary rl-search-btn"><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><line x1="16.5" y1="16.5" x2="21" y2="21"></line></svg> Search</button>
        <?php
            if($search !== ""){
        ?>
            <a href="complaints.php" class="btn">Show all</a>
        <?php
            }
        ?>
    </form>

    <?php
        if(count($rows) === 0){
    ?>
        <div class="rl-empty">
            <h2><?= $search === "" ? "No reports yet" : "No matching reports" ?></h2>
            <p class="muted">
                <?php
                    if($search !== ""){
                        echo "No report matches that reference number.";
                    }else{
                        echo "Your submitted reports will appear here.";
                    }
                ?>
            </p>
        </div>
    <?php
        }
    ?>

    <div class="rl">
        <?php
            foreach($rows as $row){
                $status_class = str_replace(" ", "-", strtolower($row["status"]));

                $status_text = $row["status"];

                if($row["status"] === "Rejected"){
                    $status_text = "Rejected / Invalid";
                }
        ?>
            <a class="rl-row" href="complaints.php?id=<?php echo htmlspecialchars($row["id"]);?>">

                <span class="rl-main">
                    <span class="rl-top">
                        <span class="rl-ref"><?php echo htmlspecialchars($row["reference_no"]);?></span>
                        <span class="status <?php echo htmlspecialchars($status_class);?>"><?php echo htmlspecialchars($status_text);?></span>
                    </span>

                    <span class="rl-title"><?php echo htmlspecialchars($row["subject"]);?></span>

                    <span class="rl-meta">
                        <?php echo htmlspecialchars($row["category_name"]);?>
                        &middot;
                        <?php echo htmlspecialchars($row["purok"]);?>
                        &middot;
                        <?php echo htmlspecialchars(date("m/d/Y", strtotime($row["created_at"])));?>
                    </span>
                </span>

                <span class="rl-go" aria-hidden="true">
                    <svg class="icon" viewBox="0 0 24 24"><path d="M9 6l6 6-6 6"/></svg>
                </span>

            </a>
        <?php
            }
        ?>
    </div>

<?php
    }

?>

</div>

<?php require_once "../includes/footer.php"; ?>