<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Site\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Ticketstation\Component\Ticketstation\Administrator\Helper\EarlyAccess;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Config;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Refund;
use Ticketstation\Component\Ticketstation\Administrator\Helper\TestData;

/**
 * Ticketstation Seatedevent Model
 * @since 0.2.10
 */
class EventModel extends BaseDatabaseModel
{

    function __construct()
    {
        parent::__construct();

        $jinput   = Factory::getApplication()->getInput();
        $this->id = $jinput->get('id', '0', 'int');
    }

    /**
     * Getting all the events and their tickets based on the given event.
     *
     * @return mixed
     *
     * @since 1.0.0
     */
    function getItems()
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true)
            ->select(['a.*', 'b.eventname', 'b.eventdescription', 'b.eventdate', 'b.closingdate', 'v.*', 'v.id AS vid'])
            // A ticket the visitor's early access code opens up counts as published here.
            ->select(self::publishedColumns('a', 'b'))
            ->from($db->quoteName('#__ticketstation_tickets', 'a'))
            ->join('LEFT', $db->quoteName('#__ticketstation_events', 'b') . ' ON ' . $db->quoteName('a.eventid') . ' = ' . $db->quoteName('b.eventid'))
            ->join('LEFT', $db->quoteName('#__ticketstation_venues', 'v') . ' ON ' . $db->quoteName('a.venue') . ' = ' . $db->quoteName('v.id'))
            ->where('((a.published = 1 AND b.published = 1) OR ' . EarlyAccess::sql('a.ticketid') . ')')
            ->where($db->quoteName('a.ticketid') . " = " . (int) $this->id);

        $db->setQuery($query);

        return $db->loadObject();
    }

    /**
     * Getting all child tickets for a specific event.
     *
     * @return mixed
     *
     * @since 1.0.0
     */
    function getChilds()
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true)
            ->select(['a.*'])
            ->select(self::publishedColumns('a', 'b'))
            ->from($db->quoteName('#__ticketstation_tickets', 'a'))
            ->join('LEFT', $db->quoteName('#__ticketstation_events', 'b') . ' ON ' . $db->quoteName('a.eventid') . ' = ' . $db->quoteName('b.eventid'))
            ->where($db->quoteName('a.parent') . " = " . (int) $this->id)
            ->where('((a.published = 1 AND b.published = 1) OR ' . EarlyAccess::sql('a.ticketid') . ')')
            ->order('a.ticketcode ASC');

        $db->setQuery($query);

        return $db->loadObjectList();
    }

    /**
     * Returning the configuration
     *
     * @return mixed
     *
     * @since 1.0.0
     */
    function getConfig()
    {
        return (new Config)->get();
    }

    function getSoldtickets()
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $config = $this->getConfig();

        $query = $db->getQuery(true);

        $query->select('COUNT(orderid) AS total_tickets_sold');
        $query->from($db->quoteName('#__ticketstation_orders'));
        $query->where(TestData::condition('test'));
        $query->where($db->quoteName('ticketid') . " = " . (int) $this->id);
        $query->where(Refund::heldSql());

        $db->setQuery($query);
        $data = $db->loadResult();

        return $data;
    }

    /**
     * ticketpublished and eventpublished (1 also for a ticket the visitor's early access code
     * opens up, with its event) and early_access (1 when that is the only reason it can be
     * bought), for the ticket alias $t and event alias $e.
     *
     * @return  string[]
     */
    public static function publishedColumns(string $t, string $e): array
    {
        $open = EarlyAccess::sql($t . '.ticketid');

        return [
            'CASE WHEN ' . $open . ' THEN 1 ELSE ' . $t . '.published END AS ticketpublished',
            'CASE WHEN ' . $open . ' THEN 1 ELSE ' . $e . '.published END AS eventpublished',
            'CASE WHEN ' . $open . ' AND NOT (' . $t . '.published = 1 AND ' . $e . '.published = 1) THEN 1 ELSE 0 END AS early_access',
        ];
    }
}
