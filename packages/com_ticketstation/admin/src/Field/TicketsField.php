<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Administrator\Field;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\GroupedlistField;
use Joomla\CMS\HTML\HTMLHelper;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Date;

/**
 * The tickets of all events, grouped per event (latest event first), each ticket followed by its
 * categories (child tickets) as "Ticket - Category". Used to limit a coupon to certain tickets: a
 * ticket brings all its categories (see Coupon::expandTickets()), a category on its own counts
 * for that category only. A category that is switched off is left out, unless the coupon is
 * already limited to it, so editing the coupon doesn't drop it unseen.
 */
class TicketsField extends GroupedlistField
{
    protected $type = 'Tickets';

    protected function getGroups()
    {
        $groups = parent::getGroups();
        $db     = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true)
            ->select(['t.ticketid', 't.parent', 't.ticketname', 't.active', 'e.eventid', 'e.eventname', 'e.eventdate'])
            ->from($db->quoteName('#__ticketstation_tickets', 't'))
            ->join('INNER', $db->quoteName('#__ticketstation_events', 'e') . ' ON ' . $db->quoteName('e.eventid') . ' = ' . $db->quoteName('t.eventid'))
            ->order([$db->quoteName('e.eventdate') . ' DESC', $db->quoteName('e.eventid') . ' DESC', $db->quoteName('t.ticketid') . ' ASC']);

        $db->setQuery($query);
        $tickets = $db->loadObjectList();

        // The categories that are switched on, and those this coupon is already limited to, under
        // their ticket.
        $selected = is_array($this->value) ? $this->value : explode(',', (string) $this->value);
        $selected = array_map('intval', $selected);
        $children = [];

        foreach ($tickets as $ticket)
        {
            if ((int) $ticket->parent > 0 && ((int) $ticket->active === 1 || in_array((int) $ticket->ticketid, $selected, true)))
            {
                $children[(int) $ticket->parent][] = $ticket;
            }
        }

        foreach ($tickets as $ticket)
        {
            if ((int) $ticket->parent > 0)
            {
                continue;
            }

            $label = $ticket->eventname . ' (' . Date::display($ticket->eventdate, 'd-m-Y') . ')';

            $groups[$label][] = HTMLHelper::_('select.option', (string) $ticket->ticketid, $ticket->ticketname);

            foreach ($children[(int) $ticket->ticketid] ?? [] as $child)
            {
                $groups[$label][] = HTMLHelper::_('select.option', (string) $child->ticketid, $ticket->ticketname . ' - ' . $child->ticketname);
            }
        }

        return $groups;
    }
}
