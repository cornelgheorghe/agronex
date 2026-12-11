-- AgroNex: farming funding programmes and calls, copied from oportunitati-ue.gov.ro (MIPE portal).
-- Run once (phpMyAdmin → SQL). Filled hourly by: bin/console app:funding:fetch (see docs/stiri.md).

CREATE TABLE IF NOT EXISTS funding_programs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  portal_id INT UNSIGNED NOT NULL,
  url VARCHAR(700) NOT NULL,
  title VARCHAR(400) NOT NULL,
  summary TEXT NULL,
  budget VARCHAR(300) NULL,
  institution VARCHAR(300) NULL,
  beneficiaries VARCHAR(500) NULL,
  active TINYINT(1) NULL,
  portal_modified DATETIME NOT NULL,
  fetched_at DATETIME NOT NULL,
  UNIQUE KEY uniq_funding_program (portal_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS funding_calls (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  portal_id INT UNSIGNED NOT NULL,
  url VARCHAR(700) NOT NULL,
  title VARCHAR(400) NOT NULL,
  program VARCHAR(190) NULL,
  program_url VARCHAR(700) NULL,
  beneficiaries VARCHAR(500) NULL,
  budget VARCHAR(100) NULL,
  call_type VARCHAR(120) NULL,
  opens_at DATETIME NULL,
  closes_at DATETIME NULL,
  guide_url VARCHAR(700) NULL,
  portal_modified DATETIME NOT NULL,
  fetched_at DATETIME NOT NULL,
  UNIQUE KEY uniq_funding_call (portal_id),
  KEY idx_funding_calls_closes (closes_at),
  KEY idx_funding_calls_opens (opens_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
