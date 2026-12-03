-- =====================================================================
-- Civicare - Secretary and Kapitan
--
-- Run this ONCE on a database that already has data in it. A database
-- imported fresh from database/civicare_db.sql already has everything
-- in this file and does not need it.
--
-- phpMyAdmin: pick civicare_db on the left, open the SQL tab, paste
-- this in, press Go.
--
-- WHAT CHANGES
--   1. The role "lgu_admin" is renamed to "secretary". The account and
--      everything it owns stay exactly as they are - only the name of
--      the role changes.
--   2. A new role "kapitan" is added.
--   3. Three columns are added to complaints, to record a complaint
--      the Secretary has forwarded to the Kapitan.
--
-- Nothing is deleted. No complaint, no photo, and no account is
-- touched apart from the role name.
-- =====================================================================

USE civicare_db;

-- ---------------------------------------------------------------------
-- 1. The role list
--
-- This is done in three steps on purpose. A single ALTER that dropped
-- "lgu_admin" while rows still carried it would turn those rows into
-- an empty role and lock the administrator out of the system. So the
-- old name and the new name are both allowed for a moment, the rows
-- are moved across, and only then is the old name dropped.
-- ---------------------------------------------------------------------

-- Step 1 of 3: allow both names at the same time.
ALTER TABLE users
    MODIFY role ENUM('system_admin','lgu_admin','secretary','kapitan','dept_head','citizen') NOT NULL;

-- Step 2 of 3: move every LGU Administrator over to the new name.
UPDATE users SET role = 'secretary' WHERE role = 'lgu_admin';

-- Step 3 of 3: drop the old name now that nothing uses it.
ALTER TABLE users
    MODIFY role ENUM('system_admin','secretary','kapitan','dept_head','citizen') NOT NULL;

-- ---------------------------------------------------------------------
-- 2. Forwarding a complaint to the Kapitan
--
-- A forwarded complaint does not leave the Secretary's list. These
-- columns only record that it was passed up, by whom, when, and why.
-- A complaint that was never forwarded has NULL in all three.
-- ---------------------------------------------------------------------
ALTER TABLE complaints
    ADD COLUMN forwarded_at  DATETIME     NULL AFTER resolved_at,
    ADD COLUMN forwarded_by  INT UNSIGNED NULL AFTER forwarded_at,
    ADD COLUMN forward_note  VARCHAR(255) NULL AFTER forwarded_by,
    ADD KEY idx_complaints_forwarded (forwarded_at),
    ADD CONSTRAINT fk_complaints_forwarded_by
        FOREIGN KEY (forwarded_by) REFERENCES users (id)
        ON UPDATE RESTRICT ON DELETE RESTRICT;

-- ---------------------------------------------------------------------
-- 3. Check it worked
--
-- Run these two after the file. The first should list secretary and
-- kapitan and no lgu_admin. The second should show the three new
-- columns.
-- ---------------------------------------------------------------------
-- SHOW COLUMNS FROM users LIKE 'role';
-- SHOW COLUMNS FROM complaints LIKE 'forward%';
