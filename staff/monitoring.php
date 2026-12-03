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

    $all_statuses = ["Pending", "Resolved"];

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

    // Keep MM/DD/YYYY for the fields and YYYY-MM-DD for the database and CSV.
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

    $print_title = "Service Monitoring Report";
    $print_compact = true;
    $print_orientation = "landscape";

    $total = (int)$summary["total"];
    $resolved = (int)$summary["resolved"];
    $overdue = (int)$summary["overdue"];
    $complaint_breakdown = [
        ["Resolved", $resolved, "#306347"],
        ["Past deadline", $overdue, "#a23c38"],
        ["Other complaints", $total - $resolved - $overdue, "#8094a5"],
    ];

    require_once "../includes/header.php";
    require_once "../includes/print_header.php";
?>


    <div class="page-intro no-print">
        <h1>Service monitoring</h1>
    </div>

    <div class="button-row report-actions monitoring-report-actions">
        <div class="monitoring-report-downloads">
            <a class="btn btn-primary" href="export.php?<?php echo http_build_query(["report" => "monitoring", "date_from" => $date_from_db, "date_to" => $date_to_db, "department_id" => $department_id, "status" => $status]);?>">Download CSV</a>
            <button type="button" class="btn btn-primary" onclick="window.print()" title="Choose Save as PDF in the browser dialog">Save as PDF</button>
        </div>
        <button type="button" class="btn" onclick="window.print()">Print</button>
    </div>

    <div class="monitoring-chart">
        <figure class="monitoring-chart-group" aria-labelledby="monitoring-counts-title">
            <h2 id="monitoring-counts-title">Complaint counts</h2>
            <ul class="monitoring-gauges">
                <?php foreach($complaint_breakdown as [$label, $value, $color]){ ?>
                    <?php $percent = $total > 0 ? round($value * 100 / $total, 1) : 0; ?>
                    <li>
                        <div class="monitoring-gauge">
                            <svg viewBox="0 0 100 58" aria-hidden="true" fill="none" stroke-width="11">
                                <path d="M10 50a40 40 0 0 1 80 0" stroke="#dce4db"/>
                                <?php if($percent > 0){ ?>
                                    <path d="M10 50a40 40 0 0 1 80 0" pathLength="100"
                                          stroke="<?php echo $color;?>" stroke-dasharray="<?php echo $percent;?> 100"/>
                                <?php } ?>
                            </svg>
                            <strong class="monitoring-gauge-percent"><?php echo $total > 0 ? $percent . "%" : "—";?></strong>
                        </div>
                        <div class="monitoring-gauge-label"><?php echo m1h($label);?></div>
                        <strong><?php echo $value;?></strong>
                    </li>
                <?php } ?>
            </ul>
        </figure>

        <section class="monitoring-chart-group" aria-labelledby="monitoring-times-title">
            <h2 id="monitoring-times-title">Average time</h2>
            <dl class="monitoring-time-metrics">
                <div>
                    <dt>Average response</dt>
                    <dd><?php echo m1h(m5_hours($summary["avg_response_hours"], "No data"));?></dd>
                    <dd class="monitoring-time-note">Until the committee first acted</dd>
                </div>
                <div>
                    <dt>Average resolution</dt>
                    <dd><?php echo m1h(m5_hours($summary["avg_resolution_hours"], "No data"));?></dd>
                    <dd class="monitoring-time-note">Until the complaint was resolved</dd>
                </div>
            </dl>
        </section>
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

    <div class="section-heading monitoring-table-heading">
        <h2>Complaints (<?php echo $total;?>)</h2>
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
        <div class="table-wrap monitoring-table">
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
                                <br class="no-print">
                                <small class="muted no-print"><?php echo m1h(date("m/d/Y", strtotime($row["created_at"])));?></small>
                            </td>

                            <td>
                                <?php echo m1h($row["subject"]);?>
                                <br class="no-print">
                                <small class="muted no-print"><?php echo m1h($row["category_name"] ?? "No category");?></small>
                            </td>

                            <td>
                                <?php echo m1h($row["department_name"] ?? "Not assigned");?>
                                <?php
                                    if($row["personnel_name"] !== null){
                                ?>
                                    <br class="no-print">
                                    <small class="muted no-print"><?php echo m1h($row["personnel_name"]);?></small>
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

    <?php
        }
    ?>

<?php require_once "../includes/footer.php"; ?>
