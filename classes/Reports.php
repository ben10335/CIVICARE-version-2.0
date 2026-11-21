<?php

    // =================================================================
    // Reports.php  -  Module 8 (Member 5)
    //
    // Counting and averaging for the report pages. Nothing here changes
    // a record; every method only reads.
    //
    // Two things worth knowing before reading the queries:
    //   - Rejected complaints are left out of resolution rates. They
    //     were never worked on, so counting them would flatter a
    //     department that rejects a lot.
    //   - Feedback comes in two kinds. 'Complaint' feedback is tied to
    //     one complaint, so its department is read through that
    //     complaint. 'Service' feedback names a department straight
    //     away. COALESCE puts the two together.
    // =================================================================

    class Reports{

        private $pdo;

        public function __construct(PDO $pdo){
            $this->pdo = $pdo;
        }

        // -------------------------------------------------------------
        // The date range shared by every query, built once.
        // $column is the table column the dates are measured against.
        // -------------------------------------------------------------
        private function dates($date_from, $date_to, $column){

            $sql = "";
            $values = [];

            if($date_from !== ""){
                $sql = $sql . " AND " . $column . " >= ?";
                $values[] = $date_from . " 00:00:00";
            }

            if($date_to !== ""){
                $sql = $sql . " AND " . $column . " <= ?";
                $values[] = $date_to . " 23:59:59";
            }

            return ["sql" => $sql, "values" => $values];
        }

        public function show_departments(){

            $sql = "SELECT id, name
                    FROM departments
                    WHERE is_active = 1
                    ORDER BY name";

            return $this->pdo->query($sql)->fetchAll();
        }

        // =============================================================
        // HEADLINE NUMBERS
        // =============================================================

        public function summary($date_from = "", $date_to = "", $department_id = ""){

            $range = $this->dates($date_from, $date_to, "c.created_at");

            $sql = "SELECT
                        COUNT(*) AS total,
                        SUM(c.status = 'Resolved') AS resolved,
                        SUM(c.status = 'Rejected') AS rejected,
                        SUM(c.status IN ('Pending', 'Under Investigation', 'Action Taken'))
                            AS open_complaints,

                        ROUND(
                            SUM(c.status = 'Resolved') * 100.0
                            / NULLIF(SUM(c.status <> 'Rejected'), 0)
                        , 1) AS resolution_rate,

                        AVG(
                            CASE WHEN c.status = 'Resolved' AND c.resolved_at IS NOT NULL
                                 THEN TIMESTAMPDIFF(HOUR, c.created_at, c.resolved_at)
                            END
                        ) AS avg_resolution_hours

                    FROM complaints c
                    WHERE 1 = 1" . $range["sql"];

            $values = $range["values"];

            if($department_id !== ""){
                $sql = $sql . " AND c.department_id = ?";
                $values[] = $department_id;
            }

            $statement = $this->pdo->prepare($sql);
            $statement->execute($values);

            $row = $statement->fetch();

            return [
                "total"                => (int) ($row["total"] ?? 0),
                "resolved"             => (int) ($row["resolved"] ?? 0),
                "rejected"             => (int) ($row["rejected"] ?? 0),
                "open_complaints"      => (int) ($row["open_complaints"] ?? 0),
                "resolution_rate"      => $row["resolution_rate"] ?? null,
                "avg_resolution_hours" => $row["avg_resolution_hours"] ?? null
            ];
        }

        // =============================================================
        // BY CATEGORY
        // Which concerns residents report most, and how they end.
        // =============================================================

        public function by_category($date_from = "", $date_to = "", $department_id = ""){

            $range = $this->dates($date_from, $date_to, "c.created_at");

            $join_sql = $range["sql"];
            $values = $range["values"];

            if($department_id !== ""){
                $join_sql = $join_sql . " AND c.department_id = ?";
                $values[] = $department_id;
            }

            // The filters sit in the JOIN so a category with no
            // complaints in the range still appears, showing a zero.
            $sql = "SELECT
                        cat.id,
                        cat.name,

                        COUNT(c.id) AS total,
                        SUM(c.status = 'Resolved') AS resolved,
                        SUM(c.status = 'Rejected') AS rejected,
                        SUM(c.status IN ('Pending', 'Under Investigation', 'Action Taken'))
                            AS open_complaints,

                        ROUND(
                            SUM(c.status = 'Resolved') * 100.0
                            / NULLIF(SUM(c.status <> 'Rejected'), 0)
                        , 1) AS resolution_rate,

                        AVG(
                            CASE WHEN c.status = 'Resolved' AND c.resolved_at IS NOT NULL
                                 THEN TIMESTAMPDIFF(HOUR, c.created_at, c.resolved_at)
                            END
                        ) AS avg_resolution_hours

                    FROM complaint_categories cat
                    LEFT JOIN complaints c
                        ON c.category_id = cat.id" . $join_sql . "
                    GROUP BY cat.id, cat.name
                    ORDER BY total DESC, cat.name";

            $statement = $this->pdo->prepare($sql);
            $statement->execute($values);

            return $statement->fetchAll();
        }

        // =============================================================
        // BY DEPARTMENT
        // =============================================================

        public function by_department($date_from = "", $date_to = ""){

            $range = $this->dates($date_from, $date_to, "c.created_at");

            $sql = "SELECT
                        d.id,
                        d.name,

                        COUNT(c.id) AS total,
                        SUM(c.status = 'Resolved') AS resolved,
                        SUM(c.status = 'Rejected') AS rejected,
                        SUM(c.status IN ('Pending', 'Under Investigation', 'Action Taken'))
                            AS open_complaints,

                        ROUND(
                            SUM(c.status = 'Resolved') * 100.0
                            / NULLIF(SUM(c.status <> 'Rejected'), 0)
                        , 1) AS resolution_rate,

                        AVG(
                            CASE WHEN c.status = 'Resolved' AND c.resolved_at IS NOT NULL
                                 THEN TIMESTAMPDIFF(HOUR, c.created_at, c.resolved_at)
                            END
                        ) AS avg_resolution_hours

                    FROM departments d
                    LEFT JOIN complaints c
                        ON c.department_id = d.id" . $range["sql"] . "
                    WHERE d.is_active = 1
                    GROUP BY d.id, d.name
                    ORDER BY total DESC, d.name";

            $statement = $this->pdo->prepare($sql);
            $statement->execute($range["values"]);

            return $statement->fetchAll();
        }

        // =============================================================
        // BY STATUS
        // A plain count of where every complaint currently sits.
        // =============================================================

        public function by_status($date_from = "", $date_to = "", $department_id = ""){

            $range = $this->dates($date_from, $date_to, "c.created_at");

            $sql = "SELECT c.status, COUNT(*) AS total
                    FROM complaints c
                    WHERE 1 = 1" . $range["sql"];

            $values = $range["values"];

            if($department_id !== ""){
                $sql = $sql . " AND c.department_id = ?";
                $values[] = $department_id;
            }

            $sql = $sql . " GROUP BY c.status";

            $statement = $this->pdo->prepare($sql);
            $statement->execute($values);

            $counts = [
                "Pending" => 0, "Under Investigation" => 0, "Action Taken" => 0,
                "Resolved" => 0, "Rejected" => 0
            ];

            foreach($statement->fetchAll() as $row){
                $counts[$row["status"]] = (int) $row["total"];
            }

            return $counts;
        }

        // =============================================================
        // SATISFACTION
        // All four ratings run from 1 to 5.
        // =============================================================

        public function satisfaction_summary($date_from = "", $date_to = ""){

            $range = $this->dates($date_from, $date_to, "f.created_at");

            $sql = "SELECT
                        COUNT(*) AS responses,
                        AVG(f.rating_overall)    AS overall,
                        AVG(f.rating_timeliness) AS timeliness,
                        AVG(f.rating_courtesy)   AS courtesy,
                        AVG(f.rating_quality)    AS quality,

                        SUM(f.rating_overall >= 4) AS satisfied,
                        SUM(f.rating_overall <= 2) AS unhappy

                    FROM feedback f
                    WHERE 1 = 1" . $range["sql"];

            $statement = $this->pdo->prepare($sql);
            $statement->execute($range["values"]);

            $row = $statement->fetch();

            return [
                "responses"  => (int) ($row["responses"] ?? 0),
                "overall"    => $row["overall"] ?? null,
                "timeliness" => $row["timeliness"] ?? null,
                "courtesy"   => $row["courtesy"] ?? null,
                "quality"    => $row["quality"] ?? null,
                "satisfied"  => (int) ($row["satisfied"] ?? 0),
                "unhappy"    => (int) ($row["unhappy"] ?? 0)
            ];
        }

        public function satisfaction_by_department($date_from = "", $date_to = ""){

            $range = $this->dates($date_from, $date_to, "f.created_at");

            // Feedback about one complaint finds its department through
            // that complaint; feedback about a service names the
            // department itself.
            $sql = "SELECT
                        d.id,
                        d.name,

                        COUNT(f.id) AS responses,
                        AVG(f.rating_overall)    AS overall,
                        AVG(f.rating_timeliness) AS timeliness,
                        AVG(f.rating_courtesy)   AS courtesy,
                        AVG(f.rating_quality)    AS quality

                    FROM departments d
                    LEFT JOIN complaints c ON c.department_id = d.id
                    LEFT JOIN feedback f
                        ON (f.department_id = d.id OR f.complaint_id = c.id)" . $range["sql"] . "
                    WHERE d.is_active = 1
                    GROUP BY d.id, d.name
                    ORDER BY d.name";

            $statement = $this->pdo->prepare($sql);
            $statement->execute($range["values"]);

            return $statement->fetchAll();
        }

        // The most recent written comments, for the report page.
        public function recent_comments($limit = 10){

            $limit = (int) $limit;

            $sql = "SELECT
                        f.id,
                        f.rating_overall,
                        f.comment,
                        f.created_at,
                        f.feedback_type,
                        c.reference_no,
                        c.subject,
                        d.name AS department_name

                    FROM feedback f
                    LEFT JOIN complaints c ON c.id = f.complaint_id
                    LEFT JOIN departments d
                        ON d.id = COALESCE(f.department_id, c.department_id)
                    WHERE f.comment IS NOT NULL AND f.comment <> ''
                    ORDER BY f.created_at DESC
                    LIMIT " . $limit;

            return $this->pdo->query($sql)->fetchAll();
        }
    }


    // -----------------------------------------------------------------
    // Prints an average rating as "4.2" or a dash when there is none.
    // -----------------------------------------------------------------
    if(!function_exists("m5_rating")){

        function m5_rating($value){

            if($value === null || $value === ""){
                return "—";
            }

            return number_format((float) $value, 1);
        }
    }


    // -----------------------------------------------------------------
    // Prints a percentage, or a dash when there is nothing to divide.
    // -----------------------------------------------------------------
    if(!function_exists("m5_percent")){

        function m5_percent($value){

            if($value === null || $value === ""){
                return "—";
            }

            return $value . "%";
        }
    }