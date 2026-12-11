-- AgroNex: news from official sources (APIA, MADR, MIPE) for the Finanțări page.
-- Run once (phpMyAdmin → SQL). Filled hourly by: bin/console app:news:fetch (see docs/stiri.md).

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
