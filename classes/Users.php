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

        // How many accounts there are, for the System Administrator
        // dashboard. Counts only. No name, email, or contact number is
        // read, so nothing private leaves the database.
        public function show_account_counts(){
            $fetch = "SELECT
                        COUNT(*) AS total_accounts,
                        SUM(role = 'citizen') AS resident_accounts,
                        SUM(role <> 'citizen') AS staff_accounts,
                        SUM(account_status = 'Active') AS active_accounts,
                        SUM(account_status = 'Inactive') AS inactive_accounts
                    FROM users";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute();
            return $prep->fetchAll();
        }

        // How many accounts there are of each role, for the dashboard.
        public function show_role_counts(){
            $fetch = "SELECT role, COUNT(*) AS total,
                        SUM(account_status = 'Active') AS active
                    FROM users
                    GROUP BY role";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute();
            return $prep->fetchAll();
        }

        // How many resident accounts sit at each verification status.
        // The System Administrator watches these numbers but does not
        // decide; verification belongs to the LGU Administrator.
        public function show_verification_counts(){
            $fetch = "SELECT verification_status, COUNT(*) AS total
                    FROM citizen_profiles
                    GROUP BY verification_status";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute();
            return $prep->fetchAll();
        }

        // How many resident accounts are still waiting for a decision.
        public function show_pending_verification_count(){
            $fetch = "SELECT COUNT(*) AS total FROM citizen_profiles
                    WHERE verification_status = 'Pending'";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute();
            return $prep->fetchAll();
        }

        // Saves a new password. Only the hash is written; the password
        // itself is never stored, logged, or read back.
        public function show_avatar($id){
            $fetch = "SELECT avatar FROM users WHERE id = :id";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":id" => $id,
            ]);
            return $prep->fetchAll();
        }

        public function update_avatar($avatar, $id){
            $update = "UPDATE users SET avatar = :avatar WHERE id = :id";
            $prep = $this->pdo->prepare($update);
            return $prep->execute([
                ":avatar" => $avatar,
                ":id"     => $id,
            ]);
        }

        public function update_password($id, $password_hash){
            $update = "UPDATE users SET password_hash = :password_hash WHERE id = :id";
            $prep = $this->pdo->prepare($update);
            return $prep->execute([
                ":password_hash" => $password_hash,
                ":id"            => $id,
            ]);
        }
    }