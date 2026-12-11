<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Administrator\Helper;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Joomla\Filesystem\File;

/**
 * Example data: a set of example events, one per ticket setup, that a new administrator loads with
 * one click from the control panel and removes again with one click (docs/voorbeelddata-plan.md).
 *
 * Every row the loader makes is listed in #__ticketstation_demo, so removing never touches anything
 * of the shop's own and no other query needs to know about example data. Orders, seats, waiting
 * list and history hang on an example ticket and go with it.
 *
 * Loading only happens in test mode: in test mode only users with ticketstation.testshop see the
 * shop, so nobody buys an example ticket.
 */
class DemoData
{
    /** The kinds of rows the registry lists. */
    public const VENUE  = 'venue';
    public const EVENT  = 'event';
    public const TICKET = 'ticket';
    public const COUPON = 'coupon';
    public const CLIENT = 'client';

    /**
     * The examples, in the order they are loaded and listed. Dates are relative to today, in the
     * site's timezone, so an example is never over when it is loaded. Names and descriptions come
     * from the language strings COM_TICKETSTATION_DEMO_<KEY>_*, in the site's default language.
     *
     * days/time/hours: start of the event and its length; weekday: start on that day or the next
     * one like it; capacity: of the ticket; shared: whether
     * the categories sell from the ticket's capacity (counter_choice 0) or each from its own;
     * categories: [name key, price, own capacity, own sales stop in days from today].
     */
    private const EXAMPLES = [
        'POPCONCERT' => [
            'days' => 21, 'time' => '20:00', 'hours' => 3, 'doors' => '19:30',
            'code' => 'POP', 'price' => 35.0, 'vat' => 9.0, 'capacity' => 200, 'min' => 1, 'max' => 6,
        ],
        'FAMILY' => [
            'days' => 28, 'time' => '14:00', 'hours' => 2, 'doors' => '13:30',
            'code' => 'FAM', 'price' => 17.5, 'vat' => 9.0, 'capacity' => 150, 'min' => 1, 'max' => 10,
            'shared' => true,
            'categories' => [
                ['ADULT', 17.5],
                ['CHILD', 9.5],
                ['SENIOR', 15.0],
            ],
        ],
        'FESTIVAL' => [
            'days' => 45, 'weekday' => 'friday', 'time' => '12:00', 'hours' => 59, 'doors' => '11:00',
            'code' => 'FEST', 'price' => 45.0, 'vat' => 9.0, 'capacity' => 0, 'min' => 1, 'max' => 8,
            'shared' => false,
            'categories' => [
                ['FRIDAY', 45.0, 300],
                ['SATURDAY', 45.0, 300],
                ['WEEKEND', 80.0, 100, 30],
            ],
        ],
        'REHEARSAL' => [
            'days' => 10, 'time' => '19:30', 'hours' => 2, 'doors' => '19:15',
            'code' => 'REP', 'price' => 0.0, 'vat' => 0.0, 'capacity' => 80, 'min' => 1, 'max' => 4,
        ],
    ];

    private static function db(): DatabaseInterface
    {
        return Factory::getContainer()->get('DatabaseDriver');
    }

    /**
     * Whether example data is loaded.
     */
    public static function present(): bool
    {
        $db = self::db();

        return (int) $db->setQuery($db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__ticketstation_demo')))
            ->loadResult() > 0;
    }

    /**
     * The ids of the listed rows of one kind.
     *
     * @return  int[]
     */
    public static function ids(string $type): array
    {
        $db = self::db();

        return array_map('intval', $db->setQuery($db->getQuery(true)
            ->select($db->quoteName('item_id'))
            ->from($db->quoteName('#__ticketstation_demo'))
            ->where($db->quoteName('item_type') . ' = ' . $db->quote($type)))
            ->loadColumn());
    }

    /**
     * The number of events of the shop's own.
     */
    public static function ownEventCount(): int
    {
        $db = self::db();

        return (int) $db->setQuery($db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__ticketstation_events'))
            ->where(self::notExampleSql(self::EVENT, 'eventid')))
            ->loadResult();
    }

    /**
     * SQL condition for a row that isn't example data.
     *
     * @param   string  $type    the kind of row (VENUE, EVENT, ...)
     * @param   string  $column  its id column, with table alias if needed
     */
    public static function notExampleSql(string $type, string $column): string
    {
        $db = self::db();

        return $db->quoteName($column) . ' NOT IN (SELECT ' . $db->quoteName('item_id') . ' FROM '
            . $db->quoteName('#__ticketstation_demo') . ' WHERE ' . $db->quoteName('item_type') . ' = ' . $db->quote($type) . ')';
    }

    /**
     * The example events that are loaded, for the control panel: event id, name, the example's key
     * (for its explanation) and the id of its ticket.
     *
     * @return  object[]
     */
    public static function events(): array
    {
        $db = self::db();

        $rows = $db->setQuery($db->getQuery(true)
            ->select(['e.eventid', 'e.eventname', 'e.published', 'd.example', 'MIN(t.ticketid) AS ticketid'])
            ->from($db->quoteName('#__ticketstation_demo', 'd'))
            ->join('INNER', $db->quoteName('#__ticketstation_events', 'e') . ' ON e.eventid = d.item_id')
            ->join('LEFT', $db->quoteName('#__ticketstation_tickets', 't') . ' ON t.eventid = e.eventid AND t.parent = 0')
            ->where($db->quoteName('d.item_type') . ' = ' . $db->quote(self::EVENT))
            ->group(['e.eventid', 'e.eventname', 'e.published', 'd.example', 'd.id'])
            ->order($db->quoteName('d.id') . ' ASC'))
            ->loadObjectList();

        return $rows ?: [];
    }

    /**
     * Loads the examples, all in one transaction.
     *
     * @return  int  the number of example events made
     *
     * @throws  \RuntimeException  when example data is loaded already, or the shop is live
     */
    public static function load(): int
    {
        if (self::present()) {
            throw new \RuntimeException(Text::_('COM_TICKETSTATION_DEMO_ALREADY_LOADED'));
        }

        if (!Shop::inTestMode()) {
            throw new \RuntimeException(Text::_('COM_TICKETSTATION_DEMO_NEEDS_TESTMODE'));
        }

        $db = self::db();
        $db->transactionStart();

        try {
            $venue = self::insert('#__ticketstation_venues', [
                'venue'            => self::text('VENUE'),
                'street'           => self::text('VENUE_STREET'),
                'zipcode'          => self::text('VENUE_ZIPCODE'),
                'city'             => self::text('VENUE_CITY'),
                'website'          => 'https://www.example.org',
                'emailaddress'     => 'info@example.org',
                'venuedescription' => self::text('VENUE_DESC'),
            ]);
            self::register(self::VENUE, $venue);

            foreach (self::EXAMPLES as $key => $example) {
                self::loadExample($key, $example, $venue);
            }

            $db->transactionCommit();
        } catch (\Throwable $e) {
            $db->transactionRollback();

            throw $e;
        }

        return count(self::EXAMPLES);
    }

    /**
     * Makes one example: its event, its ticket and the ticket's categories.
     */
    private static function loadExample(string $key, array $example, int $venue): void
    {
        $day = Date::localNow('Y-m-d', '+' . (int) $example['days'] . ' days');

        // An example with day categories starts on the right weekday: that day or the next one
        if (!empty($example['weekday'])) {
            $day = date('Y-m-d', strtotime($example['weekday'], strtotime($day)));
        }

        $start = $day . ' ' . $example['time'] . ':00';
        $end   = date('Y-m-d H:i:s', strtotime($start . ' +' . (int) $example['hours'] . ' hours'));

        $event = self::insert('#__ticketstation_events', [
            'eventname'        => self::text($key . '_EVENT'),
            'eventdate'        => $start,
            'eventcode'        => 'DEMO-' . $example['code'],
            'eventdescription' => self::text($key . '_DESC'),
            'published'        => 1,
            'presale_display'  => 1,
        ]);
        self::register(self::EVENT, $event, $key);

        $categories = $example['categories'] ?? [];

        $ticket = self::insert('#__ticketstation_tickets', [
            'eventid'                => $event,
            'venue'                  => $venue,
            'parent'                 => 0,
            'active'                 => 1,
            'ticketname'             => self::text($key . '_TICKET'),
            'ticketcode'             => $example['code'],
            'startdate'              => $start,
            'enddate'                => $end,
            'doors_open'             => $example['doors'],
            'ticketprice'            => $example['price'],
            'vat_percentage'         => $example['vat'],
            'min_qty'                => $example['min'],
            'max_qty'                => $example['max'],
            'starting_total_tickets' => $example['capacity'],
            'counter_choice'         => $categories && empty($example['shared']) ? 1 : 0,
            'show_seatplans'         => 0,
            'scans_on'               => 1,
            'published'              => 1,
            'ticket_size'            => 'A5',
            'ticket_orientation'     => 'P',
        ]);
        self::register(self::TICKET, $ticket, $key);

        if (!$categories) {
            return;
        }

        $rows = [];

        foreach ($categories as $category) {
            $row = [
                'ticketname'     => self::text('CATEGORY_' . $category[0]),
                'ticketprice'    => $category[1],
                'vat_percentage' => $example['vat'],
                'min_qty'        => 0,
                'max_qty'        => 0,
                'active'         => 1,
            ];

            // Only with a capacity per category; with a shared one the column isn't in the table
            if (empty($example['shared'])) {
                $row['starting_total_tickets'] = (int) ($category[2] ?? 0);
            }

            if (!empty($category[3])) {
                $row['sale_stop'] = Date::localNow('Y-m-d', '+' . (int) $category[3] . ' days') . ' 23:59:00';
            }

            $rows[] = $row;
        }

        // As the tab Price categories and sections saves them, so a category is made in one place
        TicketCategories::save($ticket, $rows);

        // The categories hang on the ticket and go with it, but are listed too, so the Events
        // list and the safety check on removal see them without asking for their parent
        foreach (array_column(TicketCategories::formRows($ticket), 'ticketid') as $categoryId) {
            self::register(self::TICKET, (int) $categoryId, $key);
        }
    }

    /**
     * Removes the example data and what hangs on it, all in one transaction. An example event with
     * an order that isn't a test order, or a test order that also holds a ticket of the shop's
     * own, stays: the administrator apparently uses it, and a real order must never disappear.
     *
     * @return  object  removed (number of events), kept (names of the events that stayed)
     */
    public static function remove(): object
    {
        $db     = self::db();
        $events = self::ids(self::EVENT);
        $kept   = [];

        // Every ticket of an example event, also one the administrator added to it
        $tickets = $events ? array_map('intval', $db->setQuery($db->getQuery(true)
            ->select($db->quoteName('ticketid'))
            ->from($db->quoteName('#__ticketstation_tickets'))
            ->whereIn($db->quoteName('eventid'), $events))
            ->loadColumn()) : [];
        $tickets = array_values(array_unique(array_merge($tickets, self::ids(self::TICKET))));

        $inUse = self::inUse($tickets);

        if ($inUse) {
            $kept   = array_values($inUse);
            $events = array_values(array_diff($events, array_map('intval', array_keys($inUse))));

            // The tickets of the events that stay, stay too
            $keptTickets = array_map('intval', $db->setQuery($db->getQuery(true)
                ->select($db->quoteName('ticketid'))
                ->from($db->quoteName('#__ticketstation_tickets'))
                ->whereIn($db->quoteName('eventid'), array_map('intval', array_keys($inUse))))
                ->loadColumn());
            $tickets = array_values(array_diff($tickets, $keptTickets));
        }

        $db->transactionStart();

        try {
            if ($tickets) {
                // First, so taking the orders away offers no freed ticket to a waiting list (and mails nobody)
                $db->setQuery($db->getQuery(true)
                    ->delete($db->quoteName('#__ticketstation_waitinglist'))
                    ->whereIn($db->quoteName('ticketid'), $tickets))
                    ->execute();

                self::removeOrders($tickets);
                self::removeTickets($tickets);
            }

            if ($events) {
                foreach (['#__ticketstation_event_mails', '#__ticketstation_events'] as $table) {
                    $db->setQuery($db->getQuery(true)
                        ->delete($db->quoteName($table))
                        ->whereIn($db->quoteName('eventid'), $events))
                        ->execute();
                }
            }

            self::removeCoupons(self::ids(self::COUPON));
            self::removeClients(self::ids(self::CLIENT));
            $venues = self::removeVenues(self::ids(self::VENUE));

            // Out of the registry: what is gone. What stayed is still example data.
            self::unregister(self::EVENT, $events);
            self::unregister(self::TICKET, $tickets);
            self::unregister(self::VENUE, $venues);

            if (!$kept) {
                $db->setQuery($db->getQuery(true)->delete($db->quoteName('#__ticketstation_demo')))->execute();
            }

            $db->transactionCommit();
        } catch (\Throwable $e) {
            $db->transactionRollback();

            throw $e;
        }

        TestData::reset();

        return (object) ['removed' => count($events), 'kept' => $kept];
    }

    /**
     * The example events that must stay: with an order that isn't a test order, or a test order
     * that also holds a ticket outside the example data.
     *
     * @param   int[]  $tickets
     *
     * @return  array<int,string>  event id => event name
     */
    private static function inUse(array $tickets): array
    {
        if (!$tickets) {
            return [];
        }

        $db   = self::db();
        $list = implode(',', $tickets);

        $sql = 'SELECT DISTINCT e.eventid, e.eventname'
            . ' FROM ' . $db->quoteName('#__ticketstation_orders') . ' AS o'
            . ' INNER JOIN ' . $db->quoteName('#__ticketstation_events') . ' AS e ON e.eventid = o.eventid'
            . ' WHERE o.ticketid IN (' . $list . ')'
            . ' AND (o.test = 0 OR EXISTS (SELECT 1 FROM ' . $db->quoteName('#__ticketstation_orders') . ' AS x'
            . ' WHERE x.ordercode = o.ordercode AND x.ticketid NOT IN (' . $list . ')))';

        return $db->setQuery($sql)->loadAssocList('eventid', 'eventname') ?: [];
    }

    /**
     * Removes the (test) orders on the given tickets the way the Box Office deletes an order, with
     * their invoices and payments.
     *
     * @param   int[]  $tickets
     */
    private static function removeOrders(array $tickets): void
    {
        $db    = self::db();
        $codes = array_values(array_filter(array_map('strval', $db->setQuery($db->getQuery(true)
            ->select('DISTINCT ' . $db->quoteName('ordercode'))
            ->from($db->quoteName('#__ticketstation_orders'))
            ->whereIn($db->quoteName('ticketid'), $tickets))
            ->loadColumn()), 'ctype_digit'));

        if (!$codes) {
            return;
        }

        $boxoffice = Factory::getApplication()->bootComponent('com_ticketstation')->getMVCFactory()
            ->createModel('Boxoffice', 'Administrator', ['ignore_request' => true]);
        $boxoffice->removeTickets($codes);

        foreach ($codes as $code) {
            (new Invoice)->remove($code);
            (new Transaction)->remove($code);
        }
    }

    /**
     * Removes tickets with their seats, seat chart settings and design files.
     *
     * @param   int[]  $tickets
     */
    private static function removeTickets(array $tickets): void
    {
        $db = self::db();

        $images = $db->setQuery($db->getQuery(true)
            ->select($db->quoteName('background_image'))
            ->from($db->quoteName('#__ticketstation_seatplansettings'))
            ->whereIn($db->quoteName('ticketid'), $tickets)
            ->where($db->quoteName('background_image') . ' != ' . $db->quote('')))
            ->loadColumn();

        foreach (['#__ticketstation_seatplancoords', '#__ticketstation_seatplansettings', '#__ticketstation_tickets'] as $table) {
            $db->setQuery($db->getQuery(true)
                ->delete($db->quoteName($table))
                ->whereIn($db->quoteName('ticketid'), $tickets))
                ->execute();
        }

        foreach ($images as $image) {
            SeatplanLayout::deleteImageIfUnused((string) $image);
        }

        $path = JPATH_ADMINISTRATOR . '/components/com_ticketstation/assets/etickets/eTicket-';

        foreach ($tickets as $ticket) {
            foreach (['.jpg', '.pdf'] as $extension) {
                if (is_file($path . $ticket . $extension)) {
                    File::delete($path . $ticket . $extension);
                }
            }
        }
    }

    /**
     * Removes the example coupons with their unique codes.
     *
     * @param   int[]  $coupons
     */
    private static function removeCoupons(array $coupons): void
    {
        if (!$coupons) {
            return;
        }

        $db = self::db();

        foreach (['#__ticketstation_coupon_codes', '#__ticketstation_coupons'] as $table) {
            $db->setQuery($db->getQuery(true)
                ->delete($db->quoteName($table))
                ->whereIn($db->quoteName('coupon_id'), $coupons))
                ->execute();
        }

        self::unregister(self::COUPON, $coupons);
    }

    /**
     * Removes the example customers that no order refers to any more.
     *
     * @param   int[]  $clients
     */
    private static function removeClients(array $clients): void
    {
        if (!$clients) {
            return;
        }

        $db   = self::db();
        $used = array_map('intval', $db->setQuery($db->getQuery(true)
            ->select('DISTINCT ' . $db->quoteName('userid'))
            ->from($db->quoteName('#__ticketstation_orders'))
            ->whereIn($db->quoteName('userid'), $clients))
            ->loadColumn());
        $gone = array_values(array_diff($clients, $used));

        if ($gone) {
            $db->setQuery($db->getQuery(true)
                ->delete($db->quoteName('#__ticketstation_clients'))
                ->whereIn($db->quoteName('clientid'), $gone))
                ->execute();
        }

        self::unregister(self::CLIENT, $gone);
    }

    /**
     * Removes the example venues that no ticket uses any more, with their seat chart templates.
     *
     * @param   int[]  $venues
     *
     * @return  int[]  the venues removed
     */
    private static function removeVenues(array $venues): array
    {
        if (!$venues) {
            return [];
        }

        $db   = self::db();
        $used = array_map('intval', $db->setQuery($db->getQuery(true)
            ->select('DISTINCT ' . $db->quoteName('venue'))
            ->from($db->quoteName('#__ticketstation_tickets'))
            ->whereIn($db->quoteName('venue'), $venues))
            ->loadColumn());
        $gone = array_values(array_diff($venues, $used));

        if ($gone) {
            SeatplanLayout::deleteVenueTemplates($gone);

            $db->setQuery($db->getQuery(true)
                ->delete($db->quoteName('#__ticketstation_venues'))
                ->whereIn($db->quoteName('id'), $gone))
                ->execute();
        }

        return $gone;
    }

    /**
     * Inserts a row, filling the columns that have no default and weren't given with an empty
     * value of their type, as the forms do.
     *
     * @return  int  the new row's id
     */
    private static function insert(string $table, array $values): int
    {
        $db = self::db();

        foreach ($db->getTableColumns($table, false) as $name => $column) {
            if (array_key_exists($name, $values) || $column->Null !== 'NO' || $column->Default !== null
                || stripos((string) $column->Extra, 'auto_increment') !== false) {
                continue;
            }

            $type = strtolower((string) $column->Type);

            if (preg_match('/^(tiny|small|medium|big)?int|^double|^float|^decimal/', $type)) {
                $values[$name] = 0;
            } elseif (preg_match('/^(datetime|timestamp|date)/', $type)) {
                $values[$name] = Date::localNow();
            } else {
                $values[$name] = '';
            }
        }

        $object = (object) $values;
        $db->insertObject($table, $object);

        return (int) $db->insertid();
    }

    private static function register(string $type, int $id, string $example = ''): void
    {
        $object = (object) [
            'item_type' => $type,
            'item_id'   => $id,
            'example'   => $example,
            'created'   => Factory::getDate()->toSql(),
        ];

        self::db()->insertObject('#__ticketstation_demo', $object);
    }

    /**
     * @param   int[]  $ids
     */
    private static function unregister(string $type, array $ids): void
    {
        if (!$ids) {
            return;
        }

        $db = self::db();
        $db->setQuery($db->getQuery(true)
            ->delete($db->quoteName('#__ticketstation_demo'))
            ->where($db->quoteName('item_type') . ' = ' . $db->quote($type))
            ->whereIn($db->quoteName('item_id'), $ids))
            ->execute();
    }

    /**
     * An example text in the site's default language, as a visitor reads it.
     */
    private static function text(string $key): string
    {
        return TicketLanguage::sample('COM_TICKETSTATION_DEMO_' . $key);
    }
}
