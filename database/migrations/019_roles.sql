CREATE TABLE roles (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(40) NOT NULL UNIQUE,
  is_admin TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE role_capabilities (
  role_id BIGINT UNSIGNED NOT NULL,
  capability VARCHAR(40) NOT NULL,
  PRIMARY KEY (role_id, capability),
  FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO roles (id, name, is_admin) VALUES (1, 'Administrator', 1), (2, 'Editor', 0), (3, 'Sales', 0), (4, 'Viewer', 0);
INSERT INTO role_capabilities (role_id, capability) VALUES
(2, 'edit_pages'), (2, 'manage_products'), (2, 'upload_files'), (2, 'manage_media'), (2, 'manage_menus'), (2, 'manage_seo'), (2, 'view_analytics'),
(3, 'manage_enquiries'), (3, 'view_analytics'),
(4, 'view_analytics');
ALTER TABLE admin_users
  ADD COLUMN role_id BIGINT UNSIGNED NOT NULL DEFAULT 1,
  ADD COLUMN last_login_at DATETIME NULL,
  ADD CONSTRAINT admin_role FOREIGN KEY (role_id) REFERENCES roles(id);
