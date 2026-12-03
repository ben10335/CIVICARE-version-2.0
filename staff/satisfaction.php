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
    $ratings = [];

    // The words shown beside every rating number.
    $rating_words = [
        1 => "1 - Very poor",
        2 => "2 - Poor",
        3 => "3 - Okay",
        4 => "4 - Good",
        5 => "5 - Very good",
    ];

    try{
        $summary       = $reports->satisfaction_summary($date_from_db, $date_to_db);
        $by_department = $reports->satisfaction_by_department($date_from_db, $date_to_db);
        // Every rating, one card each. This used to be the separate
        // Citizen Feedback page; it now sits under the figures here.
        $ratings       = (new Feedback($pdo))->show_all_feedback();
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
        </div>

        <div class="stat-card">
            <p class="stat-label">Overall</p>
            <p class="stat-value"><?php echo m1h(m5_rating($summary["overall"]));?></p>
        </div>

        <div class="stat-card">
            <p class="stat-label">Timeliness</p>
            <p class="stat-value"><?php echo m1h(m5_rating($summary["timeliness"]));?></p>
        </div>

        <div class="stat-card">
            <p class="stat-label">Courtesy</p>
            <p class="stat-value"><?php echo m1h(m5_rating($summary["courtesy"]));?></p>
        </div>

        <div class="stat-card">
            <p class="stat-label">Quality</p>
            <p class="stat-value"><?php echo m1h(m5_rating($summary["quality"]));?></p>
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
        <h2>Citizen feedback</h2>
    </div>

    <?php
        if(count($ratings) === 0){
    ?>
        <section class="card">
            <p class="muted">No resident has sent a rating yet.</p>
        </section>
    <?php
        }

        foreach($ratings as $row){
    ?>
        <section class="card">
            <h2><?php echo htmlspecialchars($row["subject"]);?></h2>
            <p>
                <strong>Reference No.:</strong> <?php echo htmlspecialchars($row["reference_no"]);?><br>
                <strong>Resident:</strong> <?php echo htmlspecialchars($row["citizen_first_name"] . " " . $row["citizen_last_name"]);?><br>
                <strong>Committee:</strong> <?php echo htmlspecialchars($row["department_name"] ?? "Not recorded");?><br>
                <strong>Sent on:</strong> <?php echo htmlspecialchars(date("m/d/Y g:i A", strtotime($row["created_at"])));?>
            </p>
            <p>
                <strong>Overall:</strong> <?php echo htmlspecialchars($rating_words[$row["rating_overall"]]);?><br>
                <strong>Fixed fast enough:</strong> <?php echo htmlspecialchars($rating_words[$row["rating_timeliness"]]);?><br>
                <strong>Staff were polite:</strong> <?php echo htmlspecialchars($rating_words[$row["rating_courtesy"]]);?><br>
                <strong>Work was done well:</strong> <?php echo htmlspecialchars($rating_words[$row["rating_quality"]]);?>
            </p>
            <?php
                if($row["comment"] !== null && $row["comment"] !== ""){
            ?>
                <p><strong>Message from the resident:</strong><br><?php echo nl2br(htmlspecialchars($row["comment"]));?></p>
            <?php
                }
            ?>
        </section>
    <?php
        }
    ?>

<?php require_once "../includes/footer.php"; ?>