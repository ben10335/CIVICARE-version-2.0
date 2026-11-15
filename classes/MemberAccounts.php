<?php
    // Module 1: Citizen Account Management
    // Works with the users, citizen_profiles, and departments tables.
    class MemberAccounts{
        function __construct(private PDO $pdo){}

        // Departments

        public function show_departments(){
            $fetch = "SELECT * FROM departments ORDER BY name";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute();
            return $prep->fetchAll();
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

        public function show_department_by_name($name){
            $fetch = "SELECT * FROM departments WHERE name = :name";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":name" => $name,
            ]);
            return $prep->fetchAll();
        }

        public function insert_department($name, $description){
            $insert = "INSERT INTO departments(name, description) VALUES(:name, :description)";
            $prep = $this->pdo->prepare($insert);
            return $prep->execute([
                ":name"        => $name,
                ":description" => $description,
            ]);
        }

        public function update_department($name, $description, $id){
            $update = "UPDATE departments SET name = :name, description = :description WHERE id = :id";
            $prep = $this->pdo->prepare($update);
            return $prep->execute([
                ":name"        => $name,
                ":description" => $description,
                ":id"          => $id,
            ]);
        }

        // $is_active is 1 (active) or 0 (inactive).
        public function set_department_status($is_active, $id){
            $update = "UPDATE departments SET is_active = :is_active WHERE id = :id";
            $prep = $this->pdo->prepare($update);
            return $prep->execute([
                ":is_active" => $is_active,
                ":id"        => $id,
            ]);
        }

        // Active staff accounts that belong to a department.
        public function show_active_staff($department_id){
            $fetch = "SELECT id FROM users WHERE department_id = :department_id AND account_status = 'Active'";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":department_id" => $department_id,
            ]);
            return $prep->fetchAll();
        }

        // Citizens

        // Registration saves to two tables. The transaction makes sure
        // both rows are saved, or neither is saved if an error happens.
        public function insert_citizen($first_name, $middle_name, $last_name, $email, $password_hash, $contact_number, $birthdate, $house_street, $purok){
            $insert_user = "INSERT INTO users(role, first_name, middle_name, last_name, email, password_hash, contact_number)
                    VALUES('citizen', :first_name, :middle_name, :last_name, :email, :password_hash, :contact_number)";

            $insert_profile = "INSERT INTO citizen_profiles(user_id, birthdate, house_street, purok)
                    VALUES(:user_id, :birthdate, :house_street, :purok)";

            try{
                $this->pdo->beginTransaction();

                $prep = $this->pdo->prepare($insert_user);
                $prep->execute([
                    ":first_name"     => $first_name,
                    ":middle_name"    => $middle_name,
                    ":last_name"      => $last_name,
                    ":email"          => $email,
                    ":password_hash"  => $password_hash,
                    ":contact_number" => $contact_number,
                ]);

                // The id of the user that was just inserted.
                $user_id = $this->pdo->lastInsertId();

                $prep = $this->pdo->prepare($insert_profile);
                $prep->execute([
                    ":user_id"      => $user_id,
                    ":birthdate"    => $birthdate,
                    ":house_street" => $house_street,
                    ":purok"        => $purok,
                ]);

                $this->pdo->commit();
                return true;
            }catch(PDOException $e){
                $this->pdo->rollBack();
                throw $e;
            }
        }

        // One citizen's account and profile together.
        public function show_citizen($user_id){
            $fetch = "SELECT users.*, citizen_profiles.birthdate, citizen_profiles.house_street, citizen_profiles.purok,
                        citizen_profiles.verification_status, citizen_profiles.verification_remarks, citizen_profiles.verified_at
                    FROM users
                    JOIN citizen_profiles ON citizen_profiles.user_id = users.id
                    WHERE users.id = :user_id AND users.role = 'citizen'";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":user_id" => $user_id,
            ]);
            return $prep->fetchAll();
        }

        // Updates two tables, so it also uses a transaction.
        public function update_citizen($first_name, $middle_name, $last_name, $email, $contact_number, $house_street, $purok, $id){
            $update_user = "UPDATE users SET first_name = :first_name, middle_name = :middle_name, last_name = :last_name,
                    email = :email, contact_number = :contact_number
                    WHERE id = :id AND role = 'citizen'";

            $update_profile = "UPDATE citizen_profiles SET house_street = :house_street, purok = :purok
                    WHERE user_id = :user_id";

            try{
                $this->pdo->beginTransaction();

                $prep = $this->pdo->prepare($update_user);
                $prep->execute([
                    ":first_name"     => $first_name,
                    ":middle_name"    => $middle_name,
                    ":last_name"      => $last_name,
                    ":email"          => $email,
                    ":contact_number" => $contact_number,
                    ":id"             => $id,
                ]);

                $prep = $this->pdo->prepare($update_profile);
                $prep->execute([
                    ":house_street" => $house_street,
                    ":purok"        => $purok,
                    ":user_id"      => $id,
                ]);

                $this->pdo->commit();
                return true;
            }catch(PDOException $e){
                $this->pdo->rollBack();
                throw $e;
            }
        }

        // Lists citizens. $status may be "" (all), Pending, Verified, or Rejected.
        // $search may be "" (all) or part of a name or email.
        // PDO does not allow the same placeholder twice, so the status is
        // passed two times and the search three times with different names.
        public function show_citizens($status, $search){
            $fetch = "SELECT users.id, users.first_name, users.last_name, users.email, users.contact_number,
                        users.account_status, citizen_profiles.verification_status, citizen_profiles.created_at
                    FROM users
                    JOIN citizen_profiles ON citizen_profiles.user_id = users.id
                    WHERE users.role = 'citizen'
                    AND (:all_status = '' OR citizen_profiles.verification_status = :status)
                    AND (users.first_name LIKE :search1 OR users.last_name LIKE :search2 OR users.email LIKE :search3)
                    ORDER BY citizen_profiles.created_at DESC
                    LIMIT 200";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":all_status" => $status,
                ":status"     => $status,
                ":search1"    => "%" . $search . "%",
                ":search2"    => "%" . $search . "%",
                ":search3"    => "%" . $search . "%",
            ]);
            return $prep->fetchAll();
        }

        // Saves the administrator's decision: Verified or Rejected.
        public function verify_citizen($verification_status, $verification_remarks, $verified_by, $user_id){
            $update = "UPDATE citizen_profiles SET verification_status = :verification_status,
                    verification_remarks = :verification_remarks, verified_by = :verified_by, verified_at = NOW()
                    WHERE user_id = :user_id";
            $prep = $this->pdo->prepare($update);
            return $prep->execute([
                ":verification_status"  => $verification_status,
                ":verification_remarks" => $verification_remarks,
                ":verified_by"          => $verified_by,
                ":user_id"              => $user_id,
            ]);
        }

        // Returns true when the citizen's account is Verified.
        public function is_verified($user_id){
            $fetch = "SELECT user_id FROM citizen_profiles WHERE user_id = :user_id AND verification_status = 'Verified'";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute([
                ":user_id" => $user_id,
            ]);
            $rows = $prep->fetchAll();

            if(count($rows) === 1){
                return true;
            }
            return false;
        }

        // Staff accounts

        public function show_staff(){
            $fetch = "SELECT users.id, users.first_name, users.last_name, users.email, users.role,
                        users.account_status, users.department_id, departments.name AS department_name
                    FROM users
                    LEFT JOIN departments ON departments.id = users.department_id
                    WHERE users.role <> 'citizen'
                    ORDER BY users.created_at DESC
                    LIMIT 200";
            $prep = $this->pdo->prepare($fetch);
            $prep->execute();
            return $prep->fetchAll();
        }

        public function insert_staff($role, $first_name, $middle_name, $last_name, $email, $password_hash, $contact_number, $department_id, $position){
            $insert = "INSERT INTO users(role, first_name, middle_name, last_name, email, password_hash, contact_number, department_id, position)
                    VALUES(:role, :first_name, :middle_name, :last_name, :email, :password_hash, :contact_number, :department_id, :position)";
            $prep = $this->pdo->prepare($insert);
            return $prep->execute([
                ":role"           => $role,
                ":first_name"     => $first_name,
                ":middle_name"    => $middle_name,
                ":last_name"      => $last_name,
                ":email"          => $email,
                ":password_hash"  => $password_hash,
                ":contact_number" => $contact_number,
                ":department_id"  => $department_id,
                ":position"       => $position,
            ]);
        }

        // $account_status is Active or Inactive.
        public function set_account_status($account_status, $id){
            $update = "UPDATE users SET account_status = :account_status WHERE id = :id";
            $prep = $this->pdo->prepare($update);
            return $prep->execute([
                ":account_status" => $account_status,
                ":id"             => $id,
            ]);
        }

        // Rules for activating or deactivating an account:
        // nobody can change their own account, nobody can change a
        // System Administrator, and only a System Administrator can
        // change an LGU Administrator.
        public function can_change_account($target_id, $target_role, $actor_id, $actor_role){
            if($target_id == $actor_id){
                return false;
            }

            if($target_role === "system_admin"){
                return false;
            }

            if($target_role === "lgu_admin" && $actor_role !== "system_admin"){
                return false;
            }

            return true;
        }
    }
