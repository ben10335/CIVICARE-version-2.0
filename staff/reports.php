<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";
    require_once "../classes/Reports.php";
    require_once "../classes/ServiceMonitoring.php";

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
        $policy->block($user["id"], "staff/reports.php");
    }

    $date_from     = trim($_GET["date_from"] ?? "");
    $date_to       = trim($_GET["date_to"] ?? "");
    $department_id = trim($_GET["department_id"] ?? "");

    if($date_from !== "" && strtotime($date_from) === false){
        $date_from = "";
    }

    if($date_to !== "" && strtotime($date_to) === false){
        $date_to = "";
    }

    if($department_id !== "" && !filter_var($department_id, FILTER_VALIDATE_INT)){
        $department_id = "";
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

    $departments = [];
    $summary = [
        "total" => 0, "resolved" => 0, "rejected" => 0, "open_complaints" => 0,
        "resolution_rate" => null, "avg_resolution_hours" => null
    ];
    $categories = [];
    $by_department = [];
    $by_status = [];

    try{
        $departments   = $reports->show_departments();
        $summary       = $reports->summary($date_from_db, $date_to_db, $department_id);
        $categories    = $reports->by_category($date_from_db, $date_to_db, $department_id);
        $by_department = $reports->by_department($date_from_db, $date_to_db);
        $by_status     = $reports->by_status($date_from_db, $date_to_db, $department_id);
    }catch(PDOException $e){
        error_log("Reports error: " . $e->getMessage());
        $message = "The report could not be built.";
    }

    $top_category = 0;

    foreach($categories as $row){
        if((int) $row["total"] > $top_category){
            $top_category = (int) $row["total"];
        }
    }

    $status_total = array_sum($by_status);

    $page_title = "Reports and Analytics";

    $print_title = "Complaint Reports and Analytics";
    $print_subtitle = "Complaint counts and resolution rates, by status, by category, and by committee.";
    $print_orientation = "landscape";

    $print_department_name = "";

    foreach($departments as $one_department){
        if($department_id !== "" && $department_id == $one_department["id"]){
            $print_department_name = $one_department["name"];
        }
    }

    $print_filters = [
        "Committee"    => $print_department_name,
        "Reported from" => $date_from,
        "Reported to"   => $date_to,
    ];

    require_once "../includes/header.php";
    require_once "../includes/print_header.php";
?>

    <a class="back-link" href="<?php echo BASE_URL;?>staff/dashboard.php">&larr; Back to Home</a>

    <div class="page-intro no-print">
        <p class="eyebrow">Monitor service</p>
        <h1>Reports and analytics</h1>
    </div>

    <div class="button-row report-actions">
        <a class="btn btn-primary" href="export.php?<?php echo http_build_query(["report" => "reports", "date_from" => $date_from_db, "date_to" => $date_to_db, "department_id" => $department_id]);?>">Download CSV</a>
        <button type="button" class="btn" onclick="window.print()">Print or save as PDF</button>
    </div>

    <div class="stat-grid">

        <div class="stat-card">
            <p class="stat-label">Complaints</p>
            <p class="stat-value"><?php echo m1h($summary["total"]);?></p>
            <p class="stat-note">In the range you chose</p>
        </div>

        <div class="stat-card">
            <p class="stat-label">Resolved</p>
            <p class="stat-value"><?php echo m1h($summary["resolved"]);?></p>
            <p class="stat-note">Closed with an outcome</p>
        </div>

        <div class="stat-card">
            <p class="stat-label">Resolution rate</p>
            <p class="stat-value"><?php echo m1h(m5_percent($summary["resolution_rate"]));?></p>
            <p class="stat-note">Rejected complaints left out</p>
        </div>

        <div class="stat-card">
            <p class="stat-label">Average resolution</p>
            <p class="stat-value"><?php echo m1h(m5_hours($summary["avg_resolution_hours"], "—"));?></p>
            <p class="stat-note">From report to resolved</p>
        </div>

        <div class="stat-card <?php if($summary["open_complaints"] > 0){ echo "warn"; } ?>">
            <p class="stat-label">Still open</p>
            <p class="stat-value"><?php echo m1h($summary["open_complaints"]);?></p>
            <p class="stat-note">Waiting on the barangay</p>
        </div>

    </div>

    <section class="card no-print">

        <form method="GET">

            <div class="filter-grid">

                <div class="form-group wide">
                    <label for="department_id">Committee</label>
                    <select id="department_id" name="department_id">
                        <option value="">All committees</option>
                        <?php
                            foreach($departments as $department){
                        ?>
                            <option value="<?php echo m1h($department["id"]);?>" <?php if($department_id == $department["id"]){ echo "selected"; } ?>>
                                <?php echo m1h($department["name"]);?>
                            </option>
                        <?php
                            }
                        ?>
                    </select>
                </div>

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

                    <button class="btn btn-primary btn-icon" title="Apply filters" aria-label="Apply filters">
                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                            <circle cx="11" cy="11" r="7"/><path d="M16.5 16.5 21 21"/>
                        </svg>
                    </button>

                    <a href="reports.php" class="btn btn-icon" title="Clear filters" aria-label="Clear filters">
                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M6 6l12 12M18 6L6 18"/>
                        </svg>
                    </a>

                </div>

            </div>

        </form>

    </section>

    <div class="section-heading">
        <h2>Where complaints stand</h2>
    </div>

    <section class="card">
        <?php
            if($status_total === 0){
        ?>
            <p class="muted">No complaint falls in this range.</p>
        <?php
            }else{
                foreach($by_status as $status_name => $status_count){
                    $share = round($status_count * 100 / $status_total, 1);
        ?>
            <div class="share-row">
                <span class="share-name"><?php echo m1h($status_name);?></span>
                <span class="share-bar">
                    <span style="width: <?php echo m1h($share);?>%;"></span>
                </span>
                <span class="share-count">
                    <?php echo m1h($status_count);?>
                    <small class="muted">(<?php echo m1h($share);?>%)</small>
                </span>
            </div>
        <?php
                }
            }
        ?>
    </section>

    <div class="section-heading">
        <h2>By category</h2>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Category</th>
                    <th>Complaints</th>
                    <th>Resolved</th>
                    <th>Still open</th>
                    <th>Rejected</th>
                    <th>Resolution rate</th>
                    <th>Avg resolution</th>
                </tr>
            </thead>
            <tbody>
                <?php
                    if(count($categories) === 0){
                ?>
                    <tr><td colspan="7" class="muted">There are no categories yet.</td></tr>
                <?php
                    }

                    foreach($categories as $row){
                ?>
                    <tr>
                        <td>
                            <strong><?php echo m1h($row["name"]);?></strong>
                            <?php
                                if($top_category > 0){
                                    $width = round((int) $row["total"] * 100 / $top_category, 1);
                            ?>
                                <span class="bar">
                                    <span style="width: <?php echo m1h($width);?>%;"></span>
                                </span>
                            <?php
                                }
                            ?>
                        </td>
                        <td><?php echo m1h($row["total"]);?></td>
                        <td><?php echo m1h($row["resolved"]);?></td>
                        <td><?php echo m1h($row["open_complaints"]);?></td>
                        <td><?php echo m1h($row["rejected"]);?></td>
                        <td><?php echo m1h(m5_percent($row["resolution_rate"]));?></td>
                        <td><?php echo m1h(m5_hours($row["avg_resolution_hours"], "—"));?></td>
                    </tr>
                <?php
                    }
                ?>
            </tbody>
        </table>
    </div>

    <div class="section-heading">
        <h2>By committee</h2>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Committee</th>
                    <th>Complaints</th>
                    <th>Resolved</th>
                    <th>Still open</th>
                    <th>Rejected</th>
                    <th>Resolution rate</th>
                    <th>Avg resolution</th>
                </tr>
            </thead>
            <tbody>
                <?php
                    if(count($by_department) === 0){
                ?>
                    <tr><td colspan="7" class="muted">There are no active committees yet.</td></tr>
                <?php
                    }

                    foreach($by_department as $row){
                ?>
                    <tr>
                        <td><strong><?php echo m1h($row["name"]);?></strong></td>
                        <td><?php echo m1h($row["total"]);?></td>
                        <td><?php echo m1h($row["resolved"]);?></td>
                        <td><?php echo m1h($row["open_complaints"]);?></td>
                        <td><?php echo m1h($row["rejected"]);?></td>
                        <td><?php echo m1h(m5_percent($row["resolution_rate"]));?></td>
                        <td><?php echo m1h(m5_hours($row["avg_resolution_hours"], "—"));?></td>
                    </tr>
                <?php
                    }
                ?>
            </tbody>
        </table>
    </div>

<?php require_once "../includes/footer.php"; ?>