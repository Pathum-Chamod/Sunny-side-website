-- SEYLORI Private Sri Lanka Tours — MySQL / MariaDB Schema
-- Target: Spaceship cPanel MySQL 8.0+ / MariaDB 10.6+
-- Import this file via phpMyAdmin before running /api/install.php

SET NAMES utf8mb4;
SET time_zone = '+05:30';

CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(190) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('owner', 'staff') NOT NULL DEFAULT 'staff',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `last_login_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `pricing_markets` (
  `code` VARCHAR(4) NOT NULL,
  `name` VARCHAR(60) NOT NULL,
  `currency` VARCHAR(8) NOT NULL,
  `symbol` VARCHAR(8) NOT NULL,
  `published` TINYINT(1) NOT NULL DEFAULT 0,
  `rate_status` VARCHAR(40) NOT NULL DEFAULT 'Enquiry Only',
  `tier_2` DECIMAL(10,2) NULL,
  `tier_4` DECIMAL(10,2) NULL,
  `tier_5` DECIMAL(10,2) NULL,
  `tier_6` DECIMAL(10,2) NULL,
  `seasonal_notes` VARCHAR(255) NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `seasonal_rates` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `market_code` VARCHAR(4) NOT NULL,
  `season_name` VARCHAR(100) NOT NULL,
  `start_date` DATE NOT NULL,
  `end_date` DATE NOT NULL,
  `tier_2` DECIMAL(10,2) NULL,
  `tier_4` DECIMAL(10,2) NULL,
  `tier_5` DECIMAL(10,2) NULL,
  `tier_6` DECIMAL(10,2) NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_seasonal_market` (`market_code`),
  CONSTRAINT `fk_seasonal_market` FOREIGN KEY (`market_code`) REFERENCES `pricing_markets` (`code`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `tours` (
  `id` VARCHAR(64) NOT NULL,
  `title` VARCHAR(190) NOT NULL,
  `subtitle` VARCHAR(255) NOT NULL,
  `duration` VARCHAR(80) NOT NULL,
  `package_type` VARCHAR(80) NOT NULL DEFAULT 'Land package only',
  `route` VARCHAR(255) NOT NULL,
  `hero_image` VARCHAR(500) NOT NULL,
  `published` TINYINT(1) NOT NULL DEFAULT 1,
  `summary` TEXT NOT NULL,
  `itinerary_json` LONGTEXT NOT NULL,
  `inclusions_json` LONGTEXT NOT NULL,
  `exclusions_json` LONGTEXT NOT NULL,
  `optional_extras_json` LONGTEXT NOT NULL,
  `faqs_json` LONGTEXT NOT NULL,
  `seo_title` VARCHAR(190) NULL,
  `seo_description` VARCHAR(320) NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `enquiries` (
  `id` VARCHAR(32) NOT NULL,
  `type` ENUM('Tour Enquiry', 'Consultation Call', 'General Contact') NOT NULL DEFAULT 'Tour Enquiry',
  `name` VARCHAR(150) NOT NULL,
  `email` VARCHAR(190) NOT NULL,
  `country` VARCHAR(100) NOT NULL,
  `phone` VARCHAR(60) NULL,
  `market` VARCHAR(4) NOT NULL DEFAULT 'AU',
  `party_size` VARCHAR(20) NOT NULL DEFAULT '2',
  `start_date` VARCHAR(20) NOT NULL DEFAULT 'N/A',
  `rooms` VARCHAR(100) NOT NULL DEFAULT 'N/A',
  `package_choice` VARCHAR(190) NOT NULL,
  `interests_json` TEXT NULL,
  `message` TEXT NULL,
  `marketing_opt_in` TINYINT(1) NOT NULL DEFAULT 0,
  `status` ENUM(
    'New Enquiry',
    'Quoted',
    'Availability Pending',
    'Awaiting Payment',
    'Confirmed',
    'Balance Due',
    'Paid',
    'Completed',
    'Cancelled',
    'Refunded'
  ) NOT NULL DEFAULT 'New Enquiry',
  `quote_currency` VARCHAR(8) NULL,
  `quote_total` DECIMAL(10,2) NULL,
  `quote_deposit` DECIMAL(10,2) NULL,
  `quote_balance` DECIMAL(10,2) NULL,
  `quote_status` ENUM('Provisional', 'Confirmed') NULL,
  `quote_issued_at` DATE NULL,
  `notes` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_enquiries_status` (`status`),
  KEY `idx_enquiries_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `consultations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `enquiry_id` VARCHAR(32) NOT NULL,
  `slot_date` DATE NOT NULL,
  `slot_ist` VARCHAR(10) NOT NULL,
  `guest_timezone` VARCHAR(80) NOT NULL,
  `guest_local_time` VARCHAR(80) NOT NULL,
  `meeting_link` VARCHAR(255) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_consultation_slot` (`slot_date`, `slot_ist`),
  CONSTRAINT `fk_consultations_enquiry` FOREIGN KEY (`enquiry_id`) REFERENCES `enquiries` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `consultation_requests` (
  `enquiry_id` VARCHAR(32) NOT NULL,
  `requested_at_utc` DATETIME NOT NULL,
  `guest_timezone` VARCHAR(80) NOT NULL,
  `meeting_link` VARCHAR(1000) NOT NULL DEFAULT '',
  `link_sent_at` DATETIME NULL,
  PRIMARY KEY (`enquiry_id`),
  CONSTRAINT `fk_consultation_request_enquiry` FOREIGN KEY (`enquiry_id`) REFERENCES `enquiries` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `actor_user_id` INT UNSIGNED NULL,
  `actor_label` VARCHAR(150) NOT NULL,
  `action` TEXT NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `site_settings` (
  `setting_key` VARCHAR(80) NOT NULL,
  `setting_value` TEXT NOT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed planning rates privately; the owner must explicitly approve and publish rates.
INSERT IGNORE INTO `pricing_markets` (`code`, `name`, `currency`, `symbol`, `published`, `rate_status`, `tier_2`, `tier_4`, `tier_5`, `tier_6`) VALUES
('AU', 'Australia', 'AUD', 'A$', 0, 'Provisional', 2399.00, 2199.00, 2099.00, 1999.00),
('UK', 'United Kingdom', 'GBP', '£', 0, 'Enquiry Only', NULL, NULL, NULL, NULL),
('EU', 'Europe', 'EUR', '€', 0, 'Enquiry Only', NULL, NULL, NULL, NULL);

-- Seed flagship 10-Day Private Sri Lanka Explorer tour
INSERT IGNORE INTO `tours` (
  `id`, `title`, `subtitle`, `duration`, `package_type`, `route`, `hero_image`, `published`, `summary`,
  `itinerary_json`, `inclusions_json`, `exclusions_json`, `optional_extras_json`, `faqs_json`,
  `seo_title`, `seo_description`, `sort_order`
) VALUES (
  'explorer-10',
  '10-Day Private Sri Lanka Explorer',
  '9 nights · Private driver · Breakfast & dinner · Selected experiences',
  '10 Days / 9 Nights',
  'Land package only',
  'Colombo · Sigiriya · Kandy · Ella · Yala · Akurala · Galle',
  'assets/images/sigiriya.jpg',
  1,
  'A thoughtfully paced private journey from the Cultural Triangle and emerald tea hills to Yala wildlife and three restorative coastal nights at Sunny''s Garden Hotel in Akurala.',
  '[
    {"day":1,"title":"Colombo Airport Pickup → Sigiriya (Night 1)","desc":"Warm personal welcome at Bandaranaike International Airport by your dedicated English-speaking driver. Relax in your private air-conditioned vehicle as we travel north into the Cultural Triangle for dinner and rest."},
    {"day":2,"title":"Sigiriya Lion Rock & Cultural Triangle (Night 2)","desc":"Morning ascent of the UNESCO-listed Sigiriya Rock Fortress before the midday heat, followed by a relaxed village experience and afternoon leisure at your boutique hotel."},
    {"day":3,"title":"Dambulla / Spice Route → Kandy (Night 3)","desc":"Journey south via Matale''s spice gardens into the royal hill capital of Kandy. Evening visit to the sacred Temple of the Tooth Relic and lakeside stroll."},
    {"day":4,"title":"Tea Country Scenic Drive / Rail → Ella (Night 4)","desc":"Wind through misty emerald tea estates, stop at a working Ceylon tea factory, and enjoy a scenic hill-country train segment (subject to local rail availability) into Ella."},
    {"day":5,"title":"Ella — Nine Arch Bridge & Little Adam''s Peak (Night 5)","desc":"Unrushed morning walk to Little Adam''s Peak and the iconic Nine Arch Bridge. Afternoon at leisure to enjoy Ella''s mountain cafes and sweeping valley views."},
    {"day":6,"title":"Yala / Tissamaharama & Wildlife Safari (Night 6)","desc":"Descend from the highlands toward Sri Lanka''s southern plains. Afternoon private 4x4 safari in Yala National Park in search of elephants, leopards, and vibrant birdlife."},
    {"day":7,"title":"South Coast Transfer → Akurala / Sunny''s Garden Hotel (Night 7)","desc":"Scenic coastal drive to Akurala on the southwest coast. Check into Sunny''s Garden Hotel for three unhurried nights of genuine Sri Lankan family hospitality."},
    {"day":8,"title":"Galle Fort & South Coast Excursion (Night 8)","desc":"Explore the 17th-century Dutch-era ramparts, lighthouse, and cobbled lanes of UNESCO-listed Galle Fort, returning to Akurala for a relaxed evening dinner."},
    {"day":9,"title":"Relaxed Coastal Day in Akurala (Night 9)","desc":"A full restorative day at your own pace—unwind by the garden, stroll the quiet southwest beaches, or arrange an optional local lagoon boat ride."},
    {"day":10,"title":"Farewell Breakfast & Private Transfer to Colombo Airport","desc":"Enjoy a leisurely final breakfast before your private transfer to Bandaranaike International Airport in time for your onward flight."}
  ]',
  '[
    "9 nights hand-chosen boutique & family-run accommodation (including 3 nights at Sunny''s Garden Hotel, Akurala)",
    "Daily breakfast and dinner throughout the journey (9 breakfasts, 9 dinners)",
    "Private air-conditioned vehicle for the entire 10-day itinerary",
    "Experienced English-speaking driver (or licensed national guide where required)",
    "Private Colombo airport pickup and departure drop-off transfers",
    "Selected cultural & wildlife experiences listed in the confirmed itinerary"
  ]',
  '[
    "International airfares and Sri Lanka visa / ETA fees",
    "Daily lunches, alcoholic beverages, and specialty coffees",
    "Personal expenses, laundry, and discretionary gratuities",
    "Comprehensive travel insurance (strongly recommended)",
    "Optional activities not specified in the confirmed itinerary"
  ]',
  '[
    "Hot air balloon flight over the Cultural Triangle (seasonal)",
    "Traditional Ayurvedic wellness massage in Akurala",
    "Madu River mangrove boat excursion",
    "Private Sri Lankan home-cooking class"
  ]',
  '[
    {"q":"Are international flights included in the package?","a":"No. All SEYLORI packages are land-only so you have complete freedom to book flights from Australia, the UK, or Europe with your preferred airline."},
    {"q":"Is this a private tour or a shared group bus?","a":"Every SEYLORI journey is 100% private for your couple, family, or group of friends—with your own dedicated vehicle and English-speaking driver."},
    {"q":"How does the booking and payment process work?","a":"You submit a date enquiry first. We verify local hotel, vehicle, and guide availability before issuing an itemised quote. No card details are taken during Phase 1 enquiry."},
    {"q":"What is the deposit and balance schedule?","a":"Once your quote is approved, you may choose a 25% deposit or pay 100% in full. The 75% balance is due 45 days before arrival (bookings within 45 days require full payment)."}
  ]',
  '10-Day Private Sri Lanka Explorer | SEYLORI Private Tours',
  '9 nights across Sigiriya, Kandy, Ella, Yala, Akurala & Galle with private driver, breakfast & dinner.',
  1
);

-- Seed default site contact & team photo slots (editable in Admin CMS)
INSERT IGNORE INTO `site_settings` (`setting_key`, `setting_value`) VALUES
('contact_email', 'info@seyloritours.com'),
('whatsapp_url', 'https://wa.me/94773098574'),
('instagram_url', ''),
('facebook_url', ''),
('brand_logo', ''),
('brand_favicon', ''),
('home_hero_image', ''),
('team_photo_owner', ''),
('team_photo_hotel', ''),
('team_photo_drivers', ''),
('phase2_payments_enabled', '0');
