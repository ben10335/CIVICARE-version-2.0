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
        $policy->block($user["id"], "staff/unresolved.php");
    }

    $department_id = trim($_GET["department_id"] ?? "");
    $overdue_only  = isset($_GET["overdue"]);
    $min_days      = trim($_GET["min_days"] ?? "");

    if($department_id !== "" && !filter_var($department_id, FILTER_VALIDATE_INT)){
        $department_id = "";
    }

    if(!in_array($min_days, ["3", "7", "14", "30"], true)){
        $min_days = "";
    }

    $departments = [];
    $summary = [
        "total" => 0, "overdue" => 0, "no_response_yet" => 0,
        "unassigned" => 0, "over_a_week" => 0
    ];
    $rows = [];

    try{
        $departments = $monitoring->show_departments();
        $summary = $monitoring->unresolved_summary($department_id);
        $rows = $monitoring->show_unresolved($department_id, $overdue_only, $min_days);
    }catch(PDOException $e){
        error_log("Unresolved complaints error: " . $e->getMessage());
        $message = "The unresolved complaints could not be loaded.";
    }

    $page_title = "Unresolved Complaints";

    $print_title = "Unresolved Complaints Report";
    $print_subtitle = "Everything still waiting on the barangay, oldest first.";
    $print_orientation = "landscape";

    $print_department_name = "";

    foreach($departments as $one_department){
        if($department_id !== "" && $department_id == $one_department["id"]){
            $print_department_name = $one_department["name"];
        }
    }

    $print_waited = "";

    if($min_days !== ""){
        $print_waited = $min_days . " days or more";
    }

    $print_late_only = "";

    if($overdue_only){
        $print_late_only = "Late complaints only";
    }

    $print_filters = [
        "Department"       => $print_department_name,
        "Waiting at least" => $print_waited,
        "Narrowed to"      => $print_late_only,
    ];

    require_once "../includes/header.php";
    require_once "../includes/print_header.php";
?>

    <a class="back-link" href="<?php echo BASE_URL;?>staff/dashboard.php">&larr; Back to Home</a>

    <div class="page-intro no-print">
        <p class="eyebrow">Monitor service</p>
        <h1>Unresolved complaints</h1>
        <p>Everything still waiting, oldest first. Chase the top of the list.</p>
    </div>

    <div class="button-row report-actions">
        <a class="btn btn-primary" href="export.php?<?php echo http_build_query(["report" => "unresolved", "department_id" => $department_id, "min_days" => $min_days, "overdue" => $overdue_only ? "1" : ""]);?>">Download CSV</a>
        <button type="button" class="btn" onclick="window.print()">Print or save as PDF</button>
    </div>

    <div class="stat-grid">

        <div class="stat-card">
            <p class="stat-label">Still open</p>
            <p class="stat-value"><?php echo m1h($summary["total"]);?></p>
            <p class="stat-note">Not yet resolved or rejected</p>
        </div>

        <div class="stat-card <?php if($summary["overdue"] > 0){ echo "warn"; } ?>">
            <p class="stat-label">Past deadline</p>
            <p class="stat-value"><?php echo m1h($summary["overdue"]);?></p>
            <p class="stat-note">The deadline has already passed</p>
        </div>

        <div class="stat-card <?php if($summary["no_response_yet"] > 0){ echo "warn"; } ?>">
            <p class="stat-label">No reply yet</p>
            <p class="stat-value"><?php echo m1h($summary["no_response_yet"]);?></p>
            <p class="stat-note">Nobody has acted on these</p>
        </div>

        <div class="stat-card">
            <p class="stat-label">Not assigned</p>
            <p class="stat-value"><?php echo m1h($summary["unassigned"]);?></p>
            <p class="stat-note">Waiting for a department</p>
        </div>

        <div class="stat-card">
            <p class="stat-label">Over a week old</p>
            <p class="stat-value"><?php echo m1h($summary["over_a_week"]);?></p>
            <p class="stat-note">Reported 7 or more days ago</p>
        </div>

    </div>

    <section class="card no-print">

        <form method="GET">

            <div class="filter-grid">

                <div class="form-group wide">
                    <label for="department_id">Department</label>
                    <select id="department_id" name="department_id">
                        <option value="">All departments</option>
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
                    <label for="min_days">Waiting for at least</label>
                    <select id="min_days" name="min_days">
                        <option value="">Any length of time</option>
                        <option value="3"  <?php if($min_days === "3"){  echo "selected"; } ?>>3 days</option>
                        <option value="7"  <?php if($min_days === "7"){  echo "selected"; } ?>>1 week</option>
                        <option value="14" <?php if($min_days === "14"){ echo "selected"; } ?>>2 weeks</option>
                        <option value="30" <?php if($min_days === "30"){ echo "selected"; } ?>>1 month</option>
                    </select>
                </div>

                <div class="filter-buttons">

                    <button class="btn btn-primary btn-icon" title="Apply filters" aria-label="Apply filters">
                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M3 5h18l-7 8v6l-4 2v-8z"/>
                        </svg>
                    </button>

                    <a href="unresolved.php" class="btn btn-icon" title="Clear filters" aria-label="Clear filters">
                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M6 6l12 12M18 6L6 18"/>
                        </svg>
                    </a>

                </div>

            </div>

            <label class="check-row">
                <input type="checkbox" id="overdue" name="overdue" value="1" <?php if($overdue_only){ echo "checked"; } ?>>
                Show only the late ones
            </label>

        </form>

    </section>

    <div class="section-heading">
        <h2>Oldest first</h2>
    </div>

    <?php
        if(count($rows) === 0){
    ?>
        <section class="card">
            <p class="muted">Nothing is waiting under these filters. That is good news.</p>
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
                        <th>Department</th>
                        <th>Status</th>
                        <th>Waiting</th>
                        <th>Deadline</th>
                        <th class="no-print"></th>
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
                                <small class="muted"><?php echo m1h(date("M d, Y", strtotime($row["created_at"])));?></small>
                            </td>

                            <td>
                                <?php echo m1h($row["subject"]);?>
                                <br>
                                <small class="muted"><?php echo m1h($row["category_name"] ?? "No category");?></small>
                            </td>

                            <td>
                                <?php
                                    if($row["department_name"] === null){
                                        echo '<span class="mark waiting">Not assigned</span>';
                                    }else{
                                        echo m1h($row["department_name"]);

                                        if($row["personnel_name"] !== null){
                                            echo '<br><small class="muted">' . m1h($row["personnel_name"]) . '</small>';
                                        }
                                    }
                                ?>
                            </td>

                            <td>
                                <span class="status <?php echo m1h(strtolower(str_replace(" ", "-", $row["status"])));?>">
                                    <?php echo m1h($row["status"]);?>
                                </span>

                                <?php
                                    if($row["first_response_at"] === null){
                                ?>
                                    <br>
                                    <small class="mark late">No reply yet</small>
                                <?php
                                    }
                                ?>
                            </td>

                            <td><?php echo m1h(m5_hours($row["age_hours"]));?></td>

                            <td>
                                <?php
                                    if($row["deadline_at"] === null){
                                        echo '<span class="muted">None set</span>';
                                    }elseif($row["is_overdue"]){
                                        echo '<span class="mark late">'
                                           . m1h(m5_hours($row["past_deadline_hours"]))
                                           . ' late</span>';
                                    }else{
                                        echo m1h(date("M d, Y", strtotime($row["deadline_at"])));
                                    }
                                ?>
                            </td>

                            <td class="no-print">
                                <a class="btn btn-small" href="view_complaint.php?id=<?php echo m1h($row["id"]);?>">Open</a>
                            </td>
                        </tr>
                    <?php
                        }
                    ?>
                </tbody>
            </table>
        </div>

        <p class="muted"><?php echo m1h(count($rows));?> complaint<?php if(count($rows) !== 1){ echo "s"; } ?> waiting.</p>
    <?php
        }
    ?>

<?php require_once "../includes/footer.php"; ?>