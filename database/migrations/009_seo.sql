CREATE TABLE seo_meta (
  path VARCHAR(190) PRIMARY KEY,
  title VARCHAR(160) NOT NULL DEFAULT '',
  description VARCHAR(300) NOT NULL DEFAULT '',
  image VARCHAR(255) NOT NULL DEFAULT '',
  noindex TINYINT(1) NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO settings (name, value) VALUES
('seo.default_image','/assets/img/doop/nqvEINW3Aa.jpg'),
('seo.ga4_id',''),
('seo.gsc_verification','');
