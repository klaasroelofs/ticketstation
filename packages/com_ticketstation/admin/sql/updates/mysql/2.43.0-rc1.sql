-- Unique coupon codes: a coupon with unique_codes = 1 has no code of its own but a set of
-- generated codes in #__ticketstation_coupon_codes, each usable code_limit times (0 = no limit).
-- code_prefix and code_length are kept so codes added later look the same.
ALTER TABLE `#__ticketstation_coupons`
  ADD COLUMN `unique_codes` tinyint(1) NOT NULL DEFAULT 0 AFTER `coupon_code` /** CAN FAIL **/;
ALTER TABLE `#__ticketstation_coupons`
  ADD COLUMN `code_limit` int(11) NOT NULL DEFAULT 1 AFTER `unique_codes` /** CAN FAIL **/;
ALTER TABLE `#__ticketstation_coupons`
  ADD COLUMN `code_prefix` varchar(12) NOT NULL DEFAULT '' AFTER `code_limit` /** CAN FAIL **/;
ALTER TABLE `#__ticketstation_coupons`
  ADD COLUMN `code_length` tinyint(3) NOT NULL DEFAULT 8 AFTER `code_prefix` /** CAN FAIL **/;

CREATE TABLE IF NOT EXISTS `#__ticketstation_coupon_codes` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `coupon_id` int(11) NOT NULL,
  `code` varchar(25) NOT NULL,
  `published` tinyint(1) NOT NULL DEFAULT 1,
  `created` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `coupon_id` (`coupon_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
