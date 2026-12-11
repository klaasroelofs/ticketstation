-- A coupon without an expiration date stores NULL in coupon_valid_to. Fresh installs have had the
-- column nullable for a long time, but sites installed before that still had it NOT NULL, so
-- saving a coupon with an empty expiration date failed there ("Column 'coupon_valid_to' cannot be
-- null"). A zero date, if any, meant "no end date" as well.
ALTER TABLE `#__ticketstation_coupons`
  MODIFY `coupon_valid_to` date DEFAULT NULL;
UPDATE `#__ticketstation_coupons`
  SET `coupon_valid_to` = NULL
  WHERE `coupon_valid_to` < '1000-01-01';
