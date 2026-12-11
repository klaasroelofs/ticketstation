-- The category (price category or section) gets a layout field of its own, so the ticket name and
-- the category name can both be printed. The installer script moves the ticket name position of
-- tickets with categories to the category, so existing tickets print as before
-- (com_ticketstation script.php, TicketCategories::moveCategoryNames()).
ALTER TABLE `#__ticketstation_tickets`
  ADD COLUMN `category_fontcolor` varchar(6) NOT NULL DEFAULT '' AFTER `ticketname_position` /** CAN FAIL **/;
ALTER TABLE `#__ticketstation_tickets`
  ADD COLUMN `category_fontsize` varchar(3) NOT NULL DEFAULT '' AFTER `category_fontcolor` /** CAN FAIL **/;
ALTER TABLE `#__ticketstation_tickets`
  ADD COLUMN `category_position` varchar(10) NOT NULL DEFAULT '' AFTER `category_fontsize` /** CAN FAIL **/;
