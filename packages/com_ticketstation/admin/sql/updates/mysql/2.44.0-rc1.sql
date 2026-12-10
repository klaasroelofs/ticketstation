-- Early access: a coupon with early_access = 1 also gives its code holders access to its events
-- and tickets before they are on sale, from access_from on (NULL = right away). coupon_type 2 is
-- "no discount, access only". max_tickets_code caps the tickets bought with one code and
-- max_tickets_total those bought with all codes of the coupon together (0 = no cap), as long as
-- the tickets are not on sale for everyone.
ALTER TABLE `#__ticketstation_coupons`
  ADD COLUMN `early_access` tinyint(1) NOT NULL DEFAULT 0 AFTER `published` /** CAN FAIL **/;
ALTER TABLE `#__ticketstation_coupons`
  ADD COLUMN `access_from` datetime DEFAULT NULL AFTER `early_access` /** CAN FAIL **/;
ALTER TABLE `#__ticketstation_coupons`
  ADD COLUMN `max_tickets_code` int(11) NOT NULL DEFAULT 0 AFTER `access_from` /** CAN FAIL **/;
ALTER TABLE `#__ticketstation_coupons`
  ADD COLUMN `max_tickets_total` int(11) NOT NULL DEFAULT 0 AFTER `max_tickets_code` /** CAN FAIL **/;
