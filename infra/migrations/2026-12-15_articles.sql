-- AgroNex: articles (the official press releases of APIA, MADR and MIPE, published with their
-- source, plus the articles written by the editors), their tags, and the link between them.
-- Run once on the production database (phpMyAdmin → SQL). Safe to re-run. See docs/articole.md.

CREATE TABLE IF NOT EXISTS articles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(190) NOT NULL,
  title VARCHAR(400) NOT NULL,
  title_key VARCHAR(70) NOT NULL COMMENT 'letters and digits of the title: the same release from APIA and MADR is kept once',
  intro TEXT NULL COMMENT 'the editors'' own introduction, shown above the text',
  body MEDIUMTEXT NOT NULL COMMENT 'cleaned HTML: p, h2, h3, lists, tables, links',
  body_markup MEDIUMTEXT NULL COMMENT 'the editors'' own articles: the text as typed (see docs/articole.md)',
  excerpt VARCHAR(400) NOT NULL DEFAULT '',
  facts TEXT NULL COMMENT 'JSON: key sentences quoted from the text (deadlines, budget, who can apply, legal acts)',
  category VARCHAR(30) NOT NULL,
  source VARCHAR(20) NULL COMMENT 'apia, madr, mipe; NULL = written by the editors',
  source_url VARCHAR(700) NULL,
  source_hash CHAR(64) NULL,
  full_text TINYINT(1) NOT NULL DEFAULT 1 COMMENT '0 = only the summary could be read from the source',
  words INT UNSIGNED NOT NULL DEFAULT 0,
  status VARCHAR(10) NOT NULL DEFAULT 'published' COMMENT 'published, hidden, deleted (an imported release removed by the editors: kept empty so it is not imported again)',
  published_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uniq_articles_source (source_hash),
  KEY idx_articles_title (title_key),
  KEY idx_articles_list (status, published_at),
  KEY idx_articles_category (category, status, published_at),
  KEY idx_articles_from (source, status, published_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tags (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(80) NOT NULL,
  name VARCHAR(80) NOT NULL,
  UNIQUE KEY uniq_tags_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS article_tags (
  article_id INT UNSIGNED NOT NULL,
  tag_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (article_id, tag_id),
  KEY idx_article_tags_tag (tag_id, article_id),
  CONSTRAINT fk_article_tags_article FOREIGN KEY (article_id) REFERENCES articles (id) ON DELETE CASCADE,
  CONSTRAINT fk_article_tags_tag FOREIGN KEY (tag_id) REFERENCES tags (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
