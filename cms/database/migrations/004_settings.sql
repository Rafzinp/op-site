CREATE TABLE settings (
  name VARCHAR(60) PRIMARY KEY,
  value VARCHAR(500) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO settings (name, value) VALUES
('contact.phone_1','+974 4432 8420'),
('contact.phone_2','+974 4038 3050'),
('contact.mobile_1','+974 5584 1617'),
('contact.mobile_2','+974 7018 8064'),
('contact.whatsapp','97470188064'),
('contact.email','sales@oslopack.com'),
('contact.address','Shop B28, Retaj Building, Salwa Road'),
('contact.po_box','P.O. Box 13665, Doha, Qatar'),
('announce.delivery_line','Free delivery over 50 cartons'),
('announce.deal_text','Spring deals: up to 40% off selected cartons'),
('announce.deal_url','/request-for-quote.html'),
('notify.email','sales@oslopack.com');
