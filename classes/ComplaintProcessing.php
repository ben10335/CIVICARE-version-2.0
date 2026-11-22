<?php

    // =================================================================
    // ComplaintProcessing.php  -  Module 4
    //
    // Moving a complaint through its stages:
    //   Pending -> Under Investigation -> Action Taken -> Resolved
    // with Rejected as the other way out.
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
        //   Personnel      do the work, so they report progress only.
        //                  They cannot close their own complaint.
        //   Department Head checks the work and closes it as Resolved.
        //   LGU Admin      can do either, and is the only one who can
        //                  reject a complaint as invalid.
        //   System Admin   watches; the work is done by the others.
        // -------------------------------------------------------------
        public function allowed_statuses($role){

            if($role === "personnel"){
                return ["Under Investigation", "Action Taken"];
            }

            if($role === "dept_head"){
                return ["Under Investigation", "Action Taken", "Resolved"];
            }

            if($role === "lgu_admin"){
                return ["Under Investigation", "Action Taken", "Resolved", "Rejected"];
            }

            return [];
        }

        // A short line saying why a role cannot act, for the page to show.
        public function why_not($role){

            if($role === "system_admin"){
                return "System Administrators watch over the system. The work is recorded by the department.";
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
            }catch(PDOException $e){
                $this->pdo->rollBack();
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