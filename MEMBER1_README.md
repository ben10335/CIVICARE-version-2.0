# Civicare – Member 1 implementation

This is the original Civicare project with only Module 1 account-management pages added. The original database SQL is unchanged. **Never re-import `database/civicare_db.sql` over a database containing real work**: that script drops and recreates tables.

## Setup (Windows / XAMPP)
1. Back up the current project and export the current `civicare_db` in phpMyAdmin.
2. Copy the `Civicare` folder into `C:\xampp\htdocs\Civicare` (or apply only the changed files to the team's own project).
3. Start Apache and MySQL. Import `database/civicare_db.sql` only if you are setting up a **fresh, empty** local test database.
4. Open `http://localhost/Civicare/register.php` to register a citizen.
5. Use the existing System Admin test account described in the original SQL header **only on the local testing database**; replace that insecure preset password immediately.
6. Open `staff/citizens.php` as an authorized administrator to verify the citizen; see Pending/Verified/Rejected on `citizen/profile.php`.
7. Open `staff/departments.php` to create departments, then `staff/accounts.php` to create department heads or personnel.

## Pages added
- `register.php` – citizen registration (users and citizen_profiles, transaction)
- `citizen/profile.php` – citizen read and update profile, verification status
- `staff/citizens.php` – administrator search, verify/reject, activate/deactivate citizens
- `staff/departments.php` – department add/edit/activate/deactivate
- `staff/accounts.php` – staff accounts and roles
- `classes/MemberAccounts.php` – PDO prepared statement model

## Existing files modified
- `index.php`, `login.php` – registration links
- `citizen/dashboard.php` – profile link
- `staff/dashboard.php` – links for authorized administrators
- `classes/Auth.php` – `require_verified_citizen()` helper for Module 2
- `civicare_functions.php` – one line that loads `classes/MemberAccounts.php`
- `includes/header.php` – two message strings **only**; leader should approve this shared-file change

## Coordination with members
- Member 2 should call `$auth->require_verified_citizen();` in **every protected complaint submission handler** (including POST), so Pending or Rejected citizens cannot submit. Do not just hide the button.
- Member 3 uses `departments.id` and the staff `department_id` from `users`.
- Member 4 checks roles and uses account authentication from `Auth.php`.
- Leader must review any changes to shared files before merging; no CSS changes made.

## Test checklist
- Registration succeeds; duplicate email gives a safe error; password hashing is used.
- Citizen is Pending, can log in and edit profile, but must not submit a complaint.
- LGU Admin can verify and reject (rejection needs remarks); a verified citizen can pass `require_verified_citizen()`.
- Citizen cannot open `/staff/citizens.php`, `/staff/accounts.php`, or `/staff/departments.php`.
- Department Head cannot create LGU Admin or edit citizens.
- LGU Admin cannot create System Admin or other LGU Admin; System Admin can create LGU Admin.
- Staff account inactive cannot log in; inactive departments cannot be selected for new heads/personnel.
- CSRF protection rejects forged POSTs; all data output is HTML-escaped.
- Run each PHP file through `php -l`; also test manually in a running XAMPP environment.

## Limitations / next iteration
- The module does not implement password-reset workflow, staff password changes, account change audit logs for every operation, or pagination beyond first 200 citizen/staff rows.
- Registration needs a privacy notice and a legitimate verification policy before use with real residents.
- Existing auth login has no brute-force attempt throttling; add it before deployment.
- Verification currently assumes an LGU can verify by consulting real records; it does not implement secure ID document upload or identity assurance.
- On production do not use the seeded default system admin credentials.
