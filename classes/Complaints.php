<?php
    // Module 2: Complaint Submission
    // Works with the complaint_categories, complaints, complaint_evidence,
    // and complaint_status_history tables.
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
    }