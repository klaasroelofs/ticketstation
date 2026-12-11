-- Example data (the button Load example data on the control panel): which rows the loader made, so
-- they can be removed again without touching anything of the shop's own. Orders, seats, waiting
-- list and history hang on an example ticket and are not listed.
CREATE TABLE IF NOT EXISTS `#__ticketstation_demo` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `item_type` varchar(20) NOT NULL,
  `item_id` int(11) NOT NULL,
  `example` varchar(20) NOT NULL DEFAULT '',
  `created` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_item` (`item_type`, `item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
