-- Storefront customer accounts: sign-up address fields, one account per mobile
-- number, and failed-login throttling. MariaDB syntax; safe to run more than once.
ALTER TABLE `customers`
  ADD COLUMN IF NOT EXISTS `address_line` varchar(255) DEFAULT NULL AFTER `phone`,
  ADD COLUMN IF NOT EXISTS `city` varchar(150) DEFAULT NULL AFTER `address_line`,
  ADD COLUMN IF NOT EXISTS `state` varchar(150) DEFAULT NULL AFTER `city`,
  ADD COLUMN IF NOT EXISTS `postcode` varchar(10) DEFAULT NULL AFTER `state`;

-- Customers sign in with email or mobile number, so each mobile number is unique.
CREATE UNIQUE INDEX IF NOT EXISTS `uq_customer_phone` ON `customers` (`phone`);

-- Failed sign-ins per email/mobile (stored as a SHA-256 hash), for temporary lockouts.
CREATE TABLE IF NOT EXISTS `customer_login_attempts` (
  `identifier_hash` char(64) NOT NULL,
  `failures` int(10) unsigned NOT NULL DEFAULT 0,
  `first_failed_at` datetime NOT NULL,
  `locked_until` datetime DEFAULT NULL,
  PRIMARY KEY (`identifier_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
