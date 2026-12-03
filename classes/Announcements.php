<?php

    // =================================================================
    // Announcements.php  -  Module 7 (Member 5)
    // All database work for public advisories, announcements,
    // and community updates.
    // =================================================================

    class Announcements{

        private $pdo;

        public function __construct(PDO $pdo){
            $this->pdo = $pdo;
        }

        // The three kinds of announcement, as stored in the database.
        public function types(){
            return ["Service Advisory", "Public Announcement", "Community Update"];
        }

        // The statuses offered in the staff list.
        public function statuses(){
            return ["Published", "Archived"];
        }

        // =============================================================
        // PUBLIC SIDE
        // Residents only ever see rows that are Published and whose
        // publish date has already passed.
        // =============================================================

        public function show_public_announcements($type = "", $search = ""){

            $sql = "SELECT a.id,
                           a.title,
                           a.content,
                           a.announcement_type,
                           a.publish_at,
                           CONCAT(u.first_name, ' ', u.last_name) AS posted_by
                    FROM announcements a
                    INNER JOIN users u ON u.id = a.created_by
                    WHERE a.status = 'Published'
                      AND a.publish_at IS NOT NULL
                      AND a.publish_at <= NOW()";

            $values = [];

            if($type !== ""){
                $sql = $sql . " AND a.announcement_type = ?";
                $values[] = $type;
            }

            if($search !== ""){
                $sql = $sql . " AND (a.title LIKE ? OR a.content LIKE ?)";
                $values[] = "%" . $search . "%";
                $values[] = "%" . $search . "%";
            }

            $sql = $sql . " ORDER BY a.publish_at DESC";

            $statement = $this->pdo->prepare($sql);
            $statement->execute($values);

            return $statement->fetchAll();
        }

        public function show_public_announcement($id){

            $sql = "SELECT a.id,
                           a.title,
                           a.content,
                           a.announcement_type,
                           a.publish_at,
                           a.updated_at,
                           CONCAT(u.first_name, ' ', u.last_name) AS posted_by
                    FROM announcements a
                    INNER JOIN users u ON u.id = a.created_by
                    WHERE a.id = ?
                      AND a.status = 'Published'
                      AND a.publish_at IS NOT NULL
                      AND a.publish_at <= NOW()";

            $statement = $this->pdo->prepare($sql);
            $statement->execute([$id]);

            return $statement->fetchAll();
        }

        // A short list for the sidebar of a single announcement.
        public function show_other_published($exclude_id, $limit = 5){

            $limit = (int) $limit;

            $sql = "SELECT id, title, announcement_type, publish_at
                    FROM announcements
                    WHERE status = 'Published'
                      AND publish_at IS NOT NULL
                      AND publish_at <= NOW()
                      AND id <> ?
                    ORDER BY publish_at DESC
                    LIMIT " . $limit;

            $statement = $this->pdo->prepare($sql);
            $statement->execute([$exclude_id]);

            return $statement->fetchAll();
        }

        // The newest few, for the dashboard summary cards.
        public function show_latest_published($limit = 3){

            $limit = (int) $limit;

            $sql = "SELECT id, title, announcement_type, publish_at
                    FROM announcements
                    WHERE status = 'Published'
                      AND publish_at IS NOT NULL
                      AND publish_at <= NOW()
                    ORDER BY publish_at DESC
                    LIMIT " . $limit;

            $statement = $this->pdo->query($sql);

            return $statement->fetchAll();
        }

        // =============================================================
        // STAFF SIDE
        // Staff see every row, whatever the status.
        // =============================================================

        public function show_announcements($status = "", $sort = "newest", $type = ""){

            $sql = "SELECT a.id,
                           a.title,
                           a.announcement_type,
                           a.status,
                           a.publish_at,
                           a.created_at,
                           CONCAT(u.first_name, ' ', u.last_name) AS created_by_name
                    FROM announcements a
                    INNER JOIN users u ON u.id = a.created_by";

            $values = [];
            $conditions = [];

            if($status !== ""){
                $conditions[] = "a.status = ?";
                $values[] = $status;
            }
            if($type !== ""){
                $conditions[] = "a.announcement_type = ?";
                $values[] = $type;
            }
            if($conditions){
                $sql .= " WHERE " . implode(" AND ", $conditions);
            }

            $order = $sort === "oldest" ? "ASC" : "DESC";
            $sql .= " ORDER BY a.created_at $order, a.id $order";

            $statement = $this->pdo->prepare($sql);
            $statement->execute($values);

            return $statement->fetchAll();
        }

        public function show_announcement($id){

            $sql = "SELECT * FROM announcements WHERE id = ?";

            $statement = $this->pdo->prepare($sql);
            $statement->execute([$id]);

            return $statement->fetchAll();
        }

        public function insert_announcement($title, $content, $type, $status, $publish_at, $created_by){

            $sql = "INSERT INTO announcements
                        (title, content, announcement_type, status, publish_at, created_by)
                    VALUES (?, ?, ?, ?, ?, ?)";

            $statement = $this->pdo->prepare($sql);

            return $statement->execute([
                $title,
                $content,
                $type,
                $status,
                $publish_at,
                $created_by
            ]);
        }

        public function update_announcement($title, $content, $type, $updated_by, $id){

            $sql = "UPDATE announcements
                    SET title             = ?,
                        content           = ?,
                        announcement_type = ?,
                        updated_by        = ?
                    WHERE id = ?";

            $statement = $this->pdo->prepare($sql);

            return $statement->execute([
                $title,
                $content,
                $type,
                $updated_by,
                $id
            ]);
        }

        // Archiving keeps the announcement available in the staff list.
        public function set_announcement_status($status, $updated_by, $id){

            $sql = "UPDATE announcements
                    SET status = ?, updated_by = ?
                    WHERE id = ?";

            $statement = $this->pdo->prepare($sql);

            return $statement->execute([$status, $updated_by, $id]);
        }

        public function delete_announcement($id){
            $statement = $this->pdo->prepare("DELETE FROM announcements WHERE id = ?");
            $statement->execute([$id]);
            return $statement->rowCount() > 0;
        }

        // Counts for the page intro: how many drafts, published, archived.
        public function count_by_status(){

            $sql = "SELECT status, COUNT(*) AS total
                    FROM announcements
                    GROUP BY status";

            $rows = $this->pdo->query($sql)->fetchAll();

            $counts = ["Draft" => 0, "Published" => 0, "Archived" => 0];

            foreach($rows as $row){
                $counts[$row["status"]] = (int) $row["total"];
            }

            return $counts;
        }
    }
