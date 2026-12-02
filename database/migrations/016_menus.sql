CREATE TABLE menu_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  menu VARCHAR(20) NOT NULL,
  parent_id BIGINT UNSIGNED NULL,
  sort INT NOT NULL,
  label VARCHAR(80) NOT NULL,
  url VARCHAR(300) NOT NULL DEFAULT '',
  KEY menu_order (menu, parent_id, sort),
  FOREIGN KEY (parent_id) REFERENCES menu_items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO menu_items (menu, parent_id, sort, label, url) VALUES
('topbar', NULL, 1, 'Industries', '/industries.html'),
('topbar', NULL, 2, 'Bulk deals', '/request-for-quote.html'),
('topbar', NULL, 3, 'Blog', '/blog.html');
INSERT INTO menu_items (menu, parent_id, sort, label, url) VALUES
('main', NULL, 1, 'Shop', '/products.html'),
('main', NULL, 2, 'Industries', '/industries.html'),
('main', NULL, 3, 'Custom printing', '/request-for-quote.html'),
('main', NULL, 4, 'Company', '/about.html'),
('main', NULL, 5, 'Resources', '/blog.html'),
('main', NULL, 6, 'Contact us', '/contact.html');
INSERT INTO menu_items (menu, parent_id, sort, label, url) VALUES
('mobile', NULL, 1, 'Shop', '/products.html'),
('mobile', NULL, 2, 'Industries', ''),
('mobile', NULL, 3, 'Custom printing', '/request-for-quote.html'),
('mobile', NULL, 4, 'Company', '/about.html'),
('mobile', NULL, 5, 'Resources', '/blog.html'),
('mobile', NULL, 6, 'Contact us', '/contact.html');
INSERT INTO menu_items (menu, parent_id, sort, label, url) SELECT 'mobile', id, 1, 'All industries', '/industries.html' FROM menu_items WHERE menu = 'mobile' AND parent_id IS NULL AND label = 'Industries';
INSERT INTO menu_items (menu, parent_id, sort, label, url) SELECT 'mobile', id, 2, 'Cafés & Coffee', '/industries/cafes.html' FROM menu_items WHERE menu = 'mobile' AND parent_id IS NULL AND label = 'Industries';
INSERT INTO menu_items (menu, parent_id, sort, label, url) SELECT 'mobile', id, 3, 'Takeaway & Restaurants', '/industries/restaurants.html' FROM menu_items WHERE menu = 'mobile' AND parent_id IS NULL AND label = 'Industries';
INSERT INTO menu_items (menu, parent_id, sort, label, url) SELECT 'mobile', id, 4, 'Hotels & Caterers', '/industries/hotels.html' FROM menu_items WHERE menu = 'mobile' AND parent_id IS NULL AND label = 'Industries';
INSERT INTO menu_items (menu, parent_id, sort, label, url) VALUES
('footer', NULL, 1, 'Shop', ''),
('footer', NULL, 2, 'Industries', ''),
('footer', NULL, 3, 'Company', ''),
('footer', NULL, 4, 'Help', '');
INSERT INTO menu_items (menu, parent_id, sort, label, url) SELECT 'footer', id, 1, 'Eco bagasse', '/products.html' FROM menu_items WHERE menu = 'footer' AND parent_id IS NULL AND label = 'Shop';
INSERT INTO menu_items (menu, parent_id, sort, label, url) SELECT 'footer', id, 2, 'Kraft products', '/products.html' FROM menu_items WHERE menu = 'footer' AND parent_id IS NULL AND label = 'Shop';
INSERT INTO menu_items (menu, parent_id, sort, label, url) SELECT 'footer', id, 3, 'Paper cups', '/products.html' FROM menu_items WHERE menu = 'footer' AND parent_id IS NULL AND label = 'Shop';
INSERT INTO menu_items (menu, parent_id, sort, label, url) SELECT 'footer', id, 4, 'Microwavable', '/products.html' FROM menu_items WHERE menu = 'footer' AND parent_id IS NULL AND label = 'Shop';
INSERT INTO menu_items (menu, parent_id, sort, label, url) SELECT 'footer', id, 5, 'Plastic & clear cups', '/products.html' FROM menu_items WHERE menu = 'footer' AND parent_id IS NULL AND label = 'Shop';
INSERT INTO menu_items (menu, parent_id, sort, label, url) SELECT 'footer', id, 6, 'Aluminium', '/products.html' FROM menu_items WHERE menu = 'footer' AND parent_id IS NULL AND label = 'Shop';
INSERT INTO menu_items (menu, parent_id, sort, label, url) SELECT 'footer', id, 1, 'Cafés & Coffee', '/industries/cafes.html' FROM menu_items WHERE menu = 'footer' AND parent_id IS NULL AND label = 'Industries';
INSERT INTO menu_items (menu, parent_id, sort, label, url) SELECT 'footer', id, 2, 'Takeaway & Restaurants', '/industries/restaurants.html' FROM menu_items WHERE menu = 'footer' AND parent_id IS NULL AND label = 'Industries';
INSERT INTO menu_items (menu, parent_id, sort, label, url) SELECT 'footer', id, 3, 'Hotels', '/industries/hotels.html' FROM menu_items WHERE menu = 'footer' AND parent_id IS NULL AND label = 'Industries';
INSERT INTO menu_items (menu, parent_id, sort, label, url) SELECT 'footer', id, 4, 'All industries', '/industries.html' FROM menu_items WHERE menu = 'footer' AND parent_id IS NULL AND label = 'Industries';
INSERT INTO menu_items (menu, parent_id, sort, label, url) SELECT 'footer', id, 1, 'About us', '/about.html' FROM menu_items WHERE menu = 'footer' AND parent_id IS NULL AND label = 'Company';
INSERT INTO menu_items (menu, parent_id, sort, label, url) SELECT 'footer', id, 2, 'Blog', '/blog.html' FROM menu_items WHERE menu = 'footer' AND parent_id IS NULL AND label = 'Company';
INSERT INTO menu_items (menu, parent_id, sort, label, url) SELECT 'footer', id, 3, 'Reviews', '/reviews.html' FROM menu_items WHERE menu = 'footer' AND parent_id IS NULL AND label = 'Company';
INSERT INTO menu_items (menu, parent_id, sort, label, url) SELECT 'footer', id, 4, 'Certifications', '/faqs.html' FROM menu_items WHERE menu = 'footer' AND parent_id IS NULL AND label = 'Company';
INSERT INTO menu_items (menu, parent_id, sort, label, url) SELECT 'footer', id, 5, 'Contact us', '/contact.html' FROM menu_items WHERE menu = 'footer' AND parent_id IS NULL AND label = 'Company';
INSERT INTO menu_items (menu, parent_id, sort, label, url) SELECT 'footer', id, 1, 'Delivery areas', '/shipping-policy.html' FROM menu_items WHERE menu = 'footer' AND parent_id IS NULL AND label = 'Help';
INSERT INTO menu_items (menu, parent_id, sort, label, url) SELECT 'footer', id, 2, 'How quotes work', '/request-for-quote.html' FROM menu_items WHERE menu = 'footer' AND parent_id IS NULL AND label = 'Help';
INSERT INTO menu_items (menu, parent_id, sort, label, url) SELECT 'footer', id, 3, 'Payment & LPO', '/faqs.html' FROM menu_items WHERE menu = 'footer' AND parent_id IS NULL AND label = 'Help';
INSERT INTO menu_items (menu, parent_id, sort, label, url) SELECT 'footer', id, 4, 'Returns', '/refund-policy.html' FROM menu_items WHERE menu = 'footer' AND parent_id IS NULL AND label = 'Help';
INSERT INTO menu_items (menu, parent_id, sort, label, url) SELECT 'footer', id, 5, 'Contact us', '/contact.html' FROM menu_items WHERE menu = 'footer' AND parent_id IS NULL AND label = 'Help';
