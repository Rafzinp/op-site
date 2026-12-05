CREATE TABLE redirects (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  from_path VARCHAR(190) NOT NULL UNIQUE,
  to_url VARCHAR(500) NOT NULL,
  code SMALLINT UNSIGNED NOT NULL DEFAULT 301,
  hits INT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE not_found (
  path VARCHAR(190) PRIMARY KEY,
  hits INT UNSIGNED NOT NULL DEFAULT 1,
  last_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY seen (last_seen)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE activity_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_id BIGINT UNSIGNED NULL,
  admin_name VARCHAR(80) NOT NULL DEFAULT '',
  action VARCHAR(30) NOT NULL,
  subject VARCHAR(40) NOT NULL,
  details VARCHAR(255) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY logged (created_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE seo_meta ADD COLUMN schema_mode VARCHAR(10) NOT NULL DEFAULT 'auto', ADD COLUMN schema_custom TEXT NULL;
INSERT INTO settings (name, value) VALUES
('schema.organization','1'),('schema.website','1'),('schema.breadcrumbs','1'),('schema.product','1'),
('schema.legal_name',''),('schema.founded',''),('schema.logo',''),('schema.profiles','');
