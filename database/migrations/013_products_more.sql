ALTER TABLE products
  ADD COLUMN deleted_at DATETIME NULL,
  ADD COLUMN subtitle VARCHAR(160) NOT NULL DEFAULT '',
  ADD COLUMN brand VARCHAR(80) NOT NULL DEFAULT '',
  ADD COLUMN about_note VARCHAR(300) NOT NULL DEFAULT '',
  ADD COLUMN description MEDIUMTEXT NULL,
  ADD COLUMN show_latest TINYINT(1) NOT NULL DEFAULT 0;
CREATE TABLE product_images (
  product_id BIGINT UNSIGNED NOT NULL, sort INT NOT NULL, path VARCHAR(255) NOT NULL,
  PRIMARY KEY (product_id, sort), FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE product_faqs (
  product_id BIGINT UNSIGNED NOT NULL, sort INT NOT NULL, question VARCHAR(200) NOT NULL, answer TEXT NOT NULL,
  PRIMARY KEY (product_id, sort), FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE product_highlights (
  product_id BIGINT UNSIGNED NOT NULL, sort INT NOT NULL, label VARCHAR(160) NOT NULL,
  PRIMARY KEY (product_id, sort), FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX products_status ON products (deleted_at, published, updated_at);
INSERT INTO settings (name, value) VALUES ('schema.faq','1');
