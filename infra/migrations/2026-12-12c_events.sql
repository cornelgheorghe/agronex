-- AgroNex: farming events from the oportunitati-ue.gov.ro calendar (MIPE portal).
-- Run once (phpMyAdmin → SQL). Filled hourly by: bin/console app:events:fetch (see docs/stiri.md).
-- The fairs and conferences shown next to them come from config/evenimente.yaml (docs/evenimente.md).

CREATE TABLE IF NOT EXISTS portal_events (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  portal_id INT UNSIGNED NOT NULL,
  url VARCHAR(700) NOT NULL,
  title VARCHAR(400) NOT NULL,
  summary TEXT NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  all_day TINYINT(1) NOT NULL DEFAULT 0,
  place VARCHAR(250) NULL,
  attendance VARCHAR(10) NOT NULL DEFAULT 'onsite',
  organizer VARCHAR(250) NULL,
  portal_modified DATETIME NOT NULL,
  fetched_at DATETIME NOT NULL,
  UNIQUE KEY uniq_portal_event (portal_id),
  KEY idx_portal_events_ends (ends_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
