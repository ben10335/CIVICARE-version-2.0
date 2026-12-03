<?php
    class Complaints{
        function __construct(private PDO $pdo){}

        private function assert_open_locked($id){
            $stmt = $this->pdo->prepare("SELECT status FROM complaints WHERE id = ? FOR UPDATE");
            $stmt->execute([$id]);
            $status = $stmt->fetchColumn();
            if($status === false || in_array($status, ["Resolved", "Rejected"], true)){
                throw new PDOException("Complaint is closed or missing.");
            }
        }

        public function show_categories(){
            // "Others" is the catch-all, so it sits at the bottom of the
            // list instead of in the middle where the alphabet puts it.
            // The comparison gives 0 for every other name and 1 for this
            // one, so it sorts last; the rest stay in alphabetical order.
            $fetch = "SELECT complaint_categories.*, departments.name AS department_name
                    FROM complaint_categories
                    LEFT JOIN departments ON departments.id = complaint_categories.default_department_id
                    ORDER BY (complaint_categories.name = 'Others'), complaint_categories.name";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute();
            return $prep->fetchAll();
        }

        public function show_active_categories(){
            // "Others" last, the rest alphabetical. See show_categories.
            $fetch = "SELECT * FROM complaint_categories WHERE is_active = 1
                    ORDER BY (name = 'Others'), name";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute();
            return $prep->fetchAll();
        }

        public function show_category($id){
            $fetch = "SELECT * FROM complaint_categories WHERE id = :id";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":id" => $id,
            ]);
            return $prep->fetchAll();
        }

        public function show_category_by_name($name){
            $fetch = "SELECT * FROM complaint_categories WHERE name = :name";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":name" => $name,
            ]);
            return $prep->fetchAll();
        }

        public function insert_category($name, $description, $default_department_id){
            $insert = "INSERT INTO complaint_categories(name, description, default_department_id)
                    VALUES(:name, :description, :default_department_id)";
            $prep = $this->pdo->prepare($insert);
            return $prep->execute([
                ":name"                  => $name,
                ":description"           => $description,
                ":default_department_id" => $default_department_id,
            ]);
        }

        public function update_category($name, $description, $default_department_id, $id){
            $update = "UPDATE complaint_categories SET name = :name, description = :description,
                    default_department_id = :default_department_id WHERE id = :id";
            $prep = $this->pdo->prepare($update);
            return $prep->execute([
                ":name"                  => $name,
                ":description"           => $description,
                ":default_department_id" => $default_department_id,
                ":id"                    => $id,
            ]);
        }

        public function set_category_status($is_active, $id){
            $update = "UPDATE complaint_categories SET is_active = :is_active WHERE id = :id";
            $prep = $this->pdo->prepare($update);
            return $prep->execute([
                ":is_active" => $is_active,
                ":id"        => $id,
            ]);
        }

        public function show_active_departments(){
            $fetch = "SELECT * FROM departments WHERE is_active = 1 ORDER BY name";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute();
            return $prep->fetchAll();
        }

        public function show_department($id){
            $fetch = "SELECT * FROM departments WHERE id = :id";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":id" => $id,
            ]);
            return $prep->fetchAll();
        }

        public function insert_complaint($citizen_id, $category_id, $subject, $description, $purok, $street, $landmark){
            $insert = "INSERT INTO complaints(citizen_id, category_id, subject, description, purok, street, landmark)
                    VALUES(:citizen_id, :category_id, :subject, :description, :purok, :street, :landmark)";

            $update = "UPDATE complaints SET reference_no = :reference_no WHERE id = :id";

            $insert_history = "INSERT INTO complaint_status_history(complaint_id, new_status, public_remarks, updated_by)
                    VALUES(:complaint_id, 'Pending', 'Complaint submitted.', :updated_by)";

            try{
                $this->pdo->beginTransaction();

                $prep = $this->pdo->prepare($insert);
                $prep->execute([
                    ":citizen_id"  => $citizen_id,
                    ":category_id" => $category_id,
                    ":subject"     => $subject,
                    ":description" => $description,
                    ":purok"       => $purok,
                    ":street"      => $street,
                    ":landmark"    => $landmark,
                ]);

                $complaint_id = $this->pdo->lastInsertId();

                $reference_no = "CMP-" . date("Y") . "-" . str_pad($complaint_id, 6, "0", STR_PAD_LEFT);

                $prep = $this->pdo->prepare($update);
                $prep->execute([
                    ":reference_no" => $reference_no,
                    ":id"           => $complaint_id,
                ]);

                $prep = $this->pdo->prepare($insert_history);
                $prep->execute([
                    ":complaint_id" => $complaint_id,
                    ":updated_by"   => $citizen_id,
                ]);

                $this->pdo->commit();
                return $complaint_id;
            }catch(PDOException $e){
                $this->pdo->rollBack();
                throw $e;
            }
        }

        public function show_citizen_complaints($citizen_id, $search){
            $fetch = "SELECT complaints.id, complaints.reference_no, complaints.subject, complaints.status,
                        complaints.purok, complaints.created_at, complaint_categories.name AS category_name
                    FROM complaints
                    JOIN complaint_categories ON complaint_categories.id = complaints.category_id
                    WHERE complaints.citizen_id = :citizen_id AND complaints.reference_no LIKE :search
                    ORDER BY complaints.id DESC";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":citizen_id" => $citizen_id,
                ":search"     => "%" . $search . "%",
            ]);
            return $prep->fetchAll();
        }

        public function show_citizen_complaint($id, $citizen_id){
            $fetch = "SELECT complaints.*, complaint_categories.name AS category_name, departments.name AS department_name
                    FROM complaints
                    JOIN complaint_categories ON complaint_categories.id = complaints.category_id
                    LEFT JOIN departments ON departments.id = complaints.department_id
                    WHERE complaints.id = :id AND complaints.citizen_id = :citizen_id";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":id"         => $id,
                ":citizen_id" => $citizen_id,
            ]);
            return $prep->fetchAll();
        }

        public function show_history($complaint_id){
            $fetch = "SELECT new_status, public_remarks, created_at
                    FROM complaint_status_history
                    WHERE complaint_id = :complaint_id
                    ORDER BY id";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":complaint_id" => $complaint_id,
            ]);
            return $prep->fetchAll();
        }

        public function insert_evidence($complaint_id, $uploaded_by, $stored_name, $original_name, $mime_type, $file_size){
            $insert = "INSERT INTO complaint_evidence(complaint_id, uploaded_by, stored_name, original_name, mime_type, file_size)
                    VALUES(:complaint_id, :uploaded_by, :stored_name, :original_name, :mime_type, :file_size)";
            $prep = $this->pdo->prepare($insert);
            return $prep->execute([
                ":complaint_id"  => $complaint_id,
                ":uploaded_by"   => $uploaded_by,
                ":stored_name"   => $stored_name,
                ":original_name" => $original_name,
                ":mime_type"     => $mime_type,
                ":file_size"     => $file_size,
            ]);
        }

        // =============================================================
        // BEFORE AND AFTER PHOTOS OF THE WORK
        //
        // The same table and the same folder as the resident's photos,
        // told apart by photo_stage. That way evidence.php serves them
        // with the rules it already has, and no second upload path had
        // to be written.
        // =============================================================

        public function insert_work_photo($complaint_id, $uploaded_by, $photo_stage, $stored_name, $original_name, $mime_type, $file_size){
            $insert = "INSERT INTO complaint_evidence(complaint_id, uploaded_by, photo_stage, stored_name, original_name, mime_type, file_size)
                    VALUES(:complaint_id, :uploaded_by, :photo_stage, :stored_name, :original_name, :mime_type, :file_size)";
            $this->pdo->beginTransaction();
            try {
            $this->assert_open_locked($complaint_id);
            $prep = $this->pdo->prepare($insert);
            $prep->execute([
                ":complaint_id"  => $complaint_id,
                ":uploaded_by"   => $uploaded_by,
                ":photo_stage"   => $photo_stage,
                ":stored_name"   => $stored_name,
                ":original_name" => $original_name,
                ":mime_type"     => $mime_type,
                ":file_size"     => $file_size,
            ]);
            $this->pdo->commit();
            return true;
            } catch (PDOException $e) {
                $this->pdo->rollBack();
                throw $e;
            }
        }

        // The photos of one stage, oldest first, with the name of the
        // person who added each one.
        public function show_work_photos($complaint_id, $photo_stage){
            $fetch = "SELECT complaint_evidence.*, users.first_name, users.last_name
                    FROM complaint_evidence
                    LEFT JOIN users ON users.id = complaint_evidence.uploaded_by
                    WHERE complaint_evidence.complaint_id = :complaint_id
                    AND complaint_evidence.photo_stage = :photo_stage
                    ORDER BY complaint_evidence.id";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":complaint_id" => $complaint_id,
                ":photo_stage"  => $photo_stage,
            ]);
            return $prep->fetchAll();
        }

        // Who may add one.
        //
        // The Committee Head of the committee the complaint is with.
        // Nobody else:
        // not the other committees, and not the two administrators,
        // who do not do the work and should not be able to say what it
        // looked like. A complaint that has been thrown out takes no
        // more photos.
        public function can_add_work_photo($role, $user_id, $user_department_id, $complaint_department_id, $complaint_personnel_id, $status){
            if(in_array($status, ["Resolved", "Rejected"], true)){
                return false;
            }

            // The Punong Barangay signs the work off, so anything still
            // missing from the record can be added before it is closed.
            // No committee is needed for that, and a complaint already
            // closed takes no more photos.
            if($role === "kapitan"){
                return $status !== "Resolved";
            }

            if($complaint_department_id === null){
                return false;
            }

            if($role === "dept_head" && (int) $user_department_id === (int) $complaint_department_id){
                return true;
            }

            return false;
        }

        // The photos the resident sent with the complaint. The before
        // and after photos of the work are kept out of it, so every
        // page that showed this list before shows exactly what it did.
        public function show_evidence($complaint_id){
            $fetch = "SELECT * FROM complaint_evidence
                    WHERE complaint_id = :complaint_id AND photo_stage = 'Report'
                    ORDER BY id";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":complaint_id" => $complaint_id,
            ]);
            return $prep->fetchAll();
        }

        public function show_evidence_file($id){
            $fetch = "SELECT complaint_evidence.*, complaints.citizen_id,
                        complaints.department_id, complaints.assigned_personnel_id
                    FROM complaint_evidence
                    JOIN complaints ON complaints.id = complaint_evidence.complaint_id
                    WHERE complaint_evidence.id = :id";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":id" => $id,
            ]);
            return $prep->fetchAll();
        }

        public function list_photo_ids_by_stage(array $complaint_ids){
            if($complaint_ids === []){
                return [];
            }

            $placeholders = implode(", ", array_fill(0, count($complaint_ids), "?"));
            $prep = $this->pdo->prepare(
                "SELECT complaint_id, photo_stage, id FROM complaint_evidence
                 WHERE complaint_id IN ($placeholders) AND photo_stage IN ('Report', 'Before', 'After')
                 ORDER BY id"
            );
            $prep->execute($complaint_ids);
            $photos = [];
            foreach($prep->fetchAll(PDO::FETCH_ASSOC) as $photo){
                $photos[$photo["complaint_id"]][$photo["photo_stage"]][] = $photo["id"];
            }
            return $photos;
        }

        public function show_complaints(){
            $fetch = "SELECT complaints.id, complaints.reference_no, complaints.subject, complaints.status,
                        complaints.description, complaints.purok, complaints.street, complaints.landmark,
                        complaints.priority, complaints.deadline_at, complaints.created_at,
                        complaints.department_id, complaints.assigned_personnel_id,
                        complaints.forwarded_at, complaints.forward_note,
                        complaint_categories.name AS category_name, departments.name AS department_name,
                        users.first_name AS personnel_first_name, users.last_name AS personnel_last_name
                    FROM complaints
                    JOIN complaint_categories ON complaint_categories.id = complaints.category_id
                    LEFT JOIN departments ON departments.id = complaints.department_id
                    LEFT JOIN users ON users.id = complaints.assigned_personnel_id
                    ORDER BY complaints.id DESC";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute();
            return $prep->fetchAll();
        }

        public function show_department_complaints($department_id){
            $fetch = "SELECT complaints.id, complaints.reference_no, complaints.subject, complaints.status,
                        complaints.description, complaints.purok, complaints.street, complaints.landmark,
                        complaints.priority, complaints.deadline_at, complaints.created_at,
                        complaints.department_id, complaints.assigned_personnel_id,
                        complaint_categories.name AS category_name, departments.name AS department_name,
                        users.first_name AS personnel_first_name, users.last_name AS personnel_last_name
                    FROM complaints
                    JOIN complaint_categories ON complaint_categories.id = complaints.category_id
                    LEFT JOIN departments ON departments.id = complaints.department_id
                    LEFT JOIN users ON users.id = complaints.assigned_personnel_id
                    WHERE complaints.department_id = :department_id
                    ORDER BY complaints.id DESC";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":department_id" => $department_id,
            ]);
            return $prep->fetchAll();
        }

        // -------------------------------------------------------------
        // The Punong Barangay's desk.
        //
        // Two kinds of complaint land here: the ones the Secretary
        // passed up, and the ones the committee has finished and left
        // at Action Taken waiting for a signature. The ones still
        // waiting come first, because those are the ones to act on.
        // -------------------------------------------------------------
        public function show_kapitan_complaints(){
            $fetch = "SELECT complaints.id, complaints.reference_no, complaints.subject, complaints.status,
                        complaints.description, complaints.purok, complaints.street, complaints.landmark,
                        complaints.priority, complaints.deadline_at, complaints.created_at,
                        complaints.department_id, complaints.assigned_personnel_id,
                        complaints.forwarded_at, complaints.forward_note,
                        complaint_categories.name AS category_name, departments.name AS department_name,
                        users.first_name AS personnel_first_name, users.last_name AS personnel_last_name,
                        sender.first_name AS forwarded_by_first_name, sender.last_name AS forwarded_by_last_name
                    FROM complaints
                    JOIN complaint_categories ON complaint_categories.id = complaints.category_id
                    LEFT JOIN departments ON departments.id = complaints.department_id
                    LEFT JOIN users ON users.id = complaints.assigned_personnel_id
                    LEFT JOIN users AS sender ON sender.id = complaints.forwarded_by
                    WHERE complaints.forwarded_at IS NOT NULL
                       OR complaints.status IN ('Action Taken', 'Resolved')
                    ORDER BY CASE WHEN complaints.status IN ('Resolved', 'Rejected') THEN 1 ELSE 0 END,
                             complaints.id DESC";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute();
            return $prep->fetchAll();
        }

        // -------------------------------------------------------------
        // The Secretary passes a complaint up to the Punong Barangay.
        //
        // The complaint stays where it is. Its status does not change,
        // its committee does not change, and it stays on the Secretary's
        // own list. All this writes is the fact that it was passed up,
        // by whom, and why.
        //
        // Forwarding twice is allowed and simply replaces the note, so a
        // Secretary who mistyped the reason can send it again.
        // -------------------------------------------------------------
        public function forward_to_kapitan($forward_note, $forwarded_by, $id){
            $update = "UPDATE complaints
                        SET forwarded_at = NOW(),
                            forwarded_by = :forwarded_by,
                            forward_note = :forward_note
                        WHERE id = :id AND status NOT IN ('Resolved', 'Rejected')";
            $prep = $this->pdo->prepare($update);
            return $prep->execute([
                ":forwarded_by" => $forwarded_by,
                ":forward_note" => $forward_note,
                ":id"           => $id,
            ]);
        }

        // Taking a complaint back off the Punong Barangay's desk. The
        // complaint itself is untouched; only the three forwarding
        // columns are cleared.
        public function withdraw_forward($id){
            $update = "UPDATE complaints
                        SET forwarded_at = NULL,
                            forwarded_by = NULL,
                            forward_note = NULL
                        WHERE id = :id AND status NOT IN ('Resolved', 'Rejected')";
            $prep = $this->pdo->prepare($update);
            return $prep->execute([
                ":id" => $id,
            ]);
        }

        // How many complaints are sitting on the Punong Barangay's desk
        // and still open, for the dashboard card.
        public function count_waiting_for_kapitan(){
            $fetch = "SELECT COUNT(*) AS total
                    FROM complaints
                    WHERE complaints.status NOT IN ('Resolved', 'Rejected')
                      AND (complaints.forwarded_at IS NOT NULL
                           OR complaints.status = 'Action Taken')";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute();
            $rows = $prep->fetchAll();

            if(count($rows) === 0){
                return 0;
            }

            return (int) $rows[0]["total"];
        }

        public function show_complaint($id){
            $fetch = "SELECT complaints.*, complaint_categories.name AS category_name,
                        complaint_categories.default_department_id, departments.name AS department_name,
                        citizens.first_name AS citizen_first_name, citizens.last_name AS citizen_last_name,
                        citizens.contact_number AS citizen_contact_number,
                        personnel.first_name AS personnel_first_name, personnel.last_name AS personnel_last_name
                    FROM complaints
                    JOIN complaint_categories ON complaint_categories.id = complaints.category_id
                    JOIN users AS citizens ON citizens.id = complaints.citizen_id
                    LEFT JOIN departments ON departments.id = complaints.department_id
                    LEFT JOIN users AS personnel ON personnel.id = complaints.assigned_personnel_id
                    WHERE complaints.id = :id";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":id" => $id,
            ]);
            return $prep->fetchAll();
        }

        // The last two arguments are optional so that every call written
        // before the Punong Barangay existed still works: without them
        // the answer for that role is simply "no".
        public function can_view_complaint($complaint_department_id, $complaint_personnel_id, $role, $user_id, $user_department_id, $forwarded_at = null, $status = ""){
            // The Barangay Secretary is the desk every complaint arrives
            // at and sees all of them. The System Administrator is left
            // out on purpose: the account keeps the system running and
            // does not need the residents' private reports or photos.
            if($role === "secretary"){
                return true;
            }

            // The Punong Barangay sees two kinds of complaint: the ones
            // the Secretary passed up, and the ones the committee has
            // finished and left waiting for a signature. Without this
            // second case nobody could ever close a complaint that was
            // never forwarded, and it would sit at Action Taken forever.
            if($role === "kapitan"){
                if($forwarded_at !== null){
                    return true;
                }

                return in_array($status, ["Action Taken", "Resolved"]);
            }

            if($role === "dept_head" && $complaint_department_id !== null && $complaint_department_id == $user_department_id){
                return true;
            }

            return false;
        }

        public function assign_department($department_id, $priority, $deadline_at, $remarks, $assigned_by, $id){
            $update = "UPDATE complaints SET department_id = :department_id, assigned_personnel_id = NULL,
                    priority = :priority, deadline_at = :deadline_at WHERE id = :id";

            $update_response = "UPDATE complaints SET first_response_at = NOW()
                    WHERE id = :id AND first_response_at IS NULL";

            $insert = "INSERT INTO complaint_assignments(complaint_id, assignment_type, department_id, priority, deadline_at, remarks, assigned_by)
                    VALUES(:complaint_id, 'Committee', :department_id, :priority, :deadline_at, :remarks, :assigned_by)";

            try{
                $this->pdo->beginTransaction();
                $this->assert_open_locked($id);

                $prep = $this->pdo->prepare($update);
                $prep->execute([
                    ":department_id" => $department_id,
                    ":priority"      => $priority,
                    ":deadline_at"   => $deadline_at,
                    ":id"            => $id,
                ]);

                $prep = $this->pdo->prepare($update_response);
                $prep->execute([
                    ":id" => $id,
                ]);

                $prep = $this->pdo->prepare($insert);
                $prep->execute([
                    ":complaint_id"  => $id,
                    ":department_id" => $department_id,
                    ":priority"      => $priority,
                    ":deadline_at"   => $deadline_at,
                    ":remarks"       => $remarks,
                    ":assigned_by"   => $assigned_by,
                ]);

                $this->pdo->commit();
                return true;
            }catch(PDOException $e){
                $this->pdo->rollBack();
                throw $e;
            }
        }

        public function show_assignments($complaint_id){
            $fetch = "SELECT complaint_assignments.*, departments.name AS department_name,
                        personnel.first_name AS personnel_first_name, personnel.last_name AS personnel_last_name,
                        assigners.first_name AS assigner_first_name, assigners.last_name AS assigner_last_name
                    FROM complaint_assignments
                    JOIN departments ON departments.id = complaint_assignments.department_id
                    JOIN users AS assigners ON assigners.id = complaint_assignments.assigned_by
                    LEFT JOIN users AS personnel ON personnel.id = complaint_assignments.personnel_id
                    WHERE complaint_assignments.complaint_id = :complaint_id
                    ORDER BY complaint_assignments.id DESC";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":complaint_id" => $complaint_id,
            ]);
            return $prep->fetchAll();
        }

        public function update_location($latitude, $longitude, $id){
            $update = "UPDATE complaints SET latitude = :latitude, longitude = :longitude WHERE id = :id";
            $prep = $this->pdo->prepare($update);
            return $prep->execute([
                ":latitude"  => $latitude,
                ":longitude" => $longitude,
                ":id"        => $id,
            ]);
        }
    }
