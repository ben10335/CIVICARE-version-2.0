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
        public function show_logs(){
            $fetch = "SELECT activity_logs.*, users.first_name, users.last_name, users.role
                    FROM activity_logs
                    LEFT JOIN users ON users.id = activity_logs.user_id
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

        // How many records there are in all.
        public function show_total(){
            $fetch = "SELECT COUNT(*) AS total FROM activity_logs";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute();
            return $prep->fetchAll();
        }
    }
