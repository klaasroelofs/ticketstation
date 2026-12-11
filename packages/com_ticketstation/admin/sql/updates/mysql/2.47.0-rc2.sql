-- Discount once per code: with discount_once = 1 (unique codes only) the discount of a code goes
-- to the first order that carries it; later orders with the same code keep its access but get no
-- discount.
ALTER TABLE `#__ticketstation_coupons`
  ADD COLUMN `discount_once` tinyint(1) NOT NULL DEFAULT 0 AFTER `max_tickets_total` /** CAN FAIL **/;
