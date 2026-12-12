-- AgroNex: what signed-in users publish: "Anunțuri fermieri" (sell / buy / offer / look for)
-- and "Fermier Info" (useful local information), each tied to a county.
-- Run once on the production database (phpMyAdmin → SQL). Safe to re-run.
-- Photos are files in var/data/uploads/ (not in the database); see docs/anunturi.md.

CREATE TABLE IF NOT EXISTS posts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  kind VARCHAR(10) NOT NULL COMMENT 'anunt or info',
  deal VARCHAR(10) NULL COMMENT 'anunt: vand, cumpar, ofer, caut',
  category VARCHAR(30) NOT NULL,
  county CHAR(2) NOT NULL COMMENT 'county code: CJ, B, ...',
  locality VARCHAR(100) NULL,
  title VARCHAR(120) NOT NULL,
  body TEXT NOT NULL,
  price DECIMAL(12,2) NULL,
  currency CHAR(3) NULL COMMENT 'RON or EUR',
  price_unit VARCHAR(10) NULL COMMENT 'total, kg, t, ha, buc, cap, ora, l',
  negotiable TINYINT(1) NOT NULL DEFAULT 0,
  contact_name VARCHAR(80) NULL,
  phone VARCHAR(20) NULL COMMENT 'published on the page, by the author''s choice',
  show_email TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'account email shown to signed-in visitors',
  status VARCHAR(10) NOT NULL DEFAULT 'active' COMMENT 'active, closed (by the author), removed (by a moderator)',
  views INT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  expires_at DATETIME NULL COMMENT 'anunt: hidden after this; info: NULL',
  KEY idx_posts_list (kind, status, county, created_at),
  KEY idx_posts_user (user_id, created_at),
  CONSTRAINT fk_posts_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS post_photos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  post_id INT UNSIGNED NOT NULL,
  file CHAR(32) NOT NULL COMMENT 'random name; the file is <file>.jpg, its thumbnail <file>-t.jpg',
  position TINYINT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uniq_photo_file (file),
  KEY idx_photo_post (post_id, position),
  CONSTRAINT fk_photo_post FOREIGN KEY (post_id) REFERENCES posts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
