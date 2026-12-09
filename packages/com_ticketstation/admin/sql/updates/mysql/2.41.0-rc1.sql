-- Venues no longer have a published state: it only hid a venue from the ticket form's Venue list.
ALTER TABLE `#__ticketstation_venues`
  DROP COLUMN `published` /** CAN FAIL **/;
