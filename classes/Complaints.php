<?php
    // Module 2: Complaint Submission and Module 3: Department Assignment
    // Works with the complaint_categories, complaints, complaint_evidence,
    // complaint_status_history, and complaint_assignments tables.
    class Complaints{
        function __construct(private PDO $pdo){}

        // Complaint categories

        public function show_categories(){
            $fetch = "SELECT complaint_categories.*, departments.name AS department_name
                    FROM complaint_categories
                    LEFT JOIN departments ON departments.id = complaint_categories.default_department_id
                    ORDER BY complaint_categories.name";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute();
            return $prep->fetchAll();
        }

        public function show_active_categories(){
            $fetch = "SELECT * FROM complaint_categories WHERE is_active = 1 ORDER BY name";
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

        // $is_active is 1 (active) or 0 (inactive).
        public function set_category_status($is_active, $id){
            $update = "UPDATE complaint_categories SET is_active = :is_active WHERE id = :id";
            $prep = $this->pdo->prepare($update);
            return $prep->execute([
                ":is_active" => $is_active,
                ":id"        => $id,
            ]);
        }

        // Departments that can be chosen as the usual department of a category.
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

        // Complaints

        // Saves the complaint, its reference number, and its first status
        // record. The transaction makes sure all three are saved, or none.
        // Returns the id of the new complaint.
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

                // The id of the complaint that was just inserted.
                $complaint_id = $this->pdo->lastInsertId();

                // Example: CMP-2026-000015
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

        // Lists one citizen's complaints. $search may be "" (all)
        // or part of a reference number.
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

        // One complaint, only if it belongs to the given citizen.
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

        // Status updates of a complaint. Internal notes are not selected,
        // so they can never be shown to the citizen by mistake.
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

        // Photo evidence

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

        public function show_evidence($complaint_id){
            $fetch = "SELECT * FROM complaint_evidence WHERE complaint_id = :complaint_id ORDER BY id";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":complaint_id" => $complaint_id,
            ]);
            return $prep->fetchAll();
        }

        // One photo together with the complaint's owner, department,
        // and assigned personnel (used to check who may see it).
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

        // Module 3: Department Assignment

        // All complaints, for the administrators. Newest first.
        public function show_complaints(){
            $fetch = "SELECT complaints.id, complaints.reference_no, complaints.subject, complaints.status,
                        complaints.priority, complaints.deadline_at, complaints.created_at,
                        complaints.department_id, complaints.assigned_personnel_id,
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

        // Complaints sent to one department, for the Department Head.
        public function show_department_complaints($department_id){
            $fetch = "SELECT complaints.id, complaints.reference_no, complaints.subject, complaints.status,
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

        // Complaints given to one staff member, for Government Personnel.
        public function show_personnel_complaints($personnel_id){
            $fetch = "SELECT complaints.id, complaints.reference_no, complaints.subject, complaints.status,
                        complaints.priority, complaints.deadline_at, complaints.created_at,
                        complaints.department_id, complaints.assigned_personnel_id,
                        complaint_categories.name AS category_name, departments.name AS department_name,
                        users.first_name AS personnel_first_name, users.last_name AS personnel_last_name
                    FROM complaints
                    JOIN complaint_categories ON complaint_categories.id = complaints.category_id
                    LEFT JOIN departments ON departments.id = complaints.department_id
                    LEFT JOIN users ON users.id = complaints.assigned_personnel_id
                    WHERE complaints.assigned_personnel_id = :personnel_id
                    ORDER BY complaints.id DESC";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":personnel_id" => $personnel_id,
            ]);
            return $prep->fetchAll();
        }

        // One complaint with everything the staff need to see.
        // The users table is joined twice (the citizen and the assigned
        // personnel), so each join is given its own name.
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

        // Which staff account may open a complaint:
        // administrators can open all, a Department Head only those of
        // their department, and Personnel only those assigned to them.
        public function can_view_complaint($complaint_department_id, $complaint_personnel_id, $role, $user_id, $user_department_id){
            if($role === "system_admin" || $role === "lgu_admin"){
                return true;
            }

            if($role === "dept_head" && $complaint_department_id !== null && $complaint_department_id == $user_department_id){
                return true;
            }

            if($role === "personnel" && $complaint_personnel_id !== null && $complaint_personnel_id == $user_id){
                return true;
            }

            return false;
        }

        // Active personnel of one department (for the assignment list).
        public function show_department_personnel($department_id){
            $fetch = "SELECT id, first_name, last_name, position FROM users
                    WHERE role = 'personnel' AND account_status = 'Active' AND department_id = :department_id
                    ORDER BY last_name, first_name";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":department_id" => $department_id,
            ]);
            return $prep->fetchAll();
        }

        // One active personnel account, only if it belongs to the department.
        public function show_department_person($personnel_id, $department_id){
            $fetch = "SELECT id, first_name, last_name FROM users
                    WHERE id = :id AND role = 'personnel' AND account_status = 'Active' AND department_id = :department_id";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":id"            => $personnel_id,
                ":department_id" => $department_id,
            ]);
            return $prep->fetchAll();
        }

        // Assigns a complaint to a department. It changes the complaint and
        // adds a row to the assignment history, so it uses a transaction.
        // The assigned personnel is removed because the department changed.
        public function assign_department($department_id, $priority, $deadline_at, $remarks, $assigned_by, $id){
            $update = "UPDATE complaints SET department_id = :department_id, assigned_personnel_id = NULL,
                    priority = :priority, deadline_at = :deadline_at WHERE id = :id";

            // The first action by staff is saved once, for the response time.
            $update_response = "UPDATE complaints SET first_response_at = NOW()
                    WHERE id = :id AND first_response_at IS NULL";

            $insert = "INSERT INTO complaint_assignments(complaint_id, assignment_type, department_id, priority, deadline_at, remarks, assigned_by)
                    VALUES(:complaint_id, 'Department', :department_id, :priority, :deadline_at, :remarks, :assigned_by)";

            try{
                $this->pdo->beginTransaction();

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

        // Assigns a complaint to a staff member of its department.
        public function assign_personnel($personnel_id, $priority, $deadline_at, $remarks, $assigned_by, $department_id, $id){
            $update = "UPDATE complaints SET assigned_personnel_id = :personnel_id,
                    priority = :priority, deadline_at = :deadline_at WHERE id = :id";

            $insert = "INSERT INTO complaint_assignments(complaint_id, assignment_type, department_id, personnel_id, priority, deadline_at, remarks, assigned_by)
                    VALUES(:complaint_id, 'Personnel', :department_id, :personnel_id, :priority, :deadline_at, :remarks, :assigned_by)";

            try{
                $this->pdo->beginTransaction();

                $prep = $this->pdo->prepare($update);
                $prep->execute([
                    ":personnel_id" => $personnel_id,
                    ":priority"     => $priority,
                    ":deadline_at"  => $deadline_at,
                    ":id"           => $id,
                ]);

                $prep = $this->pdo->prepare($insert);
                $prep->execute([
                    ":complaint_id"  => $id,
                    ":department_id" => $department_id,
                    ":personnel_id"  => $personnel_id,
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

        // Every assignment of a complaint, newest first.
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

        // Module 4: Complaint Processing

        // The statuses a complaint may be changed to next, following the
        // lifecycle of the system. A closed complaint returns an empty list.
        public function next_statuses($status){
            if($status === "Pending"){
                return ["Under Investigation", "Rejected"];
            }

            if($status === "Under Investigation"){
                return ["Action Taken", "Rejected"];
            }

            if($status === "Action Taken"){
                return ["Resolved", "Under Investigation"];
            }

            return [];
        }

        // Who may change the status of a complaint: the staff member it was
        // assigned to, and the Department Head of its department.
        public function can_update_status($complaint_department_id, $complaint_personnel_id, $role, $user_id, $user_department_id){
            if($role === "dept_head" && $complaint_department_id !== null && $complaint_department_id == $user_department_id){
                return true;
            }

            if($role === "personnel" && $complaint_personnel_id !== null && $complaint_personnel_id == $user_id){
                return true;
            }

            return false;
        }

        // Saves one status change. It writes the history row and updates the
        // complaint, so it uses a transaction. $reason holds the rejection
        // reason when the new status is Rejected, and what was done to fix
        // the problem when the new status is Resolved.
        public function update_status($new_status, $public_remarks, $internal_notes, $reason, $old_status, $updated_by, $id){
            $insert = "INSERT INTO complaint_status_history(complaint_id, old_status, new_status, public_remarks, internal_notes, updated_by)
                    VALUES(:complaint_id, :old_status, :new_status, :public_remarks, :internal_notes, :updated_by)";

            $update = "UPDATE complaints SET status = :status WHERE id = :id";

            // The first action by staff is saved once, for the response time.
            $update_response = "UPDATE complaints SET first_response_at = NOW()
                    WHERE id = :id AND first_response_at IS NULL";

            $update_rejected = "UPDATE complaints SET rejection_reason = :rejection_reason WHERE id = :id";

            $update_resolved = "UPDATE complaints SET resolution_details = :resolution_details,
                    resolved_at = NOW() WHERE id = :id";

            try{
                $this->pdo->beginTransaction();

                $prep = $this->pdo->prepare($insert);
                $prep->execute([
                    ":complaint_id"   => $id,
                    ":old_status"     => $old_status,
                    ":new_status"     => $new_status,
                    ":public_remarks" => $public_remarks,
                    ":internal_notes" => $internal_notes,
                    ":updated_by"     => $updated_by,
                ]);

                $prep = $this->pdo->prepare($update);
                $prep->execute([
                    ":status" => $new_status,
                    ":id"     => $id,
                ]);

                $prep = $this->pdo->prepare($update_response);
                $prep->execute([
                    ":id" => $id,
                ]);

                if($new_status === "Rejected"){
                    $prep = $this->pdo->prepare($update_rejected);
                    $prep->execute([
                        ":rejection_reason" => $reason,
                        ":id"               => $id,
                    ]);
                }

                if($new_status === "Resolved"){
                    $prep = $this->pdo->prepare($update_resolved);
                    $prep->execute([
                        ":resolution_details" => $reason,
                        ":id"                 => $id,
                    ]);
                }

                $this->pdo->commit();
                return true;
            }catch(PDOException $e){
                $this->pdo->rollBack();
                throw $e;
            }
        }

        // Every status update of a complaint, for the staff pages. The
        // internal notes and the name of the staff member are included,
        // so this must never be shown to a citizen.
        public function show_staff_history($complaint_id){
            $fetch = "SELECT complaint_status_history.*, users.first_name, users.last_name
                    FROM complaint_status_history
                    JOIN users ON users.id = complaint_status_history.updated_by
                    WHERE complaint_status_history.complaint_id = :complaint_id
                    ORDER BY complaint_status_history.id DESC";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":complaint_id" => $complaint_id,
            ]);
            return $prep->fetchAll();
        }

        // Complaints given to one staff member that still need work.
        public function show_personnel_todo($personnel_id){
            $fetch = "SELECT complaints.id, complaints.reference_no, complaints.subject, complaints.status,
                        complaints.priority, complaints.deadline_at
                    FROM complaints
                    WHERE complaints.assigned_personnel_id = :personnel_id
                        AND complaints.status NOT IN('Resolved', 'Rejected')
                    ORDER BY complaints.deadline_at";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":personnel_id" => $personnel_id,
            ]);
            return $prep->fetchAll();
        }

    }