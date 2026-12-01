CREATE TABLE rate_limits (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  bucket VARCHAR(40) NOT NULL,
  key_hash CHAR(64) NOT NULL,
  hit_at DATETIME NOT NULL,
  KEY rate_lookup (bucket, key_hash, hit_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE tokens (
  token_hash CHAR(64) PRIMARY KEY,
  purpose VARCHAR(20) NOT NULL,
  subject_id BIGINT UNSIGNED NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
