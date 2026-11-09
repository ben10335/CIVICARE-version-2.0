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
    }
