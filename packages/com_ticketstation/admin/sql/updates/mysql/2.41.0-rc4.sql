-- Customers no longer have a published state: nothing read it, it was only shown and switched in the Customers list.
ALTER TABLE `#__ticketstation_clients`
  DROP COLUMN `published` /** CAN FAIL **/;
