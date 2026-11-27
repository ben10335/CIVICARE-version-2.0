<?php

    // =================================================================
    // ServiceMonitoring.php  -  Module 6 (Member 5)
    //
    // How the times are measured, in one place so every page agrees:
    //   response time   = created_at  ->  first_response_at
    //   resolution time = created_at  ->  resolved_at
    //   overdue         = deadline_at has passed and the complaint is
    //                     still not Resolved or Rejected
    //
    // Rejected complaints are left out of the averages. They were never
    // worked on, so counting them would make a department look fast.
    // =================================================================

    class ServiceMonitoring{

        private $pdo;

        public function __construct(PDO $pdo){
            $this->pdo = $pdo;
        }

        // The statuses a complaint can still be waiting in.
        public function open_statuses(){
            return ["Pending", "Under Investigation", "Action Taken"];
        }

        // Departments, for the filter drop-downs.
        public function show_departments(){

            $sql = "SELECT id, name
                    FROM departments
                    WHERE is_active = 1
                    ORDER BY name";

            return $this->pdo->query($sql)->fetchAll();
        }

        // -------------------------------------------------------------
        // Builds the WHERE part shared by every query on this page set.
        // Returns the SQL text and the values to bind with it.
        // -------------------------------------------------------------
        private function filters($department_id, $date_from, $date_to){

            $sql = "";
            $values = [];

            if($department_id !== ""){
                $sql = $sql . " AND c.department_id = ?";
                $values[] = $department_id;
            }

            if($date_from !== ""){
                $sql = $sql . " AND c.created_at >= ?";
                $values[] = $date_from . " 00:00:00";
            }

            if($date_to !== ""){
                $sql = $sql . " AND c.created_at <= ?";
                $values[] = $date_to . " 23:59:59";
            }

            return ["sql" => $sql, "values" => $values];
        }

        // =============================================================
        // SUMMARY NUMBERS
        // The cards at the top of the monitoring page.
        // =============================================================

        public function summary($department_id = "", $date_from = "", $date_to = ""){

            $filter = $this->filters($department_id, $date_from, $date_to);

            $sql = "SELECT
                        COUNT(*) AS total,

                        SUM(c.status = 'Resolved') AS resolved,

                        SUM(c.status IN ('Pending', 'Under Investigation', 'Action Taken'))
                            AS open_complaints,

                        SUM(
                            c.deadline_at IS NOT NULL
                            AND c.deadline_at < NOW()
                            AND c.status NOT IN ('Resolved', 'Rejected')
                        ) AS overdue,

                        AVG(
                            CASE WHEN c.first_response_at IS NOT NULL
                                 THEN TIMESTAMPDIFF(HOUR, c.created_at, c.first_response_at)
                            END
                        ) AS avg_response_hours,

                        AVG(
                            CASE WHEN c.status = 'Resolved' AND c.resolved_at IS NOT NULL
                                 THEN TIMESTAMPDIFF(HOUR, c.created_at, c.resolved_at)
                            END
                        ) AS avg_resolution_hours

                    FROM complaints c
                    WHERE 1 = 1" . $filter["sql"];

            $statement = $this->pdo->prepare($sql);
            $statement->execute($filter["values"]);

            $row = $statement->fetch();

            // An empty table gives NULLs. Turn them into zeroes so the
            // page never prints a blank card.
            return [
                "total"                => (int) ($row["total"] ?? 0),
                "resolved"             => (int) ($row["resolved"] ?? 0),
                "open_complaints"      => (int) ($row["open_complaints"] ?? 0),
                "overdue"              => (int) ($row["overdue"] ?? 0),
                "avg_response_hours"   => $row["avg_response_hours"],
                "avg_resolution_hours" => $row["avg_resolution_hours"]
            ];
        }

        // =============================================================
        // PER COMPLAINT
        // One row for each complaint, with both times worked out.
        // =============================================================

        public function show_monitoring($department_id = "", $status = "", $date_from = "", $date_to = ""){

            $filter = $this->filters($department_id, $date_from, $date_to);

            $sql = "SELECT
                        c.id,
                        c.reference_no,
                        c.subject,
                        c.status,
                        c.priority,
                        c.created_at,
                        c.first_response_at,
                        c.resolved_at,
                        c.deadline_at,

                        d.name AS department_name,
                        cat.name AS category_name,

                        CONCAT(p.first_name, ' ', p.last_name) AS personnel_name,

                        TIMESTAMPDIFF(HOUR, c.created_at, c.first_response_at)
                            AS response_hours,

                        TIMESTAMPDIFF(HOUR, c.created_at, c.resolved_at)
                            AS resolution_hours,

                        -- How long it has been waiting, for ones still open
                        TIMESTAMPDIFF(HOUR, c.created_at, NOW())
                            AS age_hours,

                        (
                            c.deadline_at IS NOT NULL
                            AND c.deadline_at < NOW()
                            AND c.status NOT IN ('Resolved', 'Rejected')
                        ) AS is_overdue

                    FROM complaints c
                    LEFT JOIN departments d ON d.id = c.department_id
                    LEFT JOIN complaint_categories cat ON cat.id = c.category_id
                    LEFT JOIN users p ON p.id = c.assigned_personnel_id
                    WHERE 1 = 1" . $filter["sql"];

            $values = $filter["values"];

            if($status !== ""){
                $sql = $sql . " AND c.status = ?";
                $values[] = $status;
            }

            // Oldest at the top, so the longest-running concerns are
            // the first thing read.
            $sql = $sql . " ORDER BY c.created_at ASC";

            $statement = $this->pdo->prepare($sql);
            $statement->execute($values);

            return $statement->fetchAll();
        }

        // =============================================================
        // PER DEPARTMENT
        // The performance table. One row for each department.
        // =============================================================

        public function show_department_performance($date_from = "", $date_to = ""){

            $filter = $this->filters("", $date_from, $date_to);

            $sql = "SELECT
                        d.id,
                        d.name,

                        COUNT(c.id) AS total,

                        SUM(c.status = 'Resolved') AS resolved,

                        SUM(c.status IN ('Pending', 'Under Investigation', 'Action Taken'))
                            AS open_complaints,

                        SUM(c.status = 'Rejected') AS rejected,

                        SUM(
                            c.deadline_at IS NOT NULL
                            AND c.deadline_at < NOW()
                            AND c.status NOT IN ('Resolved', 'Rejected')
                        ) AS overdue,

                        -- Resolved out of everything that was not rejected
                        ROUND(
                            SUM(c.status = 'Resolved') * 100.0
                            / NULLIF(SUM(c.status <> 'Rejected'), 0)
                        , 1) AS resolution_rate,

                        AVG(
                            CASE WHEN c.first_response_at IS NOT NULL
                                 THEN TIMESTAMPDIFF(HOUR, c.created_at, c.first_response_at)
                            END
                        ) AS avg_response_hours,

                        AVG(
                            CASE WHEN c.status = 'Resolved' AND c.resolved_at IS NOT NULL
                                 THEN TIMESTAMPDIFF(HOUR, c.created_at, c.resolved_at)
                            END
                        ) AS avg_resolution_hours,

                        -- Resolved on or before the deadline
                        ROUND(
                            SUM(
                                c.status = 'Resolved'
                                AND c.deadline_at IS NOT NULL
                                AND c.resolved_at <= c.deadline_at
                            ) * 100.0
                            / NULLIF(SUM(c.status = 'Resolved' AND c.deadline_at IS NOT NULL), 0)
                        , 1) AS on_time_rate

                    FROM departments d
                    LEFT JOIN complaints c
                        -- The date filter belongs in the JOIN, not the WHERE,
                        -- so a department with no complaints still shows a row.
                        ON c.department_id = d.id" . $filter["sql"] . "
                    WHERE d.is_active = 1
                    GROUP BY d.id, d.name
                    ORDER BY d.name";

            $statement = $this->pdo->prepare($sql);
            $statement->execute($filter["values"]);

            return $statement->fetchAll();
        }

        // =============================================================
        // UNRESOLVED
        // Everything still waiting, oldest first.
        // =============================================================

        public function show_unresolved($department_id = "", $overdue_only = false, $min_days = ""){

            $sql = "SELECT
                        c.id,
                        c.reference_no,
                        c.subject,
                        c.status,
                        c.priority,
                        c.created_at,
                        c.first_response_at,
                        c.deadline_at,

                        d.name AS department_name,
                        cat.name AS category_name,

                        CONCAT(p.first_name, ' ', p.last_name) AS personnel_name,

                        TIMESTAMPDIFF(HOUR, c.created_at, NOW()) AS age_hours,

                        -- Hours past the deadline. Negative means time left.
                        TIMESTAMPDIFF(HOUR, c.deadline_at, NOW()) AS past_deadline_hours,

                        (
                            c.deadline_at IS NOT NULL
                            AND c.deadline_at < NOW()
                        ) AS is_overdue

                    FROM complaints c
                    LEFT JOIN departments d ON d.id = c.department_id
                    LEFT JOIN complaint_categories cat ON cat.id = c.category_id
                    LEFT JOIN users p ON p.id = c.assigned_personnel_id
                    WHERE c.status IN ('Pending', 'Under Investigation', 'Action Taken')";

            $values = [];

            if($department_id !== ""){
                $sql = $sql . " AND c.department_id = ?";
                $values[] = $department_id;
            }

            if($overdue_only){
                $sql = $sql . " AND c.deadline_at IS NOT NULL AND c.deadline_at < NOW()";
            }

            if($min_days !== ""){
                $sql = $sql . " AND c.created_at <= DATE_SUB(NOW(), INTERVAL ? DAY)";
                $values[] = (int) $min_days;
            }

            // Oldest at the top: those are the ones to chase first.
            $sql = $sql . " ORDER BY c.created_at ASC";

            $statement = $this->pdo->prepare($sql);
            $statement->execute($values);

            return $statement->fetchAll();
        }

        // =============================================================
        // UNRESOLVED, COUNTED INSTEAD OF LISTED
        //
        // The same complaints as show_unresolved, but counted by group.
        // Nothing here names a resident, repeats what they wrote, or
        // says where they live, so the System Administrator can watch
        // the backlog without reading anybody's complaint.
        // =============================================================

        public function unresolved_by_department($department_id = "", $overdue_only = false, $min_days = ""){

            $sql = "SELECT
                        COALESCE(d.name, 'Not assigned yet') AS name,
                        COUNT(*) AS total,

                        SUM(c.deadline_at IS NOT NULL AND c.deadline_at < NOW())
                            AS overdue,

                        SUM(c.first_response_at IS NULL) AS no_response_yet,

                        ROUND(AVG(TIMESTAMPDIFF(HOUR, c.created_at, NOW())), 0)
                            AS avg_waiting_hours

                    FROM complaints c
                    LEFT JOIN departments d ON d.id = c.department_id
                    WHERE c.status IN ('Pending', 'Under Investigation', 'Action Taken')";

            $values = [];

            if($department_id !== ""){
                $sql = $sql . " AND c.department_id = ?";
                $values[] = $department_id;
            }

            if($overdue_only){
                $sql = $sql . " AND c.deadline_at IS NOT NULL AND c.deadline_at < NOW()";
            }

            if($min_days !== ""){
                $sql = $sql . " AND c.created_at <= DATE_SUB(NOW(), INTERVAL ? DAY)";
                $values[] = (int) $min_days;
            }

            $sql = $sql . " GROUP BY name ORDER BY total DESC, name ASC";

            $statement = $this->pdo->prepare($sql);
            $statement->execute($values);

            return $statement->fetchAll();
        }

        public function unresolved_by_category($department_id = "", $overdue_only = false, $min_days = ""){

            $sql = "SELECT
                        COALESCE(cat.name, 'No category') AS name,
                        COUNT(*) AS total,

                        SUM(c.deadline_at IS NOT NULL AND c.deadline_at < NOW())
                            AS overdue,

                        ROUND(AVG(TIMESTAMPDIFF(HOUR, c.created_at, NOW())), 0)
                            AS avg_waiting_hours

                    FROM complaints c
                    LEFT JOIN complaint_categories cat ON cat.id = c.category_id
                    WHERE c.status IN ('Pending', 'Under Investigation', 'Action Taken')";

            $values = [];

            if($department_id !== ""){
                $sql = $sql . " AND c.department_id = ?";
                $values[] = $department_id;
            }

            if($overdue_only){
                $sql = $sql . " AND c.deadline_at IS NOT NULL AND c.deadline_at < NOW()";
            }

            if($min_days !== ""){
                $sql = $sql . " AND c.created_at <= DATE_SUB(NOW(), INTERVAL ? DAY)";
                $values[] = (int) $min_days;
            }

            $sql = $sql . " GROUP BY name ORDER BY total DESC, name ASC";

            $statement = $this->pdo->prepare($sql);
            $statement->execute($values);

            return $statement->fetchAll();
        }

        // How long the open complaints have been waiting, in bands.
        public function unresolved_by_waiting($department_id = "", $overdue_only = false, $min_days = ""){

            $sql = "SELECT
                        CASE
                            WHEN TIMESTAMPDIFF(DAY, c.created_at, NOW()) < 3  THEN 'Under 3 days'
                            WHEN TIMESTAMPDIFF(DAY, c.created_at, NOW()) < 7  THEN '3 to 6 days'
                            WHEN TIMESTAMPDIFF(DAY, c.created_at, NOW()) < 14 THEN '1 to 2 weeks'
                            WHEN TIMESTAMPDIFF(DAY, c.created_at, NOW()) < 30 THEN '2 to 4 weeks'
                            ELSE 'Over a month'
                        END AS name,

                        MIN(TIMESTAMPDIFF(DAY, c.created_at, NOW())) AS sort_days,

                        COUNT(*) AS total,

                        SUM(c.deadline_at IS NOT NULL AND c.deadline_at < NOW())
                            AS overdue

                    FROM complaints c
                    WHERE c.status IN ('Pending', 'Under Investigation', 'Action Taken')";

            $values = [];

            if($department_id !== ""){
                $sql = $sql . " AND c.department_id = ?";
                $values[] = $department_id;
            }

            if($overdue_only){
                $sql = $sql . " AND c.deadline_at IS NOT NULL AND c.deadline_at < NOW()";
            }

            if($min_days !== ""){
                $sql = $sql . " AND c.created_at <= DATE_SUB(NOW(), INTERVAL ? DAY)";
                $values[] = (int) $min_days;
            }

            $sql = $sql . " GROUP BY name ORDER BY sort_days ASC";

            $statement = $this->pdo->prepare($sql);
            $statement->execute($values);

            return $statement->fetchAll();
        }

        // Counts for the cards on the unresolved page.
        public function unresolved_summary($department_id = ""){

            $sql = "SELECT
                        COUNT(*) AS total,

                        SUM(c.deadline_at IS NOT NULL AND c.deadline_at < NOW())
                            AS overdue,

                        SUM(c.first_response_at IS NULL) AS no_response_yet,

                        SUM(c.department_id IS NULL) AS unassigned,

                        SUM(TIMESTAMPDIFF(DAY, c.created_at, NOW()) >= 7)
                            AS over_a_week

                    FROM complaints c
                    WHERE c.status IN ('Pending', 'Under Investigation', 'Action Taken')";

            $values = [];

            if($department_id !== ""){
                $sql = $sql . " AND c.department_id = ?";
                $values[] = $department_id;
            }

            $statement = $this->pdo->prepare($sql);
            $statement->execute($values);

            $row = $statement->fetch();

            return [
                "total"           => (int) ($row["total"] ?? 0),
                "overdue"         => (int) ($row["overdue"] ?? 0),
                "no_response_yet" => (int) ($row["no_response_yet"] ?? 0),
                "unassigned"      => (int) ($row["unassigned"] ?? 0),
                "over_a_week"     => (int) ($row["over_a_week"] ?? 0)
            ];
        }
    }


    // -----------------------------------------------------------------
    // Turns a number of hours into something a person can read:
    // 5 -> "5h",  30 -> "1d 6h",  NULL -> "Not yet".
    // -----------------------------------------------------------------
    if(!function_exists("m5_hours")){

        function m5_hours($hours, $empty = "Not yet"){

            if($hours === null || $hours === ""){
                return $empty;
            }

            $hours = (int) round($hours);

            if($hours < 1){
                return "Under an hour";
            }

            if($hours < 24){
                return $hours . "h";
            }

            $days = intdiv($hours, 24);
            $rest = $hours % 24;

            if($rest === 0){
                return $days . "d";
            }

            return $days . "d " . $rest . "h";
        }
    }