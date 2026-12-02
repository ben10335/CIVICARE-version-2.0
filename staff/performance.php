<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";
    require_once "../classes/ServiceMonitoring.php";

    $auth = new Auth($pdo);
    $auth->require_role(["system_admin", "lgu_admin"]);

    $monitoring = new ServiceMonitoring($pdo);
    $message = "";
    $message_type = "error";

    // Barangay work, counts and averages included. The System
    // Administrator is refused the whole page, before a single figure is
    // read from the database, and the attempt is written to the
    // activity log. Hiding the menu link is not enough on its own.
    $policy = new RolePolicy($pdo);

    $user = $auth->user();

    if(!$policy->can_view_reports($user["role"])){
        $policy->block($user["id"], "staff/performance.php");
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

    $rows = [];

    try{
        $rows = $monitoring->show_department_performance($date_from_db, $date_to_db);
    }catch(PDOException $e){
        error_log("Committee performance error: " . $e->getMessage());
        $message = "The performance figures could not be loaded.";
    }

    $all_total = 0;
    $all_resolved = 0;
    $all_overdue = 0;

    foreach($rows as $row){
        $all_total = $all_total + (int) $row["total"];
        $all_resolved = $all_resolved + (int) $row["resolved"];
        $all_overdue = $all_overdue + (int) $row["overdue"];
    }

    $page_title = "Committee Performance";

    $print_title = "Committee Performance Report";
    $print_subtitle = "How each committee is doing on the complaints sent to it.";
    $print_orientation = "landscape";

    $print_filters = [
        "Reported from" => $date_from,
        "Reported to"   => $date_to,
    ];

    require_once "../includes/header.php";
    require_once "../includes/print_header.php";
?>

    <a class="back-link" href="<?php echo BASE_URL;?>staff/dashboard.php">&larr; Back to Home</a>

    <div class="page-intro no-print">
        <p class="eyebrow">Monitor service</p>
        <h1>Committee performance</h1>
    </div>

    <div class="button-row report-actions">
        <a class="btn btn-primary" href="export.php?<?php echo http_build_query(["report" => "performance", "date_from" => $date_from_db, "date_to" => $date_to_db]);?>">Download CSV</a>
        <button type="button" class="btn" onclick="window.print()">Print or save as PDF</button>
    </div>

    <div class="stat-grid">

        <div class="stat-card">
            <p class="stat-label">Committees</p>
            <p class="stat-value"><?php echo m1h(count($rows));?></p>
            <p class="stat-note">Active right now</p>
        </div>

        <div class="stat-card">
            <p class="stat-label">Complaints handled</p>
            <p class="stat-value"><?php echo m1h($all_total);?></p>
            <p class="stat-note">Across every committee</p>
        </div>

        <div class="stat-card">
            <p class="stat-label">Resolved</p>
            <p class="stat-value"><?php echo m1h($all_resolved);?></p>
            <p class="stat-note">
                <?php
                    if($all_total > 0){
                        echo m1h(round($all_resolved * 100 / $all_total, 1)) . "% of the total";
                    }else{
                        echo "Nothing yet";
                    }
                ?>
            </p>
        </div>

        <div class="stat-card <?php if($all_overdue > 0){ echo "warn"; } ?>">
            <p class="stat-label">Past deadline</p>
            <p class="stat-value"><?php echo m1h($all_overdue);?></p>
            <p class="stat-note">Still open after the deadline</p>
        </div>

    </div>

    <section class="card no-print">

        <form method="GET">

            <div class="filter-grid">

                <div class="form-group">
                    <label for="date_from">Reported from</label>
                    <input type="text" id="date_from" name="date_from" value="<?php echo m1h($date_from);?>"
                           class="date-box" placeholder="MM/DD/YYYY" inputmode="numeric"
                           maxlength="10" pattern="(0[1-9]|1[0-2])/(0[1-9]|[12][0-9]|3[01])/[0-9]{4}"
                           title="Type the date as MM/DD/YYYY">
                </div>

                <div class="form-group">
                    <label for="date_to">Reported to</label>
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

                    <a href="performance.php" class="btn btn-icon" title="Clear filters" aria-label="Clear filters">
                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M6 6l12 12M18 6L6 18"/>
                        </svg>
                    </a>

                </div>

            </div>

        </form>

    </section>

    <div class="section-heading">
        <h2>By committee</h2>
    </div>

    <?php
        if(count($rows) === 0){
    ?>
        <section class="card">
            <p class="muted">There are no active committees yet.</p>
        </section>
    <?php
        }else{
    ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Committee</th>
                        <th class="mid">Complaints</th>
                        <th class="mid">Resolved</th>
                        <th class="mid">Still open</th>
                        <th class="mid">Past deadline</th>
                        <th class="mid">Resolution rate</th>
                        <th class="mid">Avg response</th>
                        <th class="mid">Avg resolution</th>
                        <th class="mid">On time</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                        foreach($rows as $row){
                            $rate = $row["resolution_rate"];
                            $on_time = $row["on_time_rate"];
                    ?>
                        <tr>
                            <td><strong><?php echo m1h($row["name"]);?></strong></td>

                            <td class="mid"><?php echo m1h($row["total"]);?></td>

                            <td class="mid"><?php echo m1h($row["resolved"]);?></td>

                            <td class="mid"><?php echo m1h($row["open_complaints"]);?></td>

                            <td class="mid">
                                <?php
                                    if((int) $row["overdue"] > 0){
                                        echo '<span class="mark late">' . m1h($row["overdue"]) . '</span>';
                                    }else{
                                        echo "0";
                                    }
                                ?>
                            </td>

                            <td class="mid wrap">
                                <?php
                                    if($rate === null){
                                        echo '<span class="muted">No complaints yet</span>';
                                    }else{
                                ?>
                                    <?php echo m1h($rate);?>%
                                    <span class="bar <?php if($rate < 50){ echo "low"; } ?>">
                                        <span style="width: <?php echo m1h($rate);?>%;"></span>
                                    </span>
                                <?php
                                    }
                                ?>
                            </td>

                            <td class="mid"><?php echo m1h(m5_hours($row["avg_response_hours"], "—"));?></td>

                            <td class="mid"><?php echo m1h(m5_hours($row["avg_resolution_hours"], "—"));?></td>

                            <td class="mid">
                                <?php
                                    if($on_time === null){
                                        echo "—";
                                    }else{
                                        echo m1h($on_time) . "%";
                                    }
                                ?>
                            </td>
                        </tr>
                    <?php
                        }
                    ?>
                </tbody>
            </table>
        </div>

    <?php
        }
    ?>

<?php require_once "../includes/footer.php"; ?>