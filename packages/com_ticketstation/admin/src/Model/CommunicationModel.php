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
use Joomla\Database\ParameterType;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Date;
use Ticketstation\Component\Ticketstation\Administrator\Helper\EventMail;
use Ticketstation\Component\Ticketstation\Administrator\Helper\WalletUpdate;
use Ticketstation\Component\Ticketstation\Administrator\Model\Mixin\ListState;

/**
 * The Communication overview: the events with, per event, how many buyers it has, what has been
 * sent to them and what is waiting for the wallets. Each row opens the Communication screen of
 * that event (the eventmail view), where messages are written and passes updated.
 *
 * @since 2.39.0
 */
class CommunicationModel extends ListModel
{
    use ListState;

    public const PERIOD_UPCOMING = 'upcoming';
    public const PERIOD_PAST     = 'past';
    public const PERIOD_ALL      = 'all';

    function __construct($config = [])
    {
        parent::__construct($config);

        $this->populateListState('communication', [
            'search' => ['searchbox', '', 'string'],
            'period' => ['filter_period', self::PERIOD_UPCOMING, 'cmd'],
        ]);

        if (!in_array($this->getState('filter.period'), [self::PERIOD_UPCOMING, self::PERIOD_PAST, self::PERIOD_ALL], true))
        {
            $this->setState('filter.period', self::PERIOD_UPCOMING);
        }
    }

    private function baseQuery()
    {
        $db     = Factory::getContainer()->get('DatabaseDriver');
        $query  = $db->getQuery(true)->from($db->quoteName('#__ticketstation_events', 'e'));
        $search = (string) $this->getState('filter.search');
        $period = $this->getState('filter.period');

        // Event dates are stored in site-local time; an event of today still counts as upcoming.
        $today = Date::localNow('Y-m-d 00:00:00');

        if ($period === self::PERIOD_UPCOMING)
        {
            $query->where($db->quoteName('e.eventdate') . ' >= :today')->bind(':today', $today);
        }
        elseif ($period === self::PERIOD_PAST)
        {
            $query->where($db->quoteName('e.eventdate') . ' < :today')->bind(':today', $today);
        }

        if ($search !== '')
        {
            $like = '%' . $search . '%';
            $query->where($db->quoteName('e.eventname') . ' LIKE :search')->bind(':search', $like, ParameterType::STRING);
        }

        return $query;
    }

    function getPagination()
    {
        if (empty($this->_pagination))
        {
            $this->_pagination = new Pagination($this->getTotal(), $this->getState('limitstart'), $this->getState('limit'));
        }

        return $this->_pagination;
    }

    function getTotal()
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $this->baseQuery()->select('COUNT(*)');
        $db->setQuery($query);

        return (int) $db->loadResult();
    }

    /**
     * The events of this page, each with buyers, summary (see EventMail::summary()), walletMessages,
     * lastWalletMessage and wallet (passes, pending, failed).
     *
     * @return  object[]
     */
    function getList()
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $this->baseQuery()
            ->select($db->quoteName(['e.eventid', 'e.eventname', 'e.eventdate', 'e.published']))
            // Upcoming: the next event first. Past and all: the most recent first.
            ->order($db->quoteName('e.eventdate') . ($this->getState('filter.period') === self::PERIOD_UPCOMING ? ' ASC' : ' DESC'))
            ->order($db->quoteName('e.eventid') . ' DESC');

        $db->setQuery($query, $this->getState('limitstart'), $this->getState('limit'));
        $items = $db->loadObjectList();

        $ids = array_map(static fn($item) => (int) $item->eventid, $items);

        $buyers    = EventMail::buyersOfEvents($ids);
        $summaries = EventMail::summaryOfEvents($ids);
        $wallets   = WalletUpdate::overviewOfEvents($ids);
        $messages  = [];

        if ($ids)
        {
            $db->setQuery('SELECT eventid, COUNT(*) AS total, MAX(created) AS last FROM ' . $db->quoteName('#__ticketstation_wallet_messages')
                . ' WHERE eventid IN (' . implode(',', $ids) . ') GROUP BY eventid');
            $messages = $db->loadObjectList('eventid');
        }

        foreach ($items as $item)
        {
            $id = (int) $item->eventid;

            $item->buyers            = $buyers[$id] ?? 0;
            $item->summary           = $summaries[$id];
            $item->walletMessages    = (int) ($messages[$id]->total ?? 0);
            $item->lastWalletMessage = $messages[$id]->last ?? null;
            $item->wallet            = $wallets[$id] ?? ['passes' => 0, 'pending' => 0, 'failed' => 0];
        }

        return $items;
    }

    /**
     * The search and period as the template shows them.
     *
     * @return  array{search: string, period: string}
     */
    function getFilters()
    {
        return ['search' => (string) $this->getState('filter.search'), 'period' => (string) $this->getState('filter.period')];
    }
}
