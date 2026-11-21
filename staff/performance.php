<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";
    require_once "../classes/ServiceMonitoring.php";

    $auth = new Auth($pdo);
    $auth->require_role(["system_admin", "lgu_admin"]);

    $monitoring = new ServiceMonitoring($pdo);
    $message = "";
    $message_type = "error";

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

    $rows = [];

    try{
        $rows = $monitoring->show_department_performance($date_from, $date_to);
    }catch(PDOException $e){
        error_log("Department performance error: " . $e->getMessage());
        $message = "The performance figures could not be loaded.";
    }

    // Work out the barangay-wide totals from the same rows, so the
    // summary can never disagree with the table below it.
    $all_total = 0;
    $all_resolved = 0;
    $all_overdue = 0;

    foreach($rows as $row){
        $all_total = $all_total + (int) $row["total"];
        $all_resolved = $all_resolved + (int) $row["resolved"];
        $all_overdue = $all_overdue + (int) $row["overdue"];
    }

    $page_title = "Department Performance";
    require_once "../includes/header.php";
?>

    <a class="back-link" href="<?php echo BASE_URL;?>staff/dashboard.php">&larr; Back to Home</a>

    <div class="page-intro">
        <p class="eyebrow">Monitor service</p>
        <h1>Department performance</h1>
        <p>How each department is doing on the complaints sent to it.</p>
    </div>

    <div class="stat-grid">

        <div class="stat-card">
            <p class="stat-label">Departments</p>
            <p class="stat-value"><?php echo m1h(count($rows));?></p>
            <p class="stat-note">Active right now</p>
        </div>

        <div class="stat-card">
            <p class="stat-label">Complaints handled</p>
            <p class="stat-value"><?php echo m1h($all_total);?></p>
            <p class="stat-note">Across every department</p>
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

    <!-- ======================================
         DATE RANGE
    ====================================== -->

    <section class="card">

        <form method="GET">

            <div class="filter-grid">

                <div class="form-group">
                    <label for="date_from">Reported from</label>
                    <input type="date" id="date_from" name="date_from" value="<?php echo m1h($date_from);?>">
                </div>

                <div class="form-group">
                    <label for="date_to">Reported to</label>
                    <input type="date" id="date_to" name="date_to" value="<?php echo m1h($date_to);?>">
                </div>

            </div>

            <div class="button-row filter-actions">
                <button class="btn btn-primary">Apply dates</button>
                <a href="performance.php" class="btn">Clear</a>
            </div>

        </form>

    </section>

    <!-- ======================================
         PERFORMANCE TABLE
    ====================================== -->

    <div class="section-heading">
        <h2>By department</h2>
    </div>

    <?php
        if(count($rows) === 0){
    ?>
        <section class="card">
            <p class="muted">There are no active departments yet.</p>
        </section>
    <?php
        }else{
    ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Department</th>
                        <th class="num">Complaints</th>
                        <th class="num">Resolved</th>
                        <th class="num">Still open</th>
                        <th class="num">Past deadline</th>
                        <th>Resolution rate</th>
                        <th class="num">Avg response</th>
                        <th class="num">Avg resolution</th>
                        <th class="num">On time</th>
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

                            <td class="num"><?php echo m1h($row["total"]);?></td>

                            <td class="num"><?php echo m1h($row["resolved"]);?></td>

                            <td class="num"><?php echo m1h($row["open_complaints"]);?></td>

                            <td class="num">
                                <?php
                                    if((int) $row["overdue"] > 0){
                                        echo '<span class="mark late">' . m1h($row["overdue"]) . '</span>';
                                    }else{
                                        echo "0";
                                    }
                                ?>
                            </td>

                            <td>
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

                            <td class="num"><?php echo m1h(m5_hours($row["avg_response_hours"], "—"));?></td>

                            <td class="num"><?php echo m1h(m5_hours($row["avg_resolution_hours"], "—"));?></td>

                            <td class="num">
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

        <section class="card">
            <h2>How these are worked out</h2>
            <p class="muted">
                Response time runs from the moment a resident reports a concern
                to the first action by a staff member. Resolution time runs from
                the report to the moment the status became Resolved.
            </p>
            <p class="muted">
                The resolution rate leaves out rejected complaints, because those
                were never worked on. "On time" counts resolved complaints that
                were closed on or before their deadline.
            </p>
        </section>
    <?php
        }
    ?>

<?php require_once "../includes/footer.php"; ?>