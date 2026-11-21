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
        $summary       = $reports->summary($date_from, $date_to, $department_id);
        $categories    = $reports->by_category($date_from, $date_to, $department_id);
        $by_department = $reports->by_department($date_from, $date_to);
        $by_status     = $reports->by_status($date_from, $date_to, $department_id);
    }catch(PDOException $e){
        error_log("Reports error: " . $e->getMessage());
        $message = "The report could not be built.";
    }

    // The widest bar in each table is the one every other bar is
    // measured against, so a small table still reads clearly.
    $top_category = 0;

    foreach($categories as $row){
        if((int) $row["total"] > $top_category){
            $top_category = (int) $row["total"];
        }
    }

    $status_total = array_sum($by_status);

    $page_title = "Reports and Analytics";
    require_once "../includes/header.php";
?>

    <a class="back-link" href="<?php echo BASE_URL;?>staff/dashboard.php">&larr; Back to Home</a>

    <div class="page-intro">
        <p class="eyebrow">Monitor service</p>
        <h1>Reports and analytics</h1>
        <p>Complaint counts and resolution rates, by category and by department.</p>
    </div>

    <!-- ======================================
         HEADLINE NUMBERS
    ====================================== -->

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

    <!-- ======================================
         FILTERS
    ====================================== -->

    <section class="card">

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
                    <label for="date_from">Reported from</label>
                    <input type="date" id="date_from" name="date_from" value="<?php echo m1h($date_from);?>">
                </div>

                <div class="form-group">
                    <label for="date_to">Reported to</label>
                    <input type="date" id="date_to" name="date_to" value="<?php echo m1h($date_to);?>">
                </div>

                <div class="filter-buttons">

                    <button class="btn btn-primary btn-icon" title="Apply filters" aria-label="Apply filters">
                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M3 5h18l-7 8v6l-4 2v-8z"/>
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

    <!-- ======================================
         WHERE COMPLAINTS STAND
    ====================================== -->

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

    <!-- ======================================
         BY CATEGORY
    ====================================== -->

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

    <!-- ======================================
         BY DEPARTMENT
    ====================================== -->

    <div class="section-heading">
        <h2>By department</h2>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Department</th>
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
                    <tr><td colspan="7" class="muted">There are no active departments yet.</td></tr>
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