<?php
    // Module 5: Citizen Feedback
    // Works with the feedback table. One resolved complaint can be rated
    // only once, because complaint_id is UNIQUE in the table.
    class Feedback{
        function __construct(private PDO $pdo){}

        // Resolved complaints of one citizen that have no rating yet.
        public function show_resolved_without_feedback($citizen_id){
            $fetch = "SELECT complaints.id, complaints.reference_no, complaints.subject,
                        complaints.resolved_at, complaint_categories.name AS category_name,
                        departments.name AS department_name
                    FROM complaints
                    JOIN complaint_categories ON complaint_categories.id = complaints.category_id
                    LEFT JOIN departments ON departments.id = complaints.department_id
                    LEFT JOIN feedback ON feedback.complaint_id = complaints.id
                    WHERE complaints.citizen_id = :citizen_id
                        AND complaints.status = 'Resolved'
                        AND feedback.id IS NULL
                    ORDER BY complaints.resolved_at DESC";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":citizen_id" => $citizen_id,
            ]);
            return $prep->fetchAll();
        }

        // One resolved complaint, only if it belongs to the given citizen.
        // Used before showing the rating form.
        public function show_complaint_for_feedback($id, $citizen_id){
            $fetch = "SELECT complaints.id, complaints.reference_no, complaints.subject,
                        complaints.resolution_details, complaints.department_id,
                        departments.name AS department_name
                    FROM complaints
                    LEFT JOIN departments ON departments.id = complaints.department_id
                    WHERE complaints.id = :id AND complaints.citizen_id = :citizen_id
                        AND complaints.status = 'Resolved'";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":id"         => $id,
                ":citizen_id" => $citizen_id,
            ]);
            return $prep->fetchAll();
        }

        // The rating of one complaint, if there is one.
        public function show_complaint_feedback($complaint_id){
            $fetch = "SELECT * FROM feedback WHERE complaint_id = :complaint_id";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":complaint_id" => $complaint_id,
            ]);
            return $prep->fetchAll();
        }

        // Every rating one citizen has already sent, newest first.
        public function show_citizen_feedback($citizen_id){
            $fetch = "SELECT feedback.*, complaints.reference_no, complaints.subject,
                        departments.name AS department_name
                    FROM feedback
                    JOIN complaints ON complaints.id = feedback.complaint_id
                    LEFT JOIN departments ON departments.id = feedback.department_id
                    WHERE feedback.citizen_id = :citizen_id
                    ORDER BY feedback.id DESC";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":citizen_id" => $citizen_id,
            ]);
            return $prep->fetchAll();
        }

        // Saves the rating of one resolved complaint.
        public function insert_feedback($citizen_id, $complaint_id, $department_id, $rating_overall, $rating_timeliness, $rating_courtesy, $rating_quality, $comment){
            $insert = "INSERT INTO feedback(citizen_id, feedback_type, complaint_id, department_id,
                        rating_overall, rating_timeliness, rating_courtesy, rating_quality, comment)
                    VALUES(:citizen_id, 'Complaint', :complaint_id, :department_id,
                        :rating_overall, :rating_timeliness, :rating_courtesy, :rating_quality, :comment)";
            $prep = $this->pdo->prepare($insert);
            return $prep->execute([
                ":citizen_id"        => $citizen_id,
                ":complaint_id"      => $complaint_id,
                ":department_id"     => $department_id,
                ":rating_overall"    => $rating_overall,
                ":rating_timeliness" => $rating_timeliness,
                ":rating_courtesy"   => $rating_courtesy,
                ":rating_quality"    => $rating_quality,
                ":comment"           => $comment,
            ]);
        }

        // All ratings, for the administrators. Newest first.
        public function show_all_feedback(){
            $fetch = "SELECT feedback.*, complaints.reference_no, complaints.subject,
                        departments.name AS department_name,
                        users.first_name AS citizen_first_name, users.last_name AS citizen_last_name
                    FROM feedback
                    JOIN complaints ON complaints.id = feedback.complaint_id
                    JOIN users ON users.id = feedback.citizen_id
                    LEFT JOIN departments ON departments.id = feedback.department_id
                    ORDER BY feedback.id DESC";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute();
            return $prep->fetchAll();
        }

        // Ratings of the complaints of one department, for the Department Head.
        public function show_department_feedback($department_id){
            $fetch = "SELECT feedback.*, complaints.reference_no, complaints.subject,
                        departments.name AS department_name,
                        users.first_name AS citizen_first_name, users.last_name AS citizen_last_name
                    FROM feedback
                    JOIN complaints ON complaints.id = feedback.complaint_id
                    JOIN users ON users.id = feedback.citizen_id
                    LEFT JOIN departments ON departments.id = feedback.department_id
                    WHERE feedback.department_id = :department_id
                    ORDER BY feedback.id DESC";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":department_id" => $department_id,
            ]);
            return $prep->fetchAll();
        }

        // Ratings of the complaints handled by one staff member.
        public function show_personnel_feedback($personnel_id){
            $fetch = "SELECT feedback.*, complaints.reference_no, complaints.subject,
                        departments.name AS department_name,
                        users.first_name AS citizen_first_name, users.last_name AS citizen_last_name
                    FROM feedback
                    JOIN complaints ON complaints.id = feedback.complaint_id
                    JOIN users ON users.id = feedback.citizen_id
                    LEFT JOIN departments ON departments.id = feedback.department_id
                    WHERE complaints.assigned_personnel_id = :personnel_id
                    ORDER BY feedback.id DESC";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":personnel_id" => $personnel_id,
            ]);
            return $prep->fetchAll();
        }
    }
