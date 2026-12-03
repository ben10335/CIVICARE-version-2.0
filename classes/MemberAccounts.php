<?php

// Module 1: Citizen Account Management
// Handles citizen registration, profiles, verification,
// committees, and staff accounts using PHP OOP and PDO.

class MemberAccounts
{
    // Database connection
    public function __construct(private PDO $pdo)
    {
    }

    // ==========================================
    // DEPARTMENT MANAGEMENT
    // ==========================================

    // Get all committees or active committees only
    public function departments(bool $activeOnly = false): array
    {
        $sql = "SELECT * FROM departments"
            . ($activeOnly ? " WHERE is_active=1" : "")
            . " ORDER BY name";

        return $this->pdo->query($sql)->fetchAll();
    }

    // Add a new committee or update an existing one
    public function departmentSave(
        ?int $id,
        string $name,
        string $description
    ): void {
        if ($name === '' || mb_strlen($name) > 100) {
            throw new InvalidArgumentException(
                'Enter a committee name (max 100 characters).'
            );
        }

        if ($id) {
            // Update existing committee
            $stmt = $this->pdo->prepare(
                'UPDATE departments
                 SET name=?, description=?
                 WHERE id=?'
            );

            $stmt->execute([$name, $description, $id]);

        } else {
            // A committee deleted earlier but kept for old complaints
            // still holds its name. Adding the same name again brings
            // that one back instead of failing on the duplicate.
            $stmt = $this->pdo->prepare(
                'UPDATE departments
                 SET is_active=1, description=?
                 WHERE name=? AND is_active=0'
            );

            $stmt->execute([$description, $name]);

            if ($stmt->rowCount() > 0) {
                return;
            }

            // Add new committee
            $stmt = $this->pdo->prepare(
                'INSERT INTO departments(name, description)
                 VALUES(?, ?)'
            );

            $stmt->execute([$name, $description]);
        }
    }

    // Activate or deactivate a committee
    public function departmentToggle(int $id): void
    {
        // Check if active staff members belong to the committee
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM users
             WHERE department_id=?
             AND account_status='Active'"
        );

        $stmt->execute([$id]);

        // Check committee status
        $stmt2 = $this->pdo->prepare(
            'SELECT is_active
             FROM departments
             WHERE id=?'
        );

        $stmt2->execute([$id]);

        $active = $stmt2->fetchColumn();

        if ($active === false) {
            throw new InvalidArgumentException(
                'Committee not found.'
            );
        }

        // Prevent deactivation if active staff are assigned
        if (
            (int) $active === 1 &&
            (int) $stmt->fetchColumn() > 0
        ) {
            throw new InvalidArgumentException(
                'Deactivate or move active staff first.'
            );
        }

        // Toggle committee status
        $stmt = $this->pdo->prepare(
            'UPDATE departments
             SET is_active=1-is_active
             WHERE id=?'
        );

        $stmt->execute([$id]);
    }

    // ==========================================
    // DELETE A DEPARTMENT
    // ==========================================

    // How many records point at each committee.
    //
    // Only the four that are a record of something that happened: the
    // staff posted to it, the complaints given to it, the assignment
    // history, and the ratings residents left about its service.
    // Deleting a committee named by any of those would take a piece
    // of the barangay's record with it.
    //
    // The complaint categories are NOT counted. A category's
    // committee is a suggestion about where a new complaint should
    // go, not a record of anything, and the column is allowed to be
    // empty - Others already is. The suggestion is cleared when the
    // committee goes.
    public function departmentUsage(): array
    {
        $fetch = 'SELECT d.id,
                      (SELECT COUNT(*) FROM users u
                        WHERE u.department_id = d.id)
                    + (SELECT COUNT(*) FROM complaints k
                        WHERE k.department_id = d.id)
                    + (SELECT COUNT(*) FROM complaint_assignments a
                        WHERE a.department_id = d.id)
                    + (SELECT COUNT(*) FROM feedback f
                        WHERE f.department_id = d.id) AS used
                  FROM departments d';

        $stmt = $this->pdo->query($fetch);

        $counts = [];

        foreach ($stmt->fetchAll() as $row) {
            $counts[(int) $row['id']] = (int) $row['used'];
        }

        return $counts;
    }

    // Delete a committee.
    //
    // The check is made here and not left to the database, so the
    // person is told in words what is in the way instead of being
    // shown a foreign key error.
    public function departmentDelete($id): void
    {
        $id = (int) $id;

        $counts = $this->departmentUsage();

        if (!isset($counts[$id])) {
            throw new InvalidArgumentException(
                'That committee no longer exists.'
            );
        }

        // A committee already named by staff, complaints or ratings
        // cannot leave the database without taking that record with
        // it. It is taken off the list and out of every choice
        // instead, and old complaints still show its name.
        $in_use = $counts[$id] > 0;

        if ($in_use) {
            $stmt = $this->pdo->prepare(
                "SELECT COUNT(*)
                 FROM users
                 WHERE department_id=?
                 AND account_status='Active'"
            );

            $stmt->execute([$id]);

            if ((int) $stmt->fetchColumn() > 0) {
                throw new InvalidArgumentException(
                    'Move or deactivate the active staff in this committee first.'
                );
            }
        }

        // The two steps go together: a category left pointing at a
        // committee that no longer exists would break the next time
        // somebody opened the categories page.
        $this->pdo->beginTransaction();

        try {

            $stmt = $this->pdo->prepare(
                'UPDATE complaint_categories
                 SET default_department_id = NULL
                 WHERE default_department_id = ?'
            );

            $stmt->execute([$id]);

            $stmt = $this->pdo->prepare(
                $in_use
                    ? 'UPDATE departments SET is_active=0 WHERE id=?'
                    : 'DELETE FROM departments WHERE id=?'
            );

            $stmt->execute([$id]);

            $this->pdo->commit();

        } catch (Throwable $e) {

            $this->pdo->rollBack();

            throw $e;
        }
    }

    // ==========================================
    // CITIZEN REGISTRATION
    // ==========================================

    // Register a new citizen account
    public function register(array $v): void
    {
        // Validate citizen information
        $this->validBasic($v, true);

        // Validate birthdate
        if (
            !isset($v['birthdate']) ||
            !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v['birthdate']) ||
            !strtotime($v['birthdate']) ||
            $v['birthdate'] > date('Y-m-d')
        ) {
            throw new InvalidArgumentException(
                'Enter a valid birthdate.'
            );
        }

        // Check required address fields
        if (
            trim($v['house_street'] ?? '') === '' ||
            trim($v['purok'] ?? '') === ''
        ) {
            throw new InvalidArgumentException(
                'Address and purok are required.'
            );
        }

        // Check address length
        if (
            mb_strlen($v['house_street']) > 150 ||
            mb_strlen($v['purok']) > 50
        ) {
            throw new InvalidArgumentException(
                'Address is too long.'
            );
        }

        // Start database transaction
        $this->pdo->beginTransaction();

        try {
            // Insert citizen account into users table
            $stmt = $this->pdo->prepare(
                "INSERT INTO users(
                    role,
                    first_name,
                    middle_name,
                    last_name,
                    email,
                    password_hash,
                    contact_number
                )
                VALUES('citizen', ?, ?, ?, ?, ?, ?)"
            );

            $stmt->execute([
                $v['first_name'],
                $v['middle_name'] ?? null,
                $v['last_name'],
                strtolower($v['email']),
                password_hash($v['password'], PASSWORD_DEFAULT),
                $v['contact_number'] ?? null
            ]);

            // Get the newly created user ID
            $id = $this->pdo->lastInsertId();

            // Insert citizen profile information
            //
            // The account is made Verified straight away. Residents do
            // not sign themselves up any more: the barangay office makes
            // the account from the records it already holds, so the
            // person has been identified before the row exists and there
            // is nobody left to check them against. Leaving the row
            // Pending would only lock out a resident the office itself
            // vouched for.
            //
            // verified_by stays NULL because the office made the account
            // rather than decided on one. Who made it is in the activity
            // log under citizen_registered.
            $stmt = $this->pdo->prepare(
                "INSERT INTO citizen_profiles(
                    user_id,
                    birthdate,
                    house_street,
                    purok,
                    verification_status,
                    verified_at
                )
                VALUES(?, ?, ?, ?, 'Verified', NOW())"
            );

            $stmt->execute([
                $id,
                $v['birthdate'],
                $v['house_street'],
                $v['purok']
            ]);

            // Save both records
            $this->pdo->commit();

        } catch (Throwable $e) {
            // Undo changes if an error occurs
            $this->pdo->rollBack();
            throw $e;
        }
    }

    // ==========================================
    // INPUT VALIDATION
    // ==========================================

    // Validate names, email, contact number, and password
    private function validBasic(
        array $v,
        bool $password = false
    ): void {
        $fields = [
            'first_name' => 50,
            'last_name'  => 50,
            'email'      => 100
        ];

        foreach ($fields as $field => $max) {
            if (
                trim($v[$field] ?? '') === '' ||
                mb_strlen($v[$field]) > $max
            ) {
                throw new InvalidArgumentException(
                    'Check your name and email fields.'
                );
            }
        }

        // Validate email format
        if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException(
                'Invalid email address.'
            );
        }

        // Validate optional fields
        if (
            mb_strlen($v['middle_name'] ?? '') > 50 ||
            mb_strlen($v['contact_number'] ?? '') > 20
        ) {
            throw new InvalidArgumentException(
                'A field is too long.'
            );
        }

        // Validate password length
        if (
            $password &&
            (
                strlen($v['password'] ?? '') < 10 ||
                strlen($v['password']) > 72
            )
        ) {
            throw new InvalidArgumentException(
                'Password must have 10 to 72 characters.'
            );
        }
    }

    // ==========================================
    // CITIZEN PROFILE MANAGEMENT
    // ==========================================

    // Get citizen information using the user ID
    public function citizen(int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                u.*,
                c.birthdate,
                c.house_street,
                c.purok,
                c.verification_status,
                c.verification_remarks,
                c.verified_at
             FROM users u
             JOIN citizen_profiles c
                ON u.id = c.user_id
             WHERE u.id=?
             AND u.role='citizen'"
        );

        $stmt->execute([$userId]);

        return $stmt->fetch() ?: null;
    }

    // Update an existing citizen profile
    public function updateProfile(int $id, array $v): void
    {
        // Validate the submitted information
        $this->validBasic($v);

        if (
            trim($v['house_street'] ?? '') === '' ||
            trim($v['purok'] ?? '') === ''
        ) {
            throw new InvalidArgumentException(
                'Address and purok required.'
            );
        }

        if (
            mb_strlen($v['house_street']) > 150 ||
            mb_strlen($v['purok']) > 50
        ) {
            throw new InvalidArgumentException(
                'Address is too long.'
            );
        }

        // Start transaction
        $this->pdo->beginTransaction();

        try {
            // Update users table
            $stmt = $this->pdo->prepare(
                "UPDATE users
                 SET
                    first_name=?,
                    middle_name=?,
                    last_name=?,
                    email=?,
                    contact_number=?
                 WHERE id=?
                 AND role='citizen'"
            );

            $stmt->execute([
                $v['first_name'],
                $v['middle_name'] ?? null,
                $v['last_name'],
                strtolower($v['email']),
                $v['contact_number'] ?? null,
                $id
            ]);

            // Update citizen_profiles table
            $stmt = $this->pdo->prepare(
                'UPDATE citizen_profiles
                 SET house_street=?, purok=?
                 WHERE user_id=?'
            );

            $stmt->execute([
                $v['house_street'],
                $v['purok'],
                $id
            ]);

            // Save changes
            $this->pdo->commit();

        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    // ==========================================
    // CITIZEN ACCOUNT VERIFICATION
    // ==========================================

    // List citizens with optional status and search filters
    public function listCitizens(
        string $status = '',
        string $search = ''
    ): array {
        $sql = "SELECT
                    u.id,
                    u.first_name,
                    u.last_name,
                    u.email,
                    u.contact_number,
                    u.account_status,
                    c.verification_status,
                    c.created_at
                FROM users u
                JOIN citizen_profiles c
                    ON c.user_id = u.id
                WHERE u.role='citizen'
                AND u.account_status <> 'Deleted'";

        $params = [];

        // Filter by verification status
        if (
            in_array(
                $status,
                ['Pending', 'Verified', 'Rejected'],
                true
            )
        ) {
            $sql .= ' AND c.verification_status=?';
            $params[] = $status;
        }

        // Search by citizen name or email
        if ($search !== '') {
            $sql .= ' AND (
                u.first_name LIKE ?
                OR u.last_name LIKE ?
                OR u.email LIKE ?
            )';

            $query = '%' . $search . '%';

            array_push(
                $params,
                $query,
                $query,
                $query
            );
        }

        // Show newest citizen accounts first
        $sql .= ' ORDER BY c.created_at DESC LIMIT 200';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    // Resident accounts for the System Administrator.
    //
    // Only the columns needed to look after an account are read. The
    // contact number, the birthdate, and the address stay in the
    // database, so they cannot leak through the page, the HTML source,
    // or a download.
    public function listCitizenAccounts(
        string $status = '',
        string $search = ''
    ): array {
        $sql = "SELECT
                    u.id,
                    u.first_name,
                    u.last_name,
                    u.email,
                    u.account_status,
                    u.last_login_at,
                    c.verification_status,
                    c.created_at
                FROM users u
                JOIN citizen_profiles c
                    ON c.user_id = u.id
                WHERE u.role='citizen'
                AND u.account_status <> 'Deleted'";

        $params = [];

        if (
            in_array(
                $status,
                ['Pending', 'Verified', 'Rejected'],
                true
            )
        ) {
            $sql .= ' AND c.verification_status=?';
            $params[] = $status;
        }

        if ($search !== '') {
            $sql .= ' AND (
                u.first_name LIKE ?
                OR u.last_name LIKE ?
                OR u.email LIKE ?
            )';

            $query = '%' . $search . '%';

            array_push(
                $params,
                $query,
                $query,
                $query
            );
        }

        $sql .= ' ORDER BY c.created_at DESC LIMIT 200';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    // ==========================================
    // STAFF ACCOUNT MANAGEMENT
    // ==========================================

    // Get staff and administrator accounts.
    //
    // The filters are optional, so a call with no arguments behaves
    // exactly as it did before. The created and last-login columns were
    // added for the account-management screen; no column was removed.
    public function listStaff(
        string $role = '',
        string $department = '',
        string $status = '',
        string $search = ''
    ): array {
        $sql = "SELECT
                    u.id,
                    u.first_name,
                    u.last_name,
                    u.email,
                    u.role,
                    u.account_status,
                    u.department_id,
                    u.created_at,
                    u.last_login_at,
                    d.name AS department_name
                FROM users u
                LEFT JOIN departments d
                    ON u.department_id = d.id
                WHERE u.role <> 'citizen'
                AND u.account_status <> 'Deleted'";

        $params = [];

        if (
            in_array(
                $role,
                ['system_admin', 'secretary', 'kapitan', 'dept_head'],
                true
            )
        ) {
            $sql .= ' AND u.role=?';
            $params[] = $role;
        }

        if ($department !== '' && ctype_digit($department)) {
            $sql .= ' AND u.department_id=?';
            $params[] = (int) $department;
        }

        if (in_array($status, ['Active', 'Inactive'], true)) {
            $sql .= ' AND u.account_status=?';
            $params[] = $status;
        }

        if ($search !== '') {
            $sql .= ' AND (
                u.first_name LIKE ?
                OR u.last_name LIKE ?
                OR u.email LIKE ?
            )';

            $query = '%' . $search . '%';

            array_push(
                $params,
                $query,
                $query,
                $query
            );
        }

        $sql .= ' ORDER BY u.created_at DESC LIMIT 200';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    // ==========================================
    // PASSWORD RESET
    // ==========================================

    // Replace one account's password with a new one.
    //
    // Only the hash is written. The password itself is never stored,
    // never logged, and never read back from the database.
    //
    // The refusals below are the safeguard against a System
    // Administrator giving itself a way into barangay operations: an
    // Barangay Secretary account and another System Administrator
    // account cannot be reset from here at all.
    public function resetPassword(
        int $id,
        string $password,
        string $actorRole
    ): string {
        if ($actorRole !== 'system_admin') {
            throw new InvalidArgumentException(
                'You cannot reset passwords.'
            );
        }

        // Same length rule as account creation.
        if (
            strlen($password) < 10 ||
            strlen($password) > 72
        ) {
            throw new InvalidArgumentException(
                'Password must have 10 to 72 characters.'
            );
        }

        $stmt = $this->pdo->prepare(
            'SELECT role
             FROM users
             WHERE id=?'
        );

        $stmt->execute([$id]);

        $role = $stmt->fetchColumn();

        if ($role === false) {
            throw new InvalidArgumentException(
                'That account was not found.'
            );
        }

        if (
            !in_array(
                $role,
                ['citizen', 'dept_head'],
                true
            )
        ) {
            throw new InvalidArgumentException(
                'You cannot reset the password of this account.'
            );
        }

        $stmt = $this->pdo->prepare(
            'UPDATE users
             SET password_hash=?
             WHERE id=?'
        );

        $stmt->execute([
            password_hash($password, PASSWORD_DEFAULT),
            $id
        ]);

        return $role;
    }

    // Create Barangay Secretary or Committee Head accounts
    public function createStaff(
        array $v,
        string $actorRole
    ): void {
        // Determine roles the administrator can create
        $allowed = $actorRole === 'system_admin'
            ? ['secretary', 'kapitan', 'dept_head']
            : ['dept_head'];

        // Check allowed role
        if (!in_array($v['role'] ?? '', $allowed, true)) {
            throw new InvalidArgumentException(
                'You cannot create that role.'
            );
        }

        // Validate staff information
        $this->validBasic($v, true);

        $department = null;

        // Committee Heads need a committee
        if ($v['role'] === 'dept_head') {
            $department = (int) ($v['department_id'] ?? 0);

            // Check if the selected committee is active
            $stmt = $this->pdo->prepare(
                'SELECT COUNT(*)
                 FROM departments
                 WHERE id=?
                 AND is_active=1'
            );

            $stmt->execute([$department]);

            if ((int) $stmt->fetchColumn() !== 1) {
                throw new InvalidArgumentException(
                    'Select an active committee.'
                );
            }
        }

        // Insert the new staff account
        $stmt = $this->pdo->prepare(
            'INSERT INTO users(
                role,
                first_name,
                middle_name,
                last_name,
                email,
                password_hash,
                contact_number,
                department_id,
                position
            )
            VALUES(?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        $stmt->execute([
            $v['role'],
            $v['first_name'],
            $v['middle_name'] ?? null,
            $v['last_name'],
            strtolower($v['email']),
            password_hash($v['password'], PASSWORD_DEFAULT),
            $v['contact_number'] ?? null,
            $department,
            trim($v['position'] ?? '') ?: null
        ]);
    }

    // ==========================================
    // ACCOUNT ACTIVATION / DEACTIVATION
    // ==========================================

    // Activate or deactivate an account
    public function toggleUser(
        int $id,
        int $actor,
        string $actorRole
    ): void {
        // Prevent administrator from deactivating own account
        if ($id === $actor) {
            throw new InvalidArgumentException(
                'You cannot deactivate your own account.'
            );
        }

        // Get the role of the selected account
        $stmt = $this->pdo->prepare(
            'SELECT role
             FROM users
             WHERE id=?'
        );

        $stmt->execute([$id]);

        $role = $stmt->fetchColumn();

        // Restrict account management
        if (
            $role === false ||
            $role === 'system_admin' ||
            (
                $actorRole !== 'system_admin' &&
                in_array($role, ['secretary', 'kapitan'], true)
            )
        ) {
            throw new InvalidArgumentException(
                'You cannot change this account.'
            );
        }

        // Toggle account status
        $stmt = $this->pdo->prepare(
            "UPDATE users
             SET account_status =
                IF(account_status='Active', 'Inactive', 'Active')
             WHERE id=? AND account_status <> 'Deleted'"
        );

        $stmt->execute([$id]);
    }

    // ==========================================
    // DELETE AN ACCOUNT
    // ==========================================

    // Delete an account. The same people who may turn an account off
    // may delete it. The row itself stays, marked Deleted, because the
    // complaints, ratings and sign-in records it made still name it;
    // it leaves every list and can never log in again.
    public function deleteUser(
        int $id,
        int $actor,
        string $actorRole
    ): void {
        if ($id === $actor) {
            throw new InvalidArgumentException(
                'You cannot delete your own account.'
            );
        }

        $stmt = $this->pdo->prepare(
            'SELECT role
             FROM users
             WHERE id=?'
        );

        $stmt->execute([$id]);

        $role = $stmt->fetchColumn();

        if (
            $role === false ||
            $role === 'system_admin' ||
            (
                $actorRole !== 'system_admin' &&
                in_array($role, ['secretary', 'kapitan'], true)
            )
        ) {
            throw new InvalidArgumentException(
                'You cannot delete this account.'
            );
        }

        $stmt = $this->pdo->prepare(
            "UPDATE users
             SET account_status = 'Deleted'
             WHERE id=?"
        );

        $stmt->execute([$id]);
    }
}
