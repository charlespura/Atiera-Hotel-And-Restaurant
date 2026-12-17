-- English / Filipino switch: each account keeps its language (App\Support\Locale, app/Http/Middleware/SetLocale.php).
-- 'en' for every existing account. Safe to import more than once.
SET NAMES utf8mb4;

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS locale varchar(8) NOT NULL DEFAULT 'en' AFTER two_factor_secret;
