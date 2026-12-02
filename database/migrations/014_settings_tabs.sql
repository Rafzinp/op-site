ALTER TABLE settings MODIFY value TEXT NOT NULL;
INSERT INTO settings (name, value) VALUES
('site.name','oslopack'),('site.tagline',''),('site.description',''),
('hours.days_1',''),('hours.time_1',''),('hours.days_2',''),('hours.time_2',''),
('social.instagram',''),('social.linkedin',''),('social.facebook',''),
('footer.tagline','Let''s pack something better.'),('footer.copyright','oslopack'),
('reading.products_per_page','12'),
('seo.live_url',''),('seo.hide_site','0'),('seo.ai_training','1'),('seo.robots_extra',''),
('seo.gtm_id',''),('seo.bing_verification',''),('seo.clarity_id',''),('seo.pixel_id',''),
('scripts.head',''),('scripts.body_open',''),('scripts.body_close',''),
('mail.host',''),('mail.port','587'),('mail.encryption','tls'),('mail.user',''),('mail.from',''),('mail.from_name','');
