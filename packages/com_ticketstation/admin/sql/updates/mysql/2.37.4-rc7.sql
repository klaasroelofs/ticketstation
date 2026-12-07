-- Whether the ticket page (event page and seat chart page) shows the "Doors open" time. On by default, so existing sites keep showing it.
ALTER TABLE `#__ticketstation_config`
  ADD COLUMN `show_doors_open_ticketpage` tinyint(1) NOT NULL DEFAULT 1 AFTER `show_doors_open_eventlist` /** CAN FAIL **/;
