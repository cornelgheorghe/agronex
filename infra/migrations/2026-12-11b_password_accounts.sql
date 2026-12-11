-- AgroNex: email + password accounts (sign-up with email confirmation, password reset).
-- Run once, AFTER 2026-12-11_sso_users.sql (phpMyAdmin → SQL).

ALTER TABLE users ADD COLUMN password_hash VARCHAR(255) NULL AFTER avatar_url;

CREATE TABLE IF NOT EXISTS email_tokens (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  purpose VARCHAR(20) NOT NULL COMMENT 'register | reset | notice',
  token_hash CHAR(64) NOT NULL COMMENT 'SHA-256 of the emailed token; the token itself is never stored',
  email VARCHAR(190) NOT NULL,
  user_id INT UNSIGNED NULL,
  password_hash VARCHAR(255) NULL COMMENT 'pending sign-up: becomes the account password once confirmed',
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uniq_email_token (token_hash),
  KEY idx_email_tokens_email (email, created_at),
  CONSTRAINT fk_email_token_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  ip VARCHAR(45) NULL,
  created_at DATETIME NOT NULL,
  KEY idx_login_attempts_email (email, created_at),
  KEY idx_login_attempts_ip (ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
