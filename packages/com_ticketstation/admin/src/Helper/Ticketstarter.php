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

## no direct access
defined('_JEXEC') or die('Restricted access');

    class Ticketstarter
{
    function publishTickets()
    {
        $now = Factory::getDate();
        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true);

        $fields = array(
            $db->quoteName('published') . ' = 1'
        );

        $conditions = array(
            ## A price category follows its parent (TicketCategories::mirror()).
            $db->quoteName('parent') . ' = 0',
            $db->quoteName('use_auto_publish') . ' = 1',
            $db->quoteName('published') . ' = 0',
            $db->quoteName('publish_date_time') . ' <= ' . $db->quote( Date::localNow() ),
            ## A ticket past its end is never put on sale again; unpublishTickets() would take it off again at once.
            'NOT ' . self::endedSql($db)
        );

        ## A ticket whose categories are all switched off has nothing to sell
        if ($allOff = TicketCategories::allOff())
        {
            $conditions[] = $db->quoteName('ticketid') . ' NOT IN (' . implode(',', $allOff) . ')';
        }

        $query->update($db->quoteName('#__ticketstation_tickets'))->set($fields)->where($conditions);

        $db->setQuery($query);

        $result = $db->execute();

        ## When query goes wrong.. Show message with error.
        if (!$result)
        {
            return false;
        }

        ## The categories of a ticket that went on sale go along.
        if ($db->getAffectedRows() > 0)
        {
            TicketCategories::mirror();
        }

        return true;
    }

    ## Function to unpublish tickets:
    function unpublishTickets()
    {
        ## Getting the current date (NOW)
        $now = Factory::getDate();
        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true);

        $fields = array(
            $db->quoteName('published') . ' = 0'
        );

        ## A ticket goes off sale at its sales stop, and at the latest when its end date and time has passed.
        $conditions = array(
            ## A price category follows its parent (TicketCategories::mirror()).
            $db->quoteName('parent') . ' = 0',
            $db->quoteName('published') . ' = 1',
            '((' . $db->quoteName('use_sale_stop') . ' = 1 AND ' . $db->quoteName('sale_stop') . ' < ' . $db->quote( Date::localNow() ) . ')'
                . ' OR ' . self::endedSql($db) . ')'
        );

        $query->update($db->quoteName('#__ticketstation_tickets'))->set($fields)->where($conditions);

        $db->setQuery($query);

        $result = $db->execute();

        ## When query goes wrong.. Show message with error.
        if (!$result)
        {
            return false;
        }

        $changed = $db->getAffectedRows() > 0;

        ## A category with a sales stop of its own (early bird) goes off sale at that stop.
        $db->setQuery($db->getQuery(true)
            ->update($db->quoteName('#__ticketstation_tickets'))
            ->set($db->quoteName('published') . ' = 0')
            ->where([
                $db->quoteName('parent') . ' > 0',
                $db->quoteName('published') . ' = 1',
                $db->quoteName('own_sale_stop') . ' = 1',
                $db->quoteName('use_sale_stop') . ' = 1',
                $db->quoteName('sale_stop') . ' < ' . $db->quote( Date::localNow() ),
            ]))
            ->execute();

        ## The categories of a ticket that went off sale go along.
        if ($changed)
        {
            TicketCategories::mirror();
        }

        return true;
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

    function unpublishEvent()
    {
        ## Getting the current date (NOW)
        $now = Factory::getDate();
        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true);

        $fields = array(
            $db->quoteName('published') . ' = 0'
        );

        $conditions = array(
            $db->quoteName('automatic_change_state') . ' = 1',
            $db->quoteName('closingdate') . ' < ' . $db->quote( Date::localNow() )
        );

        $query->update($db->quoteName('#__ticketstation_events'))->set($fields)->where($conditions);

        $db->setQuery($query);

        $result = $db->execute();

        ## When query goes wrong.. Show message with error.
        if (!$result)
        {
            return false;
        }

        return true;
    }

    function publishEvent()
    {
        $now = Factory::getDate();
        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true);

        $fields = array(
            $db->quoteName('published') . ' = 1'
        );

        $conditions = array(
            $db->quoteName('automatic_change_state') . ' = 1',
            $db->quoteName('startdate') . ' <= ' . $db->quote( Date::localNow() )
        );

        $query->update($db->quoteName('#__ticketstation_events'))->set($fields)->where($conditions);

        $db->setQuery($query);

        $result = $db->execute();

        ## When query goes wrong.. Show message with error.
        if (!$result)
        {
            return false;
        }

        return true;
    }
}