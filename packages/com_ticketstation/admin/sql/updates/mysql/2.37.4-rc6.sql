-- Whether the event list shows the "Doors open" time. On by default, so existing sites keep showing it.
ALTER TABLE `#__ticketstation_config`
  ADD COLUMN `show_doors_open_eventlist` tinyint(1) NOT NULL DEFAULT 1 AFTER `show_price_eventlist` /** CAN FAIL **/;
