<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";
    require_once "../classes/Reports.php";

    $auth = new Auth($pdo);
    $auth->require_role(["system_admin", "lgu_admin"]);

    $reports = new Reports($pdo);
    $message = "";
    $message_type = "error";

    // Barangay work, counts and averages included. The System
    // Administrator is refused the whole page, before a single figure is
    // read from the database, and the attempt is written to the
    // activity log. Hiding the menu link is not enough on its own.
    $policy = new RolePolicy($pdo);

    $user = $auth->user();

    if(!$policy->can_view_reports($user["role"])){
        $policy->block($user["id"], "staff/satisfaction.php");
    }

    $date_from = trim($_GET["date_from"] ?? "");
    $date_to   = trim($_GET["date_to"] ?? "");

    if($date_from !== "" && strtotime($date_from) === false){
        $date_from = "";
    }

    if($date_to !== "" && strtotime($date_to) === false){
        $date_to = "";
    }

    if($date_from !== "" && $date_to !== "" && strtotime($date_from) > strtotime($date_to)){
        $message = "The start date is after the end date, so the dates were ignored.";
        $date_from = "";
        $date_to = "";
    }

    // The boxes are typed as MM/DD/YYYY, the format this system shows
    // everywhere. The database keeps a date as YYYY-MM-DD, so each one
    // is turned round here: the typed text stays for the boxes and for
    // the line that says what the report covers, and the turned-round
    // copy is what the queries and the CSV link are given.
    if($date_from !== ""){
        $date_from = date("m/d/Y", strtotime($date_from));
    }

    if($date_to !== ""){
        $date_to = date("m/d/Y", strtotime($date_to));
    }

    $date_from_db = $date_from === "" ? "" : date("Y-m-d", strtotime($date_from));
    $date_to_db   = $date_to === "" ? "" : date("Y-m-d", strtotime($date_to));

    $summary = [
        "responses" => 0, "overall" => null, "timeliness" => null,
        "courtesy" => null, "quality" => null, "satisfied" => 0, "unhappy" => 0
    ];
    $by_department = [];
    $comments = [];

    try{
        $summary       = $reports->satisfaction_summary($date_from_db, $date_to_db);
        $by_department = $reports->satisfaction_by_department($date_from_db, $date_to_db);
        $comments      = $reports->recent_comments(10);
    }catch(PDOException $e){
        error_log("Satisfaction report error: " . $e->getMessage());
        $message = "The satisfaction figures could not be loaded.";
    }

    $page_title = "Resident Satisfaction";

    $print_title = "Resident Satisfaction Report";
    $print_subtitle = "What residents said after their complaints were handled. Every rating runs from 1 to 5.";
    $print_orientation = "portrait";

    $print_filters = [
        "Feedback from" => $date_from,
        "Feedback to"   => $date_to,
    ];

    require_once "../includes/header.php";
    require_once "../includes/print_header.php";
?>

    <a class="back-link" href="<?php echo BASE_URL;?>staff/dashboard.php">&larr; Back to Home</a>

    <div class="page-intro no-print">
        <p class="eyebrow">Monitor service</p>
        <h1>Resident satisfaction</h1>
    </div>

    <div class="button-row report-actions">
        <a class="btn btn-primary" href="export.php?<?php echo http_build_query(["report" => "satisfaction", "date_from" => $date_from_db, "date_to" => $date_to_db]);?>">Download CSV</a>
        <button type="button" class="btn" onclick="window.print()">Print or save as PDF</button>
    </div>

    <div class="stat-grid">

        <div class="stat-card">
            <p class="stat-label">Responses</p>
            <p class="stat-value"><?php echo m1h($summary["responses"]);?></p>
            <p class="stat-note">Residents who rated us</p>
        </div>

        <div class="stat-card">
            <p class="stat-label">Overall</p>
            <p class="stat-value"><?php echo m1h(m5_rating($summary["overall"]));?></p>
            <p class="stat-note">Average of all ratings</p>
        </div>

        <div class="stat-card">
            <p class="stat-label">Timeliness</p>
            <p class="stat-value"><?php echo m1h(m5_rating($summary["timeliness"]));?></p>
            <p class="stat-note">How quickly we acted</p>
        </div>

        <div class="stat-card">
            <p class="stat-label">Courtesy</p>
            <p class="stat-value"><?php echo m1h(m5_rating($summary["courtesy"]));?></p>
            <p class="stat-note">How staff treated them</p>
        </div>

        <div class="stat-card">
            <p class="stat-label">Quality</p>
            <p class="stat-value"><?php echo m1h(m5_rating($summary["quality"]));?></p>
            <p class="stat-note">How well it was fixed</p>
        </div>

    </div>

    <section class="card no-print">

        <form method="GET">

            <div class="filter-grid">

                <div class="form-group">
                    <label for="date_from">Feedback from</label>
                    <input type="text" id="date_from" name="date_from" value="<?php echo m1h($date_from);?>"
                           class="date-box" placeholder="MM/DD/YYYY" inputmode="numeric"
                           maxlength="10" pattern="(0[1-9]|1[0-2])/(0[1-9]|[12][0-9]|3[01])/[0-9]{4}"
                           title="Type the date as MM/DD/YYYY">
                </div>

                <div class="form-group">
                    <label for="date_to">Feedback to</label>
                    <input type="text" id="date_to" name="date_to" value="<?php echo m1h($date_to);?>"
                           class="date-box" placeholder="MM/DD/YYYY" inputmode="numeric"
                           maxlength="10" pattern="(0[1-9]|1[0-2])/(0[1-9]|[12][0-9]|3[01])/[0-9]{4}"
                           title="Type the date as MM/DD/YYYY">
                </div>

                <div class="filter-buttons">

                    <button class="btn btn-primary btn-icon" title="Apply dates" aria-label="Apply dates">
                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                            <circle cx="11" cy="11" r="7"/><path d="M16.5 16.5 21 21"/>
                        </svg>
                    </button>

                    <a href="satisfaction.php" class="btn btn-icon" title="Clear dates" aria-label="Clear dates">
                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M6 6l12 12M18 6L6 18"/>
                        </svg>
                    </a>

                </div>

            </div>

        </form>

    </section>

    <?php
        if($summary["responses"] > 0){
            $happy_share = round($summary["satisfied"] * 100 / $summary["responses"], 1);
            $unhappy_share = round($summary["unhappy"] * 100 / $summary["responses"], 1);
    ?>
        <section class="card">

            <h2>How residents felt</h2>

            <div class="share-row">
                <span class="share-name">Satisfied</span>
                <span class="share-bar">
                    <span style="width: <?php echo m1h($happy_share);?>%;"></span>
                </span>
                <span class="share-count">
                    <?php echo m1h($summary["satisfied"]);?>
                    <small class="muted">(<?php echo m1h($happy_share);?>%)</small>
                </span>
            </div>

            <div class="share-row">
                <span class="share-name">Unhappy</span>
                <span class="share-bar low">
                    <span style="width: <?php echo m1h($unhappy_share);?>%;"></span>
                </span>
                <span class="share-count">
                    <?php echo m1h($summary["unhappy"]);?>
                    <small class="muted">(<?php echo m1h($unhappy_share);?>%)</small>
                </span>
            </div>

            <p class="muted">
                Satisfied counts ratings of 4 or 5. Unhappy counts ratings of 1 or 2.
                A rating of 3 falls between the two.
            </p>

        </section>
    <?php
        }
    ?>

    <div class="section-heading">
        <h2>By committee</h2>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Committee</th>
                    <th>Responses</th>
                    <th>Overall</th>
                    <th>Timeliness</th>
                    <th>Courtesy</th>
                    <th>Quality</th>
                </tr>
            </thead>
            <tbody>
                <?php
                    if(count($by_department) === 0){
                ?>
                    <tr><td colspan="6" class="muted">There are no active committees yet.</td></tr>
                <?php
                    }

                    foreach($by_department as $row){
                ?>
                    <tr>
                        <td><strong><?php echo m1h($row["name"]);?></strong></td>
                        <td><?php echo m1h($row["responses"]);?></td>
                        <td><?php echo m1h(m5_rating($row["overall"]));?></td>
                        <td><?php echo m1h(m5_rating($row["timeliness"]));?></td>
                        <td><?php echo m1h(m5_rating($row["courtesy"]));?></td>
                        <td><?php echo m1h(m5_rating($row["quality"]));?></td>
                    </tr>
                <?php
                    }
                ?>
            </tbody>
        </table>
    </div>

    <div class="section-heading">
        <h2>What residents wrote</h2>
    </div>

    <?php
        if(count($comments) === 0){
    ?>
        <section class="card">
            <p class="muted">No resident has left a written comment yet.</p>
        </section>
    <?php
        }

        foreach($comments as $comment){
    ?>
        <section class="card">

            <div class="card-top">
                <h2><?php echo m1h($comment["rating_overall"]);?> out of 5</h2>

                <?php
                    if((int) $comment["rating_overall"] >= 4){
                ?>
                    <span class="status active">Satisfied</span>
                <?php
                    }elseif((int) $comment["rating_overall"] <= 2){
                ?>
                    <span class="status inactive">Unhappy</span>
                <?php
                    }else{
                ?>
                    <span class="status">In between</span>
                <?php
                    }
                ?>
            </div>

            <p class="muted">
                <?php echo m1h($comment["department_name"] ?? "No committee");?>
                &middot;
                <?php echo m1h(date("m/d/Y", strtotime($comment["created_at"])));?>

                <?php
                    if($comment["reference_no"] !== null){
                ?>
                    &middot;
                    <?php echo m1h($comment["reference_no"]);?>
                <?php
                    }
                ?>
            </p>

            <p><?php echo nl2br(m1h($comment["comment"]));?></p>

        </section>
    <?php
        }
    ?>

<?php require_once "../includes/footer.php"; ?>