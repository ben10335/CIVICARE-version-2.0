<?php
    require_once "../dbconn.php";
    require_once "../civicare_functions.php";
    require_once "../classes/Reports.php";
    require_once "../classes/ServiceMonitoring.php";

    $auth = new Auth($pdo);
    $auth->require_role(["system_admin", "lgu_admin"]);

    // Every one of these downloads is barangay information, summaries
    // included, so the System Administrator is refused before a single
    // row is read. This runs before the report name is even checked, so
    // no download, no header, and no partial file is ever produced.
    $policy = new RolePolicy($pdo);

    $user = $auth->user();

    if(!$policy->can_view_reports($user["role"])){
        $policy->block_request($user["id"], "staff/export.php");
    }

    $reports = new Reports($pdo);
    $monitoring = new ServiceMonitoring($pdo);

    $report = trim($_GET["report"] ?? "");

    $allowed = ["reports", "monitoring", "performance", "satisfaction", "unresolved"];

    if(!in_array($report, $allowed, true)){
        header("Location: reports.php");
        exit();
    }

    $date_from     = trim($_GET["date_from"] ?? "");
    $date_to       = trim($_GET["date_to"] ?? "");
    $department_id = trim($_GET["department_id"] ?? "");
    $status        = trim($_GET["status"] ?? "");
    $min_days      = trim($_GET["min_days"] ?? "");
    $overdue_only  = isset($_GET["overdue"]);

    if($date_from !== "" && strtotime($date_from) === false){
        $date_from = "";
    }

    if($date_to !== "" && strtotime($date_to) === false){
        $date_to = "";
    }

    if($department_id !== "" && !filter_var($department_id, FILTER_VALIDATE_INT)){
        $department_id = "";
    }

    if(!in_array($status, ["Pending", "Under Investigation", "Action Taken", "Resolved", "Rejected"], true)){
        $status = "";
    }

    if(!in_array($min_days, ["3", "7", "14", "30"], true)){
        $min_days = "";
    }

    if($date_from !== "" && $date_to !== "" && strtotime($date_from) > strtotime($date_to)){
        $date_from = "";
        $date_to = "";
    }

    $lines = [];

    $range = "All dates";

    if($date_from !== "" && $date_to !== ""){
        $range = $date_from . " to " . $date_to;
    }elseif($date_from !== ""){
        $range = "From " . $date_from;
    }elseif($date_to !== ""){
        $range = "Up to " . $date_to;
    }

    try{
        if($report === "reports"){

            $title = "Reports and Analytics";

            $summary       = $reports->summary($date_from, $date_to, $department_id);
            $by_status     = $reports->by_status($date_from, $date_to, $department_id);
            $categories    = $reports->by_category($date_from, $date_to, $department_id);
            $by_department = $reports->by_department($date_from, $date_to);

            $lines[] = ["Summary"];
            $lines[] = ["Complaints", $summary["total"]];
            $lines[] = ["Resolved", $summary["resolved"]];
            $lines[] = ["Rejected", $summary["rejected"]];
            $lines[] = ["Still open", $summary["open_complaints"]];
            $lines[] = ["Resolution rate (%)", $summary["resolution_rate"]];
            $lines[] = ["Average resolution (hours)", $summary["avg_resolution_hours"]];
            $lines[] = [];

            $lines[] = ["Where complaints stand"];
            $lines[] = ["Status", "Complaints"];

            foreach($by_status as $status_name => $status_count){
                $lines[] = [$policy->csv_safe($status_name), $status_count];
            }

            $lines[] = [];

            $lines[] = ["By category"];
            $lines[] = ["Category", "Complaints", "Resolved", "Still open", "Rejected", "Resolution rate (%)", "Average resolution (hours)"];

            foreach($categories as $row){
                $lines[] = [
                    $policy->csv_safe($row["name"]), $row["total"], $row["resolved"], $row["open_complaints"],
                    $row["rejected"], $row["resolution_rate"], $row["avg_resolution_hours"]
                ];
            }

            $lines[] = [];

            $lines[] = ["By department"];
            $lines[] = ["Department", "Complaints", "Resolved", "Still open", "Rejected", "Resolution rate (%)", "Average resolution (hours)"];

            foreach($by_department as $row){
                $lines[] = [
                    $policy->csv_safe($row["name"]), $row["total"], $row["resolved"], $row["open_complaints"],
                    $row["rejected"], $row["resolution_rate"], $row["avg_resolution_hours"]
                ];
            }

        }elseif($report === "monitoring"){

            $title = "Service Monitoring";

            $summary = $monitoring->summary($department_id, $date_from, $date_to);
            $rows = $monitoring->show_monitoring($department_id, $status, $date_from, $date_to);

            $lines[] = ["Summary"];
            $lines[] = ["Complaints", $summary["total"]];
            $lines[] = ["Resolved", $summary["resolved"]];
            $lines[] = ["Still open", $summary["open_complaints"]];
            $lines[] = ["Past deadline", $summary["overdue"]];
            $lines[] = ["Average response (hours)", $summary["avg_response_hours"]];
            $lines[] = ["Average resolution (hours)", $summary["avg_resolution_hours"]];
            $lines[] = [];

            $lines[] = ["Complaint by complaint"];
            $lines[] = ["Reference", "Reported on", "Subject", "Category", "Department", "Staff member", "Status", "Response (hours)", "Resolution (hours)", "Age (hours)", "Deadline", "Past deadline"];

            foreach($rows as $row){
                $lines[] = [
                    $policy->csv_safe($row["reference_no"]),
                    date("Y-m-d", strtotime($row["created_at"])),
                    $policy->csv_safe($row["subject"]),
                    $policy->csv_safe($row["category_name"]),
                    $policy->csv_safe($row["department_name"]),
                    $policy->csv_safe($row["personnel_name"]),
                    $row["status"],
                    $row["response_hours"],
                    $row["resolution_hours"],
                    $row["age_hours"],
                    $row["deadline_at"],
                    $row["is_overdue"] ? "Yes" : "No"
                ];
            }

        }elseif($report === "performance"){

            $title = "Department Performance";

            $rows = $monitoring->show_department_performance($date_from, $date_to);

            $lines[] = ["Department", "Complaints", "Resolved", "Still open", "Past deadline", "Resolution rate (%)", "Average response (hours)", "Average resolution (hours)", "On time (%)"];

            foreach($rows as $row){
                $lines[] = [
                    $policy->csv_safe($row["name"]), $row["total"], $row["resolved"], $row["open_complaints"],
                    $row["overdue"], $row["resolution_rate"], $row["avg_response_hours"],
                    $row["avg_resolution_hours"], $row["on_time_rate"]
                ];
            }

        }elseif($report === "satisfaction"){

            $title = "Resident Satisfaction";

            $summary = $reports->satisfaction_summary($date_from, $date_to);
            $by_department = $reports->satisfaction_by_department($date_from, $date_to);
            $comments = $reports->recent_comments(10);

            $lines[] = ["Summary"];
            $lines[] = ["Responses", $summary["responses"]];
            $lines[] = ["Overall", $summary["overall"]];
            $lines[] = ["Timeliness", $summary["timeliness"]];
            $lines[] = ["Courtesy", $summary["courtesy"]];
            $lines[] = ["Quality", $summary["quality"]];
            $lines[] = ["Satisfied (4 or 5)", $summary["satisfied"]];
            $lines[] = ["Unhappy (1 or 2)", $summary["unhappy"]];
            $lines[] = [];

            $lines[] = ["By department"];
            $lines[] = ["Department", "Responses", "Overall", "Timeliness", "Courtesy", "Quality"];

            foreach($by_department as $row){
                $lines[] = [
                    $policy->csv_safe($row["name"]), $row["responses"], $row["overall"],
                    $row["timeliness"], $row["courtesy"], $row["quality"]
                ];
            }

            $lines[] = [];

            $lines[] = ["What residents wrote"];
            $lines[] = ["Date", "Reference", "Department", "Overall", "Comment"];

            foreach($comments as $row){
                $lines[] = [
                    date("Y-m-d", strtotime($row["created_at"])),
                    $policy->csv_safe($row["reference_no"]),
                    $policy->csv_safe($row["department_name"]),
                    $row["rating_overall"],
                    $policy->csv_safe($row["comment"])
                ];
            }

        }else{

            $title = "Unresolved Complaints";

            $summary = $monitoring->unresolved_summary($department_id);
            $rows = $monitoring->show_unresolved($department_id, $overdue_only, $min_days);

            $lines[] = ["Summary"];
            $lines[] = ["Still open", $summary["total"]];
            $lines[] = ["Past deadline", $summary["overdue"]];
            $lines[] = ["No reply yet", $summary["no_response_yet"]];
            $lines[] = ["Not assigned", $summary["unassigned"]];
            $lines[] = ["Over a week old", $summary["over_a_week"]];
            $lines[] = [];

            $lines[] = ["Oldest first"];
            $lines[] = ["Reference", "Reported on", "Subject", "Category", "Department", "Staff member", "Status", "Waiting (hours)", "Deadline", "Past deadline"];

            foreach($rows as $row){
                $lines[] = [
                    $policy->csv_safe($row["reference_no"]),
                    date("Y-m-d", strtotime($row["created_at"])),
                    $policy->csv_safe($row["subject"]),
                    $policy->csv_safe($row["category_name"]),
                    $policy->csv_safe($row["department_name"]),
                    $policy->csv_safe($row["personnel_name"]),
                    $row["status"],
                    $row["age_hours"],
                    $row["deadline_at"],
                    $row["is_overdue"] ? "Yes" : "No"
                ];
            }
        }
    }catch(PDOException $e){
        error_log("Report download error: " . $e->getMessage());
        header("Location: " . $report . ".php");
        exit();
    }

    $settings = new SystemSettings($pdo);
    $lgu_name = $settings->get("lgu_name", "");

    $logs = new ActivityLogs($pdo);
    $logs->insert_data($auth->user()["id"], "report_downloaded", "reports", null, $title . " downloaded as CSV");

    $file_name = "civicare-" . $report . "-" . date("Y-m-d") . ".csv";

    header("Content-Type: text/csv; charset=utf-8");
    header("Content-Disposition: attachment; filename=\"" . $file_name . "\"");
    header("Pragma: no-cache");
    header("Expires: 0");

    $out = fopen("php://output", "w");

    fwrite($out, "\xEF\xBB\xBF");

    fputcsv($out, [$title]);
    fputcsv($out, [$policy->csv_safe($lgu_name)]);
    fputcsv($out, ["Date range", $range]);
    fputcsv($out, ["Downloaded on", date("Y-m-d H:i")]);
    fputcsv($out, []);

    foreach($lines as $line){
        fputcsv($out, $line);
    }

    fclose($out);
    exit();
