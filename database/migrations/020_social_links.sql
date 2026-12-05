CREATE TABLE social_links (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  platform VARCHAR(20) NOT NULL,
  label VARCHAR(60) NOT NULL,
  url VARCHAR(300) NOT NULL,
  icon_path VARCHAR(300) NOT NULL DEFAULT '',
  in_header TINYINT(1) NOT NULL DEFAULT 1,
  in_footer TINYINT(1) NOT NULL DEFAULT 1,
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  sort INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO social_links (platform, label, url, in_header, sort)
SELECT SUBSTRING(name, 8), CASE name WHEN 'social.instagram' THEN 'Instagram' WHEN 'social.linkedin' THEN 'LinkedIn' ELSE 'Facebook' END, value, 0,
  CASE name WHEN 'social.instagram' THEN 1 WHEN 'social.linkedin' THEN 2 ELSE 3 END
FROM settings WHERE name IN ('social.instagram','social.linkedin','social.facebook') AND value <> '';
DELETE FROM settings WHERE name IN ('social.instagram','social.linkedin','social.facebook');
