<?php
    // Table: activity_logs
    // Records important actions (logins, verifications, assignments, ...)
    // so the System Administrator can monitor system activity.
    class ActivityLogs{
        function __construct(private PDO $pdo){}

        public function insert_data($user_id, $action, $entity_type, $entity_id, $details){
            $insert = "INSERT INTO activity_logs(user_id, action, entity_type, entity_id, details, ip_address)
                    VALUES(:user_id, :action, :entity_type, :entity_id, :details, :ip_address)";
            try{
                $prep = $this->pdo->prepare($insert);
                return $prep->execute([
                    ":user_id"     => $user_id,
                    ":action"      => $action,
                    ":entity_type" => $entity_type,
                    ":entity_id"   => $entity_id,
                    ":details"     => mb_substr((string)$details, 0, 255),
                    ":ip_address"  => $_SERVER["REMOTE_ADDR"] ?? null,
                ]);
            }catch(PDOException $e){
                // A failed log entry must never stop the main action.
                error_log("Activity log failed: " . $e->getMessage());
                return false;
            }
        }

        // The newest 100 records, for the activity log page.
        // user_id can be empty, so the users table is joined with LEFT JOIN.
        // Blocked pages are still recorded but not shown in the log.
        public function show_logs(){
            $fetch = "SELECT activity_logs.*, users.first_name, users.last_name, users.role
                    FROM activity_logs
                    LEFT JOIN users ON users.id = activity_logs.user_id
                    WHERE activity_logs.action <> 'access_denied'
                    ORDER BY activity_logs.id DESC
                    LIMIT 100";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute();
            return $prep->fetchAll();
        }

        // The newest 100 records of one kind of action.
        public function show_logs_by_action($action){
            $fetch = "SELECT activity_logs.*, users.first_name, users.last_name, users.role
                    FROM activity_logs
                    LEFT JOIN users ON users.id = activity_logs.user_id
                    WHERE activity_logs.action = :action
                    ORDER BY activity_logs.id DESC
                    LIMIT 100";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":action" => $action,
            ]);
            return $prep->fetchAll();
        }

        // Every kind of action that was recorded, with how many times it
        // happened. Used for the filter buttons.
        public function show_actions(){
            $fetch = "SELECT action, COUNT(*) AS total
                    FROM activity_logs
                    GROUP BY action
                    ORDER BY action";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute();
            return $prep->fetchAll();
        }

        // =============================================================
        // FILTER GROUPS
        //
        // The System Administrator asks the log questions like "show me
        // the failed sign-ins" or "show me the account changes", so the
        // actions are grouped. Every group is a fixed list written in
        // this class, never something taken from the address bar, and
        // every action in it is one the system already writes.
        // =============================================================

        // The choices in the Activity log's Show list. Every action
        // the system writes belongs to exactly one of them; anything not
        // named here falls under "other".
        public function log_groups(){
            return [
                "sessions"   => ["login", "logout", "session_timeout", "forced_logout"],
                "passwords"  => ["login_failed", "login_blocked"],
                "accounts"   => ["staff_created", "citizen_registered", "citizen_verification",
                                 "account_status_changed", "account_deleted", "password_reset"],
                "complaints" => ["complaint_submitted", "complaint_department_assigned",
                                 "complaint_personnel_assigned", "complaint_status_updated",
                                 "complaint_status_changed", "work_photo_added", "feedback_sent"],
                // Kept here so "other" leaves it out; the log page
                // does not show blocked pages.
                "refused"    => ["access_denied"],
            ];
        }

        // The newest 100 records of one group. An unknown group name
        // returns nothing rather than everything, so a mistyped address
        // can never widen what is shown.
        public function show_logs_by_group($group){
            $groups = $this->log_groups();

            // "other" is everything no group names.
            $is_other = $group === "other";

            if(!$is_other && !isset($groups[$group])){
                return [];
            }

            $actions = $is_other ? array_merge(...array_values($groups)) : $groups[$group];

            $marks = [];
            $values = [];
            $number = 0;

            foreach($actions as $action){
                $number = $number + 1;
                $marks[] = ":action" . $number;
                $values[":action" . $number] = $action;
            }

            $fetch = "SELECT activity_logs.*, users.first_name, users.last_name, users.role
                    FROM activity_logs
                    LEFT JOIN users ON users.id = activity_logs.user_id
                    WHERE activity_logs.action " . ($is_other ? "NOT IN" : "IN") . " (" . implode(", ", $marks) . ")
                    ORDER BY activity_logs.id DESC
                    LIMIT 100";

            $prep = $this->pdo->prepare($fetch);
            $prep->execute($values);

            return $prep->fetchAll();
        }

        // How many records each group holds, for the filter buttons. A
        // button is only worth showing when there is something behind
        // it, so the page checks this first.
        public function show_group_counts(){
            $totals = [];

            foreach($this->show_actions() as $row){
                $totals[$row["action"]] = (int) $row["total"];
            }

            $counts = [];

            foreach($this->log_groups() as $group => $actions){
                $counts[$group] = 0;

                foreach($actions as $action){
                    if(isset($totals[$action])){
                        $counts[$group] = $counts[$group] + $totals[$action];
                    }
                }
            }

            // Whatever is left belongs to "other".
            $counts["other"] = array_sum($totals) - array_sum($counts);

            return $counts;
        }

        // How many times one action happened in the last so many days.
        // Used for the failed sign-in card on the dashboard, which has
        // to say which period it is counting.
        public function count_recent($action, $days){
            $fetch = "SELECT COUNT(*) AS total
                    FROM activity_logs
                    WHERE action = :action
                    AND created_at >= DATE_SUB(NOW(), INTERVAL :days DAY)";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":action" => $action,
                ":days"   => (int) $days,
            ]);
            return $prep->fetchAll();
        }

        // The newest records of several actions at once, for the
        // "recent security and account activity" card on the dashboard.
        public function show_recent_security($limit = 8){
            $fetch = "SELECT activity_logs.*, users.first_name, users.last_name, users.role
                    FROM activity_logs
                    LEFT JOIN users ON users.id = activity_logs.user_id
                    WHERE activity_logs.action IN
                        ('login', 'login_failed', 'login_blocked', 'logout', 'session_timeout',
                         'forced_logout', 'staff_created', 'citizen_registered',
                         'account_status_changed', 'password_reset', 'setting_updated', 'access_denied')
                    ORDER BY activity_logs.id DESC
                    LIMIT :row_limit";
            $prep = $this->pdo->prepare($fetch);
            $prep->bindValue(":row_limit", (int) $limit, PDO::PARAM_INT);
            $prep->execute();
            return $prep->fetchAll();
        }

        // How many records there are in all.
        public function show_total(){
            $fetch = "SELECT COUNT(*) AS total FROM activity_logs";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute();
            return $prep->fetchAll();
        }

    }
