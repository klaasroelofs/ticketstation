-- Keep: an order an admin marked to be kept, which the automatic cleanup never removes.
ALTER TABLE `#__ticketstation_orders`
  ADD COLUMN `keep` tinyint(1) NOT NULL DEFAULT 0 AFTER `test` /** CAN FAIL **/;
