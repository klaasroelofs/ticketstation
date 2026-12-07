-- Why a seat on a seat chart is blocked, filled in by hand in the seat plan editor.
ALTER TABLE `#__ticketstation_seatplancoords`
  ADD COLUMN `block_reason` varchar(255) NOT NULL DEFAULT '' AFTER `blocked` /** CAN FAIL **/;
