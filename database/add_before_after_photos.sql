-- =====================================================================
-- Civicare - before and after photos of the work
--
-- Run this ONCE on a database that already has data in it. A database
-- imported fresh from database/civicare_db.sql already has the column
-- and does not need this file.
--
-- phpMyAdmin: pick civicare_db on the left, open the SQL tab, paste
-- this in, press Go.
-- =====================================================================

USE civicare_db;

-- Which part of the story a photo belongs to.
--   Report  a photo the resident sent with the complaint
--   Before  what the place looked like when the work started
--   After   what it looks like now the work is done
--
-- Report is the default, so every photo already in the table keeps the
-- meaning it had before this column existed. Nothing is deleted and no
-- photo file is touched.
ALTER TABLE complaint_evidence
    ADD COLUMN photo_stage ENUM('Report','Before','After') NOT NULL DEFAULT 'Report' AFTER uploaded_by,
    ADD KEY idx_evidence_stage (complaint_id, photo_stage);
