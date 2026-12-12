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

/**
 * Whether events and tickets are on sale, as articles in Joomla: published, but pending.
 *
 * - `state` is what the admin chose (the toggle in the lists): published or unpublished.
 * - `published` says whether the event or parent ticket is on sale now, and is what every page,
 *   the basket and the checkout read. It is derived here: published when `state` is, and the
 *   dates allow it. So an unpublished item stays unpublished, whatever its dates, and a published
 *   one waits for its publish date and goes off sale at its sales stop or end.
 *
 * The automatic tasks sync all of them on every request (TicketstationComponent); toggling and
 * saving sync the items concerned, so a change shows at once. With "Run automatic tasks" off the
 * dates are ignored and `published` simply follows `state`.
 *
 * Categories (child tickets) have no state of their own: TicketCategories::mirror() derives theirs
 * from their parent.
 */
class Ticketstarter
{
    /**
     * Whether "Run automatic tasks" (Configuration, tab General) is on, so the dates count.
     */
    public static function datesCount(): bool
    {
        $config = (new Config)->getPartialConfig(['remove_unfinished']);

        return (int) ($config->remove_unfinished ?? 0) === 1;
    }

    /**
     * Derives `published` of parent tickets.
     *
     * @param   int[]|null  $ids    only these tickets (categories among them are ignored); null for all
     * @param   bool|null   $dates  whether the dates count; null to follow "Run automatic tasks"
     */
    public static function syncTickets(?array $ids = null, ?bool $dates = null): void
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $dates = $dates ?? self::datesCount();

        if ($ids !== null) {
            $ids = array_values(array_filter(array_map('intval', $ids)));

            if (!$ids) {
                return;
            }
        }

        $now  = $db->quote(Date::localNow());
        $sale = [$db->quoteName('state') . ' = 1'];

        if ($dates) {
            $sale[] = '(' . $db->quoteName('use_auto_publish') . ' = 0 OR ' . $db->quoteName('publish_date_time') . ' <= ' . $now . ')';
            $sale[] = 'NOT (' . $db->quoteName('use_sale_stop') . ' = 1 AND ' . $db->quoteName('sale_stop') . ' < ' . $now . ')';
            $sale[] = 'NOT ' . self::endedSql($db);
        }

        // A ticket whose categories are all switched off has nothing to sell
        if ($allOff = TicketCategories::allOff($ids)) {
            $sale[] = $db->quoteName('ticketid') . ' NOT IN (' . implode(',', $allOff) . ')';
        }

        $value = 'IF(' . implode(' AND ', $sale) . ', 1, 0)';

        $query = $db->getQuery(true)
            ->update($db->quoteName('#__ticketstation_tickets'))
            ->set($db->quoteName('published') . ' = ' . $value)
            ->where($db->quoteName('parent') . ' = 0')
            ->where($db->quoteName('published') . ' <> ' . $value);

        if ($ids !== null) {
            $query->whereIn($db->quoteName('ticketid'), $ids);
        }

        $db->setQuery($query)->execute();

        // The categories of a ticket that went on or off sale go along.
        if ($db->getAffectedRows() > 0) {
            $ids === null ? TicketCategories::mirror() : TicketCategories::mirrorFor($ids);
        }

        if (!$dates) {
            return;
        }

        // A category with a sales stop of its own (early bird) goes off sale at that stop.
        $query = $db->getQuery(true)
            ->update($db->quoteName('#__ticketstation_tickets'))
            ->set($db->quoteName('published') . ' = 0')
            ->where([
                $db->quoteName('parent') . ' > 0',
                $db->quoteName('published') . ' = 1',
                $db->quoteName('own_sale_stop') . ' = 1',
                $db->quoteName('use_sale_stop') . ' = 1',
                $db->quoteName('sale_stop') . ' < ' . $now,
            ]);

        if ($ids !== null) {
            $query->where('(' . $db->quoteName('ticketid') . ' IN (' . implode(',', $ids) . ') OR '
                . $db->quoteName('parent') . ' IN (' . implode(',', $ids) . '))');
        }

        $db->setQuery($query)->execute();
    }

    /**
     * Derives `published` of events: with "Automatically (un)publish event" on, from the first
     * date (an empty one: straight away) until the second has passed (an empty one: for good).
     *
     * @param   int[]|null  $ids    only these events; null for all
     * @param   bool|null   $dates  whether the dates count; null to follow "Run automatic tasks"
     */
    public static function syncEvents(?array $ids = null, ?bool $dates = null): void
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $dates = $dates ?? self::datesCount();

        if ($ids !== null) {
            $ids = array_values(array_filter(array_map('intval', $ids)));

            if (!$ids) {
                return;
            }
        }

        $now  = $db->quote(Date::localNow());
        $sale = $db->quoteName('state') . ' = 1';

        if ($dates) {
            $sale .= ' AND (' . $db->quoteName('automatic_change_state') . ' = 0 OR ('
                . '(' . $db->quoteName('startdate') . ' IS NULL OR ' . $db->quoteName('startdate') . ' <= ' . $now . ')'
                . ' AND (' . $db->quoteName('closingdate') . ' IS NULL OR ' . $db->quoteName('closingdate') . ' >= ' . $now . ')))';
        }

        $value = 'IF(' . $sale . ', 1, 0)';

        $query = $db->getQuery(true)
            ->update($db->quoteName('#__ticketstation_events'))
            ->set($db->quoteName('published') . ' = ' . $value)
            ->where($db->quoteName('published') . ' <> ' . $value);

        if ($ids !== null) {
            $query->whereIn($db->quoteName('eventid'), $ids);
        }

        $db->setQuery($query)->execute();
    }

    /**
     * SQL condition for a ticket whose end date and time has passed (site-local time). An end that
     * was never filled in (stored as 1970-01-01 by older versions) doesn't count as passed, so
     * such a ticket is not taken off sale on the strength of a date nobody entered.
     *
     * @param   object  $db      database driver
     * @param   string  $column  the end date column, with a table alias when the query has one
     */
    public static function endedSql($db, string $column = 'enddate')
    {
        return '(' . $db->quoteName($column) . ' > ' . $db->quote('1970-01-02 00:00:00')
            . ' AND ' . $db->quoteName($column) . ' < ' . $db->quote( Date::localNow() ) . ')';
    }

    /**
     * The moment a published ticket goes off sale, for the list's status icon (Published, but has
     * expired), in site-local time: the earlier of its sales stop and its end. Null when it has
     * neither.
     */
    public static function ticketEnd(object $ticket): ?string
    {
        $ends = [];

        if ((int) ($ticket->use_sale_stop ?? 0) === 1 && Date::isDate($ticket->sale_stop ?? null)) {
            $ends[] = (string) $ticket->sale_stop;
        }

        if (Date::isDate($ticket->enddate ?? null) && (string) $ticket->enddate > '1970-01-02 00:00:00') {
            $ends[] = (string) $ticket->enddate;
        }

        return $ends ? min($ends) : null;
    }
}
