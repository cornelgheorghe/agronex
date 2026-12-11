CREATE TABLE entries (id INT AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(40) NOT NULL, owner VARCHAR(190) NOT NULL, title VARCHAR(200) NOT NULL, body TEXT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE views (id INT AUTO_INCREMENT PRIMARY KEY, organization_id INT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP);
INSERT INTO entries(kind,owner,title,body) VALUES ('forum','demo@agrohub.ro','Tehnologii agricole','Ce soluții de monitorizare a culturilor folosiți?'),('forum','demo@agrohub.ro','Subvenții','Discuții despre pregătirea dosarelor.');
CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NULL COMMENT 'only provider-verified addresses',
  name VARCHAR(190) NULL,
  avatar_url VARCHAR(500) NULL,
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
