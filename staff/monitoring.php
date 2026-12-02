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
        $policy->block($user["id"], "staff/monitoring.php");
    }

    $department_id = trim($_GET["department_id"] ?? "");
    $status        = trim($_GET["status"] ?? "");
    $date_from     = trim($_GET["date_from"] ?? "");
    $date_to       = trim($_GET["date_to"] ?? "");

    $all_statuses = ["Pending", "Under Investigation", "Action Taken", "Resolved", "Rejected"];

    if($department_id !== "" && !filter_var($department_id, FILTER_VALIDATE_INT)){
        $department_id = "";
    }

    if(!in_array($status, $all_statuses, true)){
        $status = "";
    }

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

    $departments = [];
    $summary = [
        "total" => 0, "resolved" => 0, "open_complaints" => 0,
        "overdue" => 0, "avg_response_hours" => null, "avg_resolution_hours" => null
    ];
    $rows = [];

    try{
        $departments = $monitoring->show_departments();
        $summary = $monitoring->summary($department_id, $date_from_db, $date_to_db);
        $rows = $monitoring->show_monitoring($department_id, $status, $date_from_db, $date_to_db);
    }catch(PDOException $e){
        error_log("Service monitoring error: " . $e->getMessage());
        $message = "The monitoring figures could not be loaded.";
    }

    $page_title = "Service Monitoring";

    // What the printed copy says it is. The filters are passed in so
    // the paper states which records it covers.
    $print_title = "Service Monitoring Report";
    $print_subtitle = "How quickly complaints were answered and closed, complaint by complaint.";
    $print_orientation = "landscape";

    $print_department_name = "";

    foreach($departments as $one_department){
        if($department_id !== "" && $department_id == $one_department["id"]){
            $print_department_name = $one_department["name"];
        }
    }

    $print_filters = [
        "Committee"    => $print_department_name,
        "Status"        => $status,
        "Reported from" => $date_from,
        "Reported to"   => $date_to,
    ];

    require_once "../includes/header.php";
    require_once "../includes/print_header.php";
?>

    <a class="back-link" href="<?php echo BASE_URL;?>staff/dashboard.php">&larr; Back to Home</a>

    <div class="page-intro no-print">
        <p class="eyebrow">Monitor service</p>
        <h1>Service monitoring</h1>
    </div>

    <div class="button-row report-actions">
        <a class="btn btn-primary" href="export.php?<?php echo http_build_query(["report" => "monitoring", "date_from" => $date_from_db, "date_to" => $date_to_db, "department_id" => $department_id, "status" => $status]);?>">Download CSV</a>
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
            <p class="stat-note">
                <?php
                    if($summary["total"] > 0){
                        echo m1h(round($summary["resolved"] * 100 / $summary["total"], 1)) . "% of the total";
                    }else{
                        echo "Nothing yet";
                    }
                ?>
            </p>
        </div>

        <div class="stat-card">
            <p class="stat-label">Average response</p>
            <p class="stat-value"><?php echo m1h(m5_hours($summary["avg_response_hours"], "—"));?></p>
            <p class="stat-note">Until a staff member first acted</p>
        </div>

        <div class="stat-card">
            <p class="stat-label">Average resolution</p>
            <p class="stat-value"><?php echo m1h(m5_hours($summary["avg_resolution_hours"], "—"));?></p>
            <p class="stat-note">From report to resolved</p>
        </div>

        <div class="stat-card <?php if($summary["overdue"] > 0){ echo "warn"; } ?>">
            <p class="stat-label">Past deadline</p>
            <p class="stat-value"><?php echo m1h($summary["overdue"]);?></p>
            <p class="stat-note">Still open after the deadline</p>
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
                    <label for="status">Status</label>
                    <select id="status" name="status">
                        <option value="">All statuses</option>
                        <?php
                            foreach($all_statuses as $one_status){
                        ?>
                            <option value="<?php echo m1h($one_status);?>" <?php if($status === $one_status){ echo "selected"; } ?>>
                                <?php echo m1h($one_status);?>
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

                    <a href="monitoring.php" class="btn btn-icon" title="Clear filters" aria-label="Clear filters">
                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M6 6l12 12M18 6L6 18"/>
                        </svg>
                    </a>

                </div>

            </div>

        </form>

    </section>

    <div class="section-heading">
        <h2>Complaint by complaint</h2>
    </div>

    <?php
        if(count($rows) === 0){
    ?>
        <section class="card">
            <p class="muted">No complaint matches these filters.</p>
        </section>
    <?php
        }else{
    ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Reference</th>
                        <th>Complaint</th>
                        <th>Committee</th>
                        <th>Status</th>
                        <th>Response</th>
                        <th>Resolution</th>
                        <th>Deadline</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                        foreach($rows as $row){
                    ?>
                        <tr>
                            <td>
                                <strong><?php echo m1h($row["reference_no"] ?? "—");?></strong>
                                <br>
                                <small class="muted"><?php echo m1h(date("m/d/Y", strtotime($row["created_at"])));?></small>
                            </td>

                            <td>
                                <?php echo m1h($row["subject"]);?>
                                <br>
                                <small class="muted"><?php echo m1h($row["category_name"] ?? "No category");?></small>
                            </td>

                            <td>
                                <?php echo m1h($row["department_name"] ?? "Not assigned");?>
                                <?php
                                    if($row["personnel_name"] !== null){
                                ?>
                                    <br>
                                    <small class="muted"><?php echo m1h($row["personnel_name"]);?></small>
                                <?php
                                    }
                                ?>
                            </td>

                            <td>
                                <span class="status <?php echo m1h(strtolower(str_replace(" ", "-", $row["status"])));?>">
                                    <?php echo m1h($row["status"]);?>
                                </span>
                            </td>

                            <td>
                                <?php echo m1h(m5_hours($row["response_hours"]));?>
                            </td>

                            <td>
                                <?php
                                    if($row["status"] === "Resolved"){
                                        echo m1h(m5_hours($row["resolution_hours"]));
                                    }elseif($row["status"] === "Rejected"){
                                        echo "—";
                                    }else{
                                        echo '<span class="mark waiting">' . m1h(m5_hours($row["age_hours"])) . ' so far</span>';
                                    }
                                ?>
                            </td>

                            <td>
                                <?php
                                    if($row["deadline_at"] === null){
                                        echo '<span class="muted">None set</span>';
                                    }elseif($row["is_overdue"]){
                                        echo '<span class="mark late">Past deadline</span>';
                                    }else{
                                        echo m1h(date("m/d/Y", strtotime($row["deadline_at"])));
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

        <p class="muted"><?php echo m1h(count($rows));?> complaint<?php if(count($rows) !== 1){ echo "s"; } ?> shown.</p>
    <?php
        }
    ?>

<?php require_once "../includes/footer.php"; ?>