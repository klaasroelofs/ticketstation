-- Published, but pending (as articles in Joomla). `state` is what the admin chose in the list:
-- published or unpublished. `published` keeps saying whether the event or ticket is on sale now; the
-- automatic tasks (Ticketstarter::sync()) derive it from `state` and the dates. So an unpublished
-- item stays unpublished, also after its publish date, and a published one with a publish date
-- still to come waits for that date.
ALTER TABLE `#__ticketstation_events`
  ADD COLUMN `state` tinyint(1) NOT NULL DEFAULT '0' AFTER `published` /** CAN FAIL **/;
ALTER TABLE `#__ticketstation_tickets`
  ADD COLUMN `state` tinyint(1) NOT NULL DEFAULT '0' AFTER `published` /** CAN FAIL **/;

-- What is on sale now stays so.
UPDATE `#__ticketstation_events` SET `state` = `published`;
UPDATE `#__ticketstation_tickets` SET `state` = `published`;

-- Until now an unpublished item with automatic publishing meant "waiting for its date", and the
-- automatic tasks published it again once the date had passed: so it was published, but pending.
UPDATE `#__ticketstation_events` SET `state` = 1 WHERE `automatic_change_state` = 1;
UPDATE `#__ticketstation_tickets` SET `state` = 1 WHERE `parent` = 0 AND `use_auto_publish` = 1;

-- Published by hand before its publish date: on sale already, so it doesn't wait for that date now.
UPDATE `#__ticketstation_events` SET `startdate` = NULL
  WHERE `automatic_change_state` = 1 AND `published` = 1 AND `startdate` > NOW();
-- Its categories follow their ticket, so they go first, while the ticket still says so.
UPDATE `#__ticketstation_tickets` AS c
  INNER JOIN `#__ticketstation_tickets` AS p ON p.`ticketid` = c.`parent`
  SET c.`use_auto_publish` = 0
  WHERE p.`parent` = 0 AND p.`use_auto_publish` = 1 AND p.`published` = 1 AND p.`publish_date_time` > NOW();
UPDATE `#__ticketstation_tickets` SET `use_auto_publish` = 0
  WHERE `parent` = 0 AND `use_auto_publish` = 1 AND `published` = 1 AND `publish_date_time` > NOW();
