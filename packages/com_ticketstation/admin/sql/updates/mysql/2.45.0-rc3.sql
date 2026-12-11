-- A price category prints with the design and layout of its parent ticket, unless own_design is
-- on. Existing child tickets with a design of their own are switched on in the installer script
-- (com_ticketstation script.php, TicketCategories::convertDesigns()).
ALTER TABLE `#__ticketstation_tickets`
  ADD COLUMN `own_design` tinyint(1) NOT NULL DEFAULT 0 AFTER `own_sale_stop` /** CAN FAIL **/;
