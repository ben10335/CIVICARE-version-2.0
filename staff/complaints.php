<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";

    $auth = new Auth($pdo);
    $auth->require_role(Auth::STAFF_ROLES);

    $complaints = new Complaints($pdo);
    $message = "";
    $message_type = "error";

    $user = $auth->user();

    if(isset($_GET["msg"]) && $_GET["msg"] === "not_found"){
        $message = "Complaint not found, or you are not allowed to open it.";
    }

    $statuses = ["Pending", "Under Investigation", "Action Taken", "Resolved", "Rejected"];

    // Statuses where the complaint is finished.
    $closed_statuses = ["Resolved", "Rejected"];

    $status = trim($_GET["status"] ?? "");

    // Any other value means "show all".
    if(!in_array($status, $statuses)){
        $status = "";
    }

    $rows = [];

    try{
        // Each role sees a different list.
        if($user["role"] === "system_admin" || $user["role"] === "lgu_admin"){
            $rows = $complaints->show_complaints($status);
        }elseif($user["role"] === "dept_head"){
            $rows = $complaints->show_department_complaints($user["department_id"], $status);
        }else{
            $rows = $complaints->show_personnel_complaints($user["id"], $status);
        }
    }catch(PDOException $e){
        error_log("Complaint list error: " . $e->getMessage());
        $message = "Unable to load complaints.";
    }

    $now = date("Y-m-d H:i:s");

    $page_title = "Complaints";
    require_once "../includes/header.php";
?>

    <h1>Complaints</h1>

    <p class="muted">
        <?php
            if($user["role"] === "dept_head"){
                echo "Showing complaints assigned to your department.";
            }elseif($user["role"] === "personnel"){
                echo "Showing complaints assigned to you.";
            }else{
                echo "Showing all complaints.";
            }
        ?>
    </p>

    <section class="card">
        <form method="GET">
            <div class="form-group">
                <label for="status">Status</label>
                <select id="status" name="status">
                    <option value="">All</option>
                    <?php
                        foreach($statuses as $type){
                    ?>
                        <option value="<?php echo htmlspecialchars($type);?>" <?php if($status === $type){ echo "selected"; } ?>>
                            <?php echo htmlspecialchars($type);?>
                        </option>
                    <?php
                        }
                    ?>
                </select>
            </div>

            <button class="btn btn-primary">Filter</button>
        </form>
    </section>

    <div class="table-wrap">
        <table>
            <tr>
                <th>Reference No.</th>
                <th>Subject</th>
                <th>Category</th>
                <th>Department</th>
                <th>Personnel</th>
                <th>Priority</th>
                <th>Deadline</th>
                <th>Status</th>
                <th>Action</th>
            </tr>
            <?php
                if(count($rows) === 0){
            ?>
                <tr>
                    <td colspan="9">No complaints found.</td>
                </tr>
            <?php
                }

                foreach($rows as $row){
            ?>
                <tr>
                    <td><?php echo htmlspecialchars($row["reference_no"]);?></td>
                    <td><?php echo htmlspecialchars($row["subject"]);?></td>
                    <td><?php echo htmlspecialchars($row["category_name"]);?></td>
                    <td><?php echo htmlspecialchars($row["department_name"] ?? "Not assigned");?></td>
                    <td>
                        <?php
                            if($row["personnel_first_name"] === null){
                                echo "Not assigned";
                            }else{
                                echo htmlspecialchars($row["personnel_first_name"] . " " . $row["personnel_last_name"]);
                            }
                        ?>
                    </td>
                    <td><?php echo htmlspecialchars($row["priority"] ?? "Not set");?></td>
                    <td>
                        <?php
                            if($row["deadline_at"] === null){
                                echo "Not set";
                            }else{
                                echo htmlspecialchars(date("M j, Y", strtotime($row["deadline_at"])));

                                // Past the deadline and still not finished.
                                if($row["deadline_at"] < $now && !in_array($row["status"], $closed_statuses)){
                                    echo " <strong>(Overdue)</strong>";
                                }
                            }
                        ?>
                    </td>
                    <td><?php echo htmlspecialchars($row["status"]);?></td>
                    <td><a href="view_complaint.php?id=<?php echo htmlspecialchars($row["id"]);?>">View</a></td>
                </tr>
            <?php
                }
            ?>
        </table>
    </div>

<?php require_once "../includes/footer.php"; ?>
