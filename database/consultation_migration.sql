CREATE TABLE IF NOT EXISTS `consultation_requests` (
  `enquiry_id` VARCHAR(32) NOT NULL,
  `requested_at_utc` DATETIME NOT NULL,
  `guest_timezone` VARCHAR(80) NOT NULL,
  `meeting_link` VARCHAR(1000) NOT NULL DEFAULT '',
  `link_sent_at` DATETIME NULL,
  PRIMARY KEY (`enquiry_id`),
  CONSTRAINT `fk_consultation_request_enquiry` FOREIGN KEY (`enquiry_id`) REFERENCES `enquiries` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
