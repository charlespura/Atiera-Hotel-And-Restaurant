-- =====================================================================
-- Careers portal: saved applicant profile for Quick apply.
--
-- applicants     a saved resume, a saved cover letter (file and/or text) and saved
--                screening answers, reused on every new application
-- applications   cover_letter_path: a cover letter sent as a PDF or Word file
--
-- Files are stored under storage/private/hr (never public). Each application gets its
-- own copy of the file, so replacing the saved resume never changes a sent application.
-- Safe to import more than once.
-- =====================================================================
SET NAMES utf8mb4;

USE hr3_employeedbhr3;

ALTER TABLE applicants
  ADD COLUMN IF NOT EXISTS resume_path        varchar(255) DEFAULT NULL COMMENT 'Saved resume, private file path',
  ADD COLUMN IF NOT EXISTS resume_name        varchar(255) DEFAULT NULL COMMENT 'Original file name, shown to the applicant',
  ADD COLUMN IF NOT EXISTS resume_updated_at  datetime     DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS cover_letter_path  varchar(255) DEFAULT NULL COMMENT 'Saved cover letter file, private file path',
  ADD COLUMN IF NOT EXISTS cover_letter_name  varchar(255) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS cover_letter_text  text         DEFAULT NULL COMMENT 'Saved typed cover letter',
  ADD COLUMN IF NOT EXISTS saved_answers      longtext     DEFAULT NULL COMMENT 'JSON: {"question text": "answer"}';

ALTER TABLE applications
  ADD COLUMN IF NOT EXISTS cover_letter_path  varchar(255) DEFAULT NULL COMMENT 'Cover letter sent as a file, private file path' AFTER cover_letter;
