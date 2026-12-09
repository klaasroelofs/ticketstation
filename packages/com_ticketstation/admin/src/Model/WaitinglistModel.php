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
use Joomla\Utilities\ArrayHelper;
use Ticketstation\Component\Ticketstation\Administrator\Helper\WaitingList;
use Ticketstation\Component\Ticketstation\Administrator\Helper\TestData;

/**
 * Ticketstation Waitinglist Model
 * @since 2.0.10
 */
class WaitinglistModel extends BaseDatabaseModel
{
    use ListState;

    function __construct()
    {
        parent::__construct();

        $this->populateListState('waitinglist', [
            'search'    => ['searchbox', '', 'string'],
            'event'     => ['filter_event', 0, 'int'],
            'ticket'    => ['filter_ticket', 0, 'int'],
            'confirmed' => ['filter_confirmed', '', 'string'],
        ], [
            'date_added' => 'w.date_added, w.id',
            'eventname'  => 'e.eventname',
            'name'       => 'c.name',
            'default'    => 'date_added ASC',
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
     * Base query shared by getList()/getTotal(): every unconfirmed or confirmed-but-not-yet
     * promoted entry, with event/ticket names and client details (client is only known once
     * the customer has bound their details at checkout - see CheckoutModel::itemsupdate()).
     * Already-promoted (processed = 1) entries are no longer "waiting", they're real orders
     * in the Box Office, so they're excluded here. The search and filters narrow it down.
     */
    private function getBaseQuery($db)
    {
        $query = $db->getQuery(true)
            ->from($db->quoteName('#__ticketstation_waitinglist', 'w'))
            ->where(TestData::condition('w.test'))
            ->join('LEFT', $db->quoteName('#__ticketstation_events', 'e') . ' ON ' . $db->quoteName('e.eventid') . ' = ' . $db->quoteName('w.eventid'))
            ->join('LEFT', $db->quoteName('#__ticketstation_tickets', 't') . ' ON ' . $db->quoteName('t.ticketid') . ' = ' . $db->quoteName('w.ticketid'))
            ->join('LEFT', $db->quoteName('#__ticketstation_clients', 'c') . ' ON ' . $db->quoteName('c.clientid') . ' = ' . $db->quoteName('w.userid'))
            ->where($db->quoteName('w.processed') . ' = 0');

        $search    = (string) $this->getState('filter.search');
        $event     = (int) $this->getState('filter.event');
        $ticket    = (int) $this->getState('filter.ticket');
        $confirmed = (string) $this->getState('filter.confirmed');

        if ($search !== '')
        {
            $like = '%' . $search . '%';
            $query->where('(' . $db->quoteName('c.name') . ' LIKE :name OR ' . $db->quoteName('c.emailaddress') . ' LIKE :email OR '
                    . $db->quoteName('w.ordercode') . ' LIKE :order)')
                ->bind(':name', $like)
                ->bind(':email', $like)
                ->bind(':order', $like);
        }

        if ($event > 0)
        {
            $query->where($db->quoteName('w.eventid') . ' = ' . $event);
        }

        if ($ticket > 0)
        {
            $query->where($db->quoteName('w.ticketid') . ' = ' . $ticket);
        }

        if ($confirmed === '0' || $confirmed === '1')
        {
            $query->where($db->quoteName('w.confirmed') . ' = ' . (int) $confirmed);
        }

        return $query;
    }

    /**
     * The events and tickets that have people waiting, for the filters: eventid, eventname,
     * eventdate, ticketid, ticketname.
     *
     * @return  object[]
     */
    public function getFilterOptions()
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery($db->getQuery(true)
            ->select('DISTINCT ' . implode(', ', $db->quoteName(['w.eventid', 'e.eventname', 'e.eventdate', 'w.ticketid', 't.ticketname'])))
            ->from($db->quoteName('#__ticketstation_waitinglist', 'w'))
            ->join('LEFT', $db->quoteName('#__ticketstation_events', 'e') . ' ON ' . $db->quoteName('e.eventid') . ' = ' . $db->quoteName('w.eventid'))
            ->join('LEFT', $db->quoteName('#__ticketstation_tickets', 't') . ' ON ' . $db->quoteName('t.ticketid') . ' = ' . $db->quoteName('w.ticketid'))
            ->where(TestData::condition('w.test'))
            ->where($db->quoteName('w.processed') . ' = 0')
            ->order([$db->quoteName('e.eventdate') . ' DESC', $db->quoteName('t.ticketname')]));

        return $db->loadObjectList();
    }

    function getTotal()
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery($this->getBaseQuery($db)->select('COUNT(*)'));

        $this->_total = (int) $db->loadResult();

        return $this->_total;
    }

    function getList()
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        // The queue order by default: who signed up first, first.
        $query = $this->getBaseQuery($db)
            ->select(['w.*', 'e.eventname', 't.ticketname', 'c.name AS client_name', 'c.emailaddress AS client_email'])
            ->order($this->getSortClause())
            ->order($db->quoteName('w.id') . ' ASC');

        $db->setQuery($query, $this->getState('limitstart'), $this->getState('limit'));

        return $db->loadObjectList();
    }

    function getConfig()
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__ticketstation_config'))
            ->where($db->quoteName('configid') . ' = ' . $db->quote(1));

        $db->setQuery($query);

        return $db->loadObject();
    }

    /**
     * Confirms every waiting-list entry sharing an ordercode with one of the selected rows -
     * a signup is usually several rows (one per ticket unit), and confirming "half" of a
     * customer's own request wouldn't make sense. Delegates to the same WaitingList::confirm()
     * the customer's own email link uses, so behaviour stays identical either way.
     */
    function confirm($cid)
    {
        if ( ! count($cid))
        {
            return false;
        }

        ArrayHelper::toInteger($cid);
        $cids = implode(',', $cid);

        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true)
            ->select('DISTINCT ' . $db->quoteName('ordercode'))
            ->from($db->quoteName('#__ticketstation_waitinglist'))
            ->where($db->quoteName('id') . ' IN (' . $cids . ')');

        $db->setQuery($query);
        $ordercodes = $db->loadColumn();

        $waitinglist = new WaitingList();

        foreach ($ordercodes as $ordercode)
        {
            if ( ! $waitinglist->confirm($ordercode))
            {
                return false;
            }
        }

        return true;
    }

    function remove($cid)
    {
        if ( ! count($cid))
        {
            return false;
        }

        ArrayHelper::toInteger($cid);
        $cids = implode(',', $cid);

        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true);
        $query->delete($db->quoteName('#__ticketstation_waitinglist'));
        $query->where($db->quoteName('id') . ' IN (' . $cids . ')');

        $db->setQuery($query);

        return (bool) $db->execute();
    }
}
