-- AgroNex: security log of sign-ins and account changes (src/Repository/AuthEventRepository.php).
-- Run once, AFTER 2026-12-11b_password_accounts.sql (phpMyAdmin → SQL). Safe to re-run.
-- Rows are kept 90 days (app:privacy:cleanup) and go with the account when it is deleted.

CREATE TABLE IF NOT EXISTS auth_events (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL COMMENT 'NULL when the attempt matched no account; the typed email is not stored',
  event VARCHAR(30) NOT NULL COMMENT 'login | login_failed | logout | signup | email_confirmed | account_created | identity_linked | reset_requested | password_changed',
  method VARCHAR(20) NULL COMMENT 'password | google | facebook',
  detail VARCHAR(40) NULL COMMENT 'reason code of a failure, e.g. bad_credentials, too_many, cancelled',
  ip VARCHAR(45) NULL,
  user_agent VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  KEY idx_auth_events_user (user_id, created_at),
  KEY idx_auth_events_time (created_at),
  KEY idx_auth_events_ip (ip, created_at),
  CONSTRAINT fk_auth_event_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
