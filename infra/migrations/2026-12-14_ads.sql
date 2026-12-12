-- AgroNex: ads sold directly (ADS_MODE=direct): the campaigns and their daily counts.
-- Run once on the production database (phpMyAdmin → SQL). Safe to re-run.
-- Banner images are files in var/data/uploads/ads/ (not in the database); see docs/publicitate.md.

CREATE TABLE IF NOT EXISTS ads (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL COMMENT 'internal name of the campaign',
  advertiser VARCHAR(120) NOT NULL,
  slot VARCHAR(20) NOT NULL COMMENT 'billboard, leaderboard, mpu, halfpage, native',
  image VARCHAR(40) NOT NULL COMMENT 'file name: <32 hex>.<jpg|png|gif|webp>',
  image_w SMALLINT UNSIGNED NOT NULL,
  image_h SMALLINT UNSIGNED NOT NULL,
  mobile_image VARCHAR(40) NULL COMMENT 'the phone version (billboard, leaderboard, halfpage)',
  mobile_w SMALLINT UNSIGNED NULL,
  mobile_h SMALLINT UNSIGNED NULL,
  link_url VARCHAR(500) NOT NULL,
  alt VARCHAR(150) NULL,
  headline VARCHAR(90) NULL COMMENT 'native: the title',
  body VARCHAR(200) NULL COMMENT 'native: the text',
  pages VARCHAR(200) NOT NULL DEFAULT '' COMMENT 'comma-separated sections; empty = everywhere',
  starts_on DATE NOT NULL,
  ends_on DATE NULL,
  weight TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'share of the rotation among campaigns of the same slot',
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY idx_ads_live (active, slot, starts_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ad_stats (
  ad_id INT UNSIGNED NOT NULL,
  day DATE NOT NULL,
  impressions INT UNSIGNED NOT NULL DEFAULT 0,
  clicks INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (ad_id, day),
  CONSTRAINT fk_ad_stats_ad FOREIGN KEY (ad_id) REFERENCES ads (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
