-- Price categories (child tickets) follow their parent ticket: active is the category's own on/off
-- switch (published is now parent published AND active), own_sale_stop keeps a category's own
-- sales stop (early bird) instead of the parent's. The existing child tickets are converted in
-- the installer script (com_ticketstation script.php, convertCategories()).
ALTER TABLE `#__ticketstation_tickets`
  ADD COLUMN `active` tinyint(1) NOT NULL DEFAULT 1 AFTER `parent` /** CAN FAIL **/;
ALTER TABLE `#__ticketstation_tickets`
  ADD COLUMN `own_sale_stop` tinyint(1) NOT NULL DEFAULT 0 AFTER `sale_stop` /** CAN FAIL **/;
