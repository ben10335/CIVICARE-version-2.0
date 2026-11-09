<?php
    // Table: users
    // Only the methods needed for login are here for now.
    // Account management methods are added in Module 1 and staff management.
    class Users{
        function __construct(private PDO $pdo){}

        public function show_update_data($id){
            $fetch = "SELECT * FROM users WHERE id = :id";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":id" => $id,
            ]);
            return $prep->fetchAll();
        }

        public function show_by_email($email){
            $fetch = "SELECT * FROM users WHERE email = :email";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":email" => $email,
            ]);
            return $prep->fetchAll();
        }

        public function update_last_login($id){
            $update = "UPDATE users SET last_login_at = NOW() WHERE id = :id";
            $prep = $this->pdo->prepare($update);
            return $prep->execute([
                ":id" => $id,
            ]);
        }
    }
