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
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\CMS\Pagination\Pagination;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Availability;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Date;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Refund;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Tickets;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Ticketstarter;
use Ticketstation\Component\Ticketstation\Administrator\Model\Mixin\ListState;
use Joomla\CMS\Uri\Uri;
use Joomla\Utilities\ArrayHelper;
use Joomla\CMS\Client\ClientHelper;
use Joomla\Filesystem\File;
use Ticketstation\Component\Ticketstation\Administrator\Helper\TestData;

/**
 * Ticketstation Events Model
 * @since 0.0.1
 */
class EventsModel extends ListModel
{
    use ListState;

    function __construct()
    {
        parent::__construct();

        $app    	= Factory::getApplication();

        $this->populateListState('events', [
            'search' => ['searchbox', '', 'string'],
            'state'  => ['filter_state', '', 'string'],
            'period' => ['filter_period', '', 'cmd'],
        ], [
            'eventname' => 'eventname',
            'eventdate' => 'eventdate',
            'eventid'   => 'eventid',
            'default'   => 'eventdate DESC',
        ]);

        $array = $app->getInput()->get('cid', array(0), 'array');
        $this->id = (int)$array[0];
    }

    /**
     * The events matching the search and filters, without columns or order.
     *
     * @return  \Joomla\Database\DatabaseQuery
     */
    private function getFilteredQuery()
    {
        $db     = Factory::getContainer()->get('DatabaseDriver');
        $query  = $db->getQuery(true)->from($db->quoteName('#__ticketstation_events'));
        $search = (string) $this->getState('filter.search');
        $state  = (string) $this->getState('filter.state');
        $period = (string) $this->getState('filter.period');

        if ($search !== '')
        {
            $like = '%' . $search . '%';
            $query->where('(' . $db->quoteName('eventname') . ' LIKE :name OR ' . $db->quoteName('eventcode') . ' LIKE :code)')
                ->bind(':name', $like)
                ->bind(':code', $like);
        }

        // Filtered on the admin's choice, as the list shows it (published, but pending included)
        if ($state === '0' || $state === '1')
        {
            $query->where($db->quoteName('state') . ' = ' . (int) $state);
        }

        // Event dates are stored in site-local time; an event of today still counts as upcoming.
        if ($period === 'upcoming' || $period === 'past')
        {
            $today = Date::localNow('Y-m-d 00:00:00');
            $query->where($db->quoteName('eventdate') . ($period === 'upcoming' ? ' >= ' : ' < ') . ':today')
                ->bind(':today', $today);
        }

        return $query;
    }

    function getPagination()
    {
        if (empty($this->_pagination))
        {
            $this->_pagination = new Pagination( $this->getTotal(), $this->getState('limitstart'), $this->getState('limit') );
        }

        return $this->_pagination;
    }

    function getTotal()
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery($this->getFilteredQuery()->select('COUNT(*)'));

        $this->_total = (int) $db->loadResult();

        return $this->_total;
    }

    function getList()
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        // The chosen order, events of the same date or name newest first.
        $query = $this->getFilteredQuery()
            ->select('*')
            ->order($this->getSortClause())
            ->order($db->quoteName('eventid') . ' DESC');

        $db->setQuery($query, $this->getState('limitstart'), $this->getState('limit' ));
        $this->data = $db->loadObjectList();

        return $this->data;
    }

    function getSold()
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true);

        $query->select(array('eventid', 'COUNT(orderid) AS soldtickets'));
        $query->from($db->quoteName('#__ticketstation_orders'));
        $query->where(TestData::condition('test'));
        $query->where($db->quoteName('paid') . ' = 1');
        $query->where(Refund::heldSql());
        $query->group($db->quoteName('eventid'));

        $db->setQuery($query);

        return $db->loadObjectList();
    }

    function getPending()
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true);

        $query->select(array('eventid', 'COUNT(orderid) AS pending_tickets'));
        $query->from($db->quoteName('#__ticketstation_orders'));
        $query->where(TestData::condition('test'));
        $query->where($db->quoteName('paid') . ' = 3');
        $query->group($db->quoteName('eventid'));

        $db->setQuery($query);
        $data = $db->loadObjectList();

        return $data;
    }

    function getAdded()
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true);

        $query->select(array('eventid', 'ticketid'));
        $query->from($db->quoteName('#__ticketstation_tickets'));
        $query->where($db->quoteName('parent') . ' = 0');

        $db->setQuery($query);

        ## The capacity per top-level ticket comes from Availability: the seats on the chart for
        ## a seated ticket, the Capacity (or the sum over the variants) for a quantity ticket.
        $totals = array();

        foreach ($db->loadObjectList() as $ticket)
        {
            if (!isset($totals[$ticket->eventid]))
            {
                $totals[$ticket->eventid] = (object) array('eventid' => $ticket->eventid, 'total' => 0);
            }

            $totals[$ticket->eventid]->total += Availability::summary((int) $ticket->ticketid)->capacity;
        }

        return array_values($totals);
    }

    function getUnfinished()
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true);

        $query->select(array('eventid', 'COUNT(orderid) AS unfinished_orders'));
        $query->from($db->quoteName('#__ticketstation_orders'));
        $query->where(TestData::condition('test'));
        $query->where($db->quoteName('paid') . ' = 0');
        $query->where($db->quoteName('userid') . ' = 0');
        $query->group($db->quoteName('eventid'));

        $db->setQuery($query);
        $data = $db->loadObjectList();

        return $data;
    }

    function getData()
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true);

        $query->select('*');
        $query->from($db->quoteName('#__ticketstation_events'));
        $query->where($db->quoteName('eventid') . ' = '. $db->quote((int)$this->id));

        $db->setQuery($query);
        $data = $db->loadObject();

        return $data;
    }

    function getConfig()
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true);

        $query->select('*');
        $query->from($db->quoteName('#__ticketstation_config'));
        $query->where($db->quoteName('configid') . ' = '. $db->quote(1));

        $db->setQuery($query);
        $data = $db->loadObject();

        return $data;
    }

    function publish($cid = array(), $publish = 1)
    {
        ## Count the cids
        if (count( $cid ))
        {
            ## Make cids safe, against SQL injections
            ArrayHelper::toInteger($cid);
            ## Implode cids for more actions (when more selected)
            $cids = implode( ',', $cid );

            $db = Factory::getContainer()->get('DatabaseDriver');

            $query = $db->getQuery(true);

            // The admin's choice; whether the event is on sale now follows from it and the dates
            // (published, but pending until its publish date).
            $fields = array(
                $db->quoteName('state') . ' = ' . $db->quote((int) $publish)
            );

            $conditions = array(
                $db->quoteName('eventid') . ' IN ('.$cids.')'
            );

            $query->update($db->quoteName('#__ticketstation_events'))->set($fields)->where($conditions);

            $db->setQuery($query);

            $result = $db->execute();

            if (!$result) {
                return false;
            }

            // On or off sale by the new state and the dates
            Ticketstarter::syncEvents($cid);
        }

        return true;
    }

    function remove($cid = array())
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        ClientHelper::setCredentialsFromRequest('ftp');

        $path 	= Uri::root() . '/administrator/components/com_ticketstation/tickets/';

        ArrayHelper::toInteger($cid);
        $cids = implode( ',', $cid );

        $query = $db->getQuery(true);

        $query->select(array('orderid', 'ordercode', 'ticketid'));
        $query->from($db->quoteName('#__ticketstation_orders'));
        $query->where($db->quoteName('eventid') . ' IN ('.implode( ',', $cid ).')');

        $db->setQuery( $query );
        $data = $db->loadObjectList();

        $config = $this->getConfig();

        ## Loop the ticketnumbers for deletion
        for ($i = 0, $n = count($data); $i < $n; $i++ )
        {
            $row  = $data[$i];

            foreach ([Tickets::singlePath($row->ordercode), Tickets::combinedPath($row->ordercode)] as $file)
            {
                if (file_exists($file))
                {
                    File::delete($file);
                }
            }

        }

        $query = $db->getQuery(true);

        $conditions = array(
            $db->quoteName('eventid') . ' IN ('.$cids.')'
        );

        $query->delete($db->quoteName('#__ticketstation_events'));
        $query->where($conditions);

        $db->setQuery($query);

        $result = $db->execute();

        if (!$result)
        {
            return false;
        }

        $query = $db->getQuery(true);

        $conditions = array(
            $db->quoteName('eventid') . ' IN ('.$cids.')'
        );

        $query->delete($db->quoteName('#__ticketstation_tickets'));
        $query->where($conditions);

        $db->setQuery($query);

        $result = $db->execute();

        if (!$result)
        {
            return false;
        }

        $query = $db->getQuery(true);

        $conditions = array(
            $db->quoteName('eventid') . ' IN ('.$cids.')'
        );

        $query->delete($db->quoteName('#__ticketstation_orders'));
        $query->where($conditions);

        $db->setQuery($query);

        $result = $db->execute();

        if (!$result)
        {
            return false;
        }

        $query = $db->getQuery(true);

        $query->select(array('ticketid AS id'));
        $query->from($db->quoteName('#__ticketstation_orders'));
        $query->where($db->quoteName('eventid') . ' IN ('.implode( ',', $cid ).')');
        $query->group('ticketid');

        $db->setQuery( $query );
        $pro_tables = $db->loadObjectList();

        foreach($pro_tables as $ticket)
        {
            $query = $db->getQuery(true);

            $conditions = array(
                $db->quoteName('ticketid') . ' = ' . $ticket->id
            );

            $query->delete($db->quoteName('#__ticketstation_seatplancoords'));
            $query->where($conditions);

            $db->setQuery($query);

            $result = $db->execute();

            if (!$result)
            {
                return false;
            }
        }

        return true;
    }

}