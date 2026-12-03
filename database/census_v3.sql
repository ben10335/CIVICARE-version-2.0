-- =====================================================================
-- Civicare - Census, third pass
--
-- Run this ONCE, after database/census.sql and database/census_v2.sql.
-- A database imported fresh from civicare_db.sql already has it.
--
-- phpMyAdmin: pick civicare_db, open the SQL tab, paste, press Go.
--
-- WHY
--
-- "Type of Pets" was a plain text box, so the same animal was typed a
-- dozen different ways - aso, Aso, dog, askal, ASO - and counting how
-- many households keep dogs became impossible. It is a dropdown now,
-- with an Others blank beside it for anything the list does not cover,
-- the same way citizenship, religion, ethnicity and language already
-- work on this form.
--
-- Nothing is lost. Whatever was typed before is moved into the Others
-- blank, so no answer disappears.
-- =====================================================================

USE civicare_db;

ALTER TABLE census_records
    ADD COLUMN pet_type_other VARCHAR(100) NULL AFTER pet_type;

-- Anything already typed is kept as an Others answer, because the old
-- box allowed anything and there is no way to tell now which of those
-- words would have matched a list that did not exist yet.
UPDATE census_records
    SET pet_type_other = pet_type,
        pet_type = 'Others'
    WHERE pet_type IS NOT NULL AND pet_type <> '';

-- ---------------------------------------------------------------------
-- Check it worked. Two columns should be listed.
-- ---------------------------------------------------------------------
-- SHOW COLUMNS FROM census_records LIKE 'pet%';
