<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Pagination\Pagination;
use Ticketstation\Component\Ticketstation\Administrator\Model\Mixin\ListState;

/**
 * The list of seat charts: parent tickets with a seat chart. The editor itself works through
 * the SeatplanLayout helper.
 * @since 0.0.1
 */
class SeatplansModel extends BaseDatabaseModel
{
    use ListState;

    function __construct(){

        parent::__construct();

        $this->populateListState('seatplans', [
            'search' => ['searchbox', '', 'string'],
            'event'  => ['filter_event', 0, 'int'],
            'venue'  => ['filter_venue', 0, 'int'],
            'state'  => ['filter_state', '', 'string'],
        ], [
            'startdate'  => 'a.startdate',
            'ticketname' => 'a.ticketname',
            'eventname'  => 'b.eventname',
            'venue'      => 'v.venue',
            'default'    => 'startdate DESC',
        ]);
    }

    function getPagination()
    {
        if (empty($this->_pagination))
        {
            $this->_pagination = new Pagination($this->getTotal(), $this->getState('limitstart'), $this->getState('limit'));
        }

        return $this->_pagination;
    }

    /**
     * The parent tickets with a seat chart matching the search and filters, without columns or
     * order. Their own list has its own filters: it no longer follows those of Tickets.
     *
     * @return  \Joomla\Database\DatabaseQuery
     */
    private function getFilteredQuery()
    {
        $db     = Factory::getContainer()->get('DatabaseDriver');
        $search = (string) $this->getState('filter.search');
        $event  = (int) $this->getState('filter.event');
        $venue  = (int) $this->getState('filter.venue');
        $state  = (string) $this->getState('filter.state');

        $query = $db->getQuery(true)
            ->from($db->quoteName('#__ticketstation_tickets', 'a'))
            ->join('INNER', $db->quoteName('#__ticketstation_events', 'b') . ' ON ' . $db->quoteName('b.eventid') . ' = ' . $db->quoteName('a.eventid'))
            ->join('LEFT', $db->quoteName('#__ticketstation_venues', 'v') . ' ON ' . $db->quoteName('v.id') . ' = ' . $db->quoteName('a.venue'))
            ->where($db->quoteName('a.parent') . ' = 0')
            ->where($db->quoteName('a.show_seatplans') . ' = 1')
            ->where($db->quoteName('a.eventid') . ' > 0');

        if ($search !== '')
        {
            $like = '%' . $search . '%';
            $query->where('(' . $db->quoteName('a.ticketname') . ' LIKE :name OR ' . $db->quoteName('a.ticketcode') . ' LIKE :code OR '
                    . $db->quoteName('b.eventname') . ' LIKE :event)')
                ->bind(':name', $like)
                ->bind(':code', $like)
                ->bind(':event', $like);
        }

        if ($event > 0)
        {
            $query->where($db->quoteName('a.eventid') . ' = ' . $event);
        }

        if ($venue > 0)
        {
            $query->where($db->quoteName('a.venue') . ' = ' . $venue);
        }

        if ($state === '0' || $state === '1')
        {
            $query->where($db->quoteName('a.published') . ' = ' . (int) $state);
        }

        return $query;
    }

    function getTotal() {

        if (empty($this->_total)) {

            $db = Factory::getContainer()->get('DatabaseDriver');
            $db->setQuery($this->getFilteredQuery()->select('COUNT(*)'));

            $this->_total = (int) $db->loadResult();
        }

        return $this->_total;
    }

    ## The charts, with their venue and how many seats each has (sold: sold or in a basket).
    function getList() {

        if (empty($this->data)) {

            $db = Factory::getContainer()->get('DatabaseDriver');

            $query = $this->getFilteredQuery()
                ->select([
                    'a.*',
                    'b.eventname',
                    'b.eventcode',
                    'v.venue AS venuename',
                    '(SELECT COUNT(*) FROM #__ticketstation_seatplancoords AS c WHERE c.ticketid = a.ticketid OR c.parent = a.ticketid) AS seats',
                    '(SELECT COUNT(*) FROM #__ticketstation_seatplancoords AS c WHERE (c.ticketid = a.ticketid OR c.parent = a.ticketid) AND NOT (c.orderid = 0 AND c.booked = c.blocked)) AS sold',
                ])
                ->order($this->getSortClause())
                ->order($db->quoteName('a.ticketid') . ' ASC');

            $db->setQuery($query, $this->getState('limitstart'), $this->getState('limit' ));
            $this->data = $db->loadObjectList();
        }

        return $this->data;
    }

}
