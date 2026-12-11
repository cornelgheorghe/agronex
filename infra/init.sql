CREATE TABLE entries (id INT AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(40) NOT NULL, owner VARCHAR(190) NOT NULL, title VARCHAR(200) NOT NULL, body TEXT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE views (id INT AUTO_INCREMENT PRIMARY KEY, organization_id INT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP);
INSERT INTO entries(kind,owner,title,body) VALUES ('forum','demo@agrohub.ro','Tehnologii agricole','Ce soluții de monitorizare a culturilor folosiți?'),('forum','demo@agrohub.ro','Subvenții','Discuții despre pregătirea dosarelor.');
CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NULL COMMENT 'only provider-verified addresses',
  name VARCHAR(190) NULL,
  avatar_url VARCHAR(500) NULL,
  password_hash VARCHAR(255) NULL,
  roles VARCHAR(255) NOT NULL DEFAULT 'ROLE_USER',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_login_at DATETIME NULL,
  UNIQUE KEY uniq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE user_identities (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  provider VARCHAR(20) NOT NULL,
  subject VARCHAR(190) NOT NULL COMMENT 'the provider''s stable user id',
  email VARCHAR(190) NULL COMMENT 'as last reported by the provider, verified or not',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_login_at DATETIME NULL,
  UNIQUE KEY uniq_identity (provider, subject),
  KEY idx_identity_user (user_id),
  CONSTRAINT fk_identity_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE email_tokens (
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

CREATE TABLE login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  ip VARCHAR(45) NULL,
  created_at DATETIME NOT NULL,
  KEY idx_login_attempts_email (email, created_at),
  KEY idx_login_attempts_ip (ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS news_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  source VARCHAR(20) NOT NULL,
  url VARCHAR(700) NOT NULL,
  url_hash CHAR(64) NOT NULL,
  title VARCHAR(400) NOT NULL,
  summary TEXT NULL,
  published_at DATETIME NOT NULL,
  fetched_at DATETIME NOT NULL,
  UNIQUE KEY uniq_news_url (url_hash),
  KEY idx_news_published (published_at),
  KEY idx_news_source (source, published_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
