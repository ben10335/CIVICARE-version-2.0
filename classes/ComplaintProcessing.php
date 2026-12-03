<?php

    // =================================================================
    // ComplaintProcessing.php  -  Module 4
    //
    // New complaints start as Pending. Staff can record their resolution.
    //
    // Every change writes a row to complaint_status_history, so the
    // complaint always carries a record of who changed what and when.
    // Choosing the status it already has adds a progress note instead,
    // which is what the database expects when old and new are the same.
    //
    // This is a class of its own so Member 3's Complaints.php is left
    // as it is.
    // =================================================================

    class ComplaintProcessing{

        private $pdo;

        public function __construct(PDO $pdo){
            $this->pdo = $pdo;
        }

        public function statuses(){
            return ["Pending", "Under Investigation", "Action Taken", "Resolved", "Rejected"];
        }

        // Statuses where the complaint is finished.
        public function closed_statuses(){
            return ["Resolved", "Rejected"];
        }

        // -------------------------------------------------------------
        // Who may set what.
        //
        //   Committee Head  does the work and records its progress, as
        //                   far as Action Taken. Closing is not theirs,
        //                   so no committee marks its own work finished.
        //   Secretary       runs the desk the complaint arrived at, and
        //                   may turn away one that is not a barangay
        //                   matter.
        //   Punong Barangay signs off the work: the only role that may
        //                   close a complaint as Resolved.
        //   System Admin    watches; the work is done by the others.
        //
        // Resolved appears in exactly one list below. That is the whole
        // rule, and nothing else in the system repeats it.
        // -------------------------------------------------------------
        public function allowed_statuses($role){

            if($role === "dept_head"){
                return ["Under Investigation", "Action Taken"];
            }

            if($role === "secretary"){
                return ["Under Investigation", "Action Taken", "Resolved", "Rejected"];
            }

            if($role === "kapitan"){
                return ["Resolved", "Rejected"];
            }

            return [];
        }

        // A short line saying why a role cannot act, for the page to show.
        public function why_not($role){

            if($role === "system_admin"){
                return "System Administrators watch over the system. The work is recorded by the committee.";
            }

            if($role === "kapitan"){
                return "This complaint has not been forwarded to you, and the committee has not finished its work yet.";
            }

            return "You are not allowed to change the status of this complaint.";
        }

        // -------------------------------------------------------------
        // Saves the change and its history row together, so the two can
        // never fall out of step.
        //
        // $public_remarks  the resident can see this
        // $internal_notes  staff only
        // -------------------------------------------------------------
        // Only saved, readable work images count towards resolution.
        public function resolution_evidence($complaint_id){
            $stmt = $this->pdo->prepare("SELECT photo_stage, stored_name FROM complaint_evidence WHERE complaint_id = ? AND photo_stage IN ('Before', 'After')");
            $stmt->execute([$complaint_id]);
            $found = ["Before" => false, "After" => false];
            foreach($stmt->fetchAll(PDO::FETCH_ASSOC) as $photo){
                $name = $photo["stored_name"];
                if($name !== basename($name)){ continue; }
                $path = __DIR__ . "/../uploads/evidence/" . $name;
                if(is_file($path) && is_readable($path) && @getimagesize($path) !== false){
                    $found[$photo["photo_stage"]] = true;
                }
            }
            return $found;
        }

        public function update_status($complaint_id, $old_status, $new_status, $public_remarks, $internal_notes, $updated_by){

            // What is written into the complaint itself depends on where
            // it is going.
            $update = "UPDATE complaints
                       SET status = :status,
                           resolved_at = CASE WHEN :is_resolved = 1 THEN NOW() ELSE NULL END,
                           resolution_details = :resolution_details,
                           rejection_reason = :rejection_reason,
                           first_response_at = COALESCE(first_response_at, NOW())
                       WHERE id = :id";

            $insert = "INSERT INTO complaint_status_history
                           (complaint_id, old_status, new_status, public_remarks, internal_notes, updated_by)
                       VALUES (:complaint_id, :old_status, :new_status, :public_remarks, :internal_notes, :updated_by)";

            // What the resident is told is also the record of how the
            // complaint ended, so it is kept in the matching column.
            $resolution_details = null;
            $rejection_reason = null;

            if($new_status === "Resolved"){
                $resolution_details = $public_remarks;
            }

            if($new_status === "Rejected"){
                $rejection_reason = $public_remarks;
            }

            try{
                $this->pdo->beginTransaction();
                $lock = $this->pdo->prepare("SELECT status FROM complaints WHERE id = ? FOR UPDATE");
                $lock->execute([$complaint_id]);
                $current = $lock->fetchColumn();
                if($current === false || $current !== $old_status || in_array($current, $this->closed_statuses(), true)){
                    throw new PDOException("Complaint is closed or has changed. Reload before updating.");
                }

                if($new_status === "Resolved"){
                    $evidence = $this->resolution_evidence($complaint_id);
                    if(!$evidence["Before"] || !$evidence["After"] || trim($public_remarks) === ""){
                        throw new InvalidArgumentException("Resolution requires Before and After photos and public remarks.");
                    }
                }
                $prep = $this->pdo->prepare($update);
                $prep->execute([
                    ":status"             => $new_status,
                    ":is_resolved"        => $new_status === "Resolved" ? 1 : 0,
                    ":resolution_details" => $resolution_details,
                    ":rejection_reason"   => $rejection_reason,
                    ":id"                 => $complaint_id,
                ]);

                $prep = $this->pdo->prepare($insert);
                $prep->execute([
                    ":complaint_id"   => $complaint_id,
                    ":old_status"     => $old_status,
                    ":new_status"     => $new_status,
                    ":public_remarks" => $public_remarks,
                    ":internal_notes" => $internal_notes,
                    ":updated_by"     => $updated_by,
                ]);

                $this->pdo->commit();
                return true;
            }catch(Throwable $e){
                if($this->pdo->inTransaction()){ $this->pdo->rollBack(); }
                throw $e;
            }
        }

        // -------------------------------------------------------------
        // The full history for staff: internal notes included, and the
        // name of whoever made each change.
        // -------------------------------------------------------------
        public function show_staff_history($complaint_id){

            $sql = "SELECT h.id,
                           h.old_status,
                           h.new_status,
                           h.public_remarks,
                           h.internal_notes,
                           h.created_at,
                           CONCAT(u.first_name, ' ', u.last_name) AS updated_by_name,
                           u.role AS updated_by_role
                    FROM complaint_status_history h
                    INNER JOIN users u ON u.id = h.updated_by
                    WHERE h.complaint_id = ?
                    ORDER BY h.id DESC";

            $statement = $this->pdo->prepare($sql);
            $statement->execute([$complaint_id]);

            return $statement->fetchAll();
        }
    }
