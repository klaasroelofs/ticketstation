<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Administrator\View\Waitinglist;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Date;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Docs;
use Ticketstation\Component\Ticketstation\Administrator\Helper\ListControls;

/**
 * Ticketstation Waitinglist Admin View
 */
class HtmlView extends BaseHtmlView
{
    /**
     * Display the Ticketstation waitinglist view
     *
     * @param string $tpl The name of the template file to parse; automatically searches through the template paths.
     * @return  void
     */
    function display($tpl = null)
    {
        // Setup the toolbars.
        ToolBarHelper::title(Text::_('COM_TICKETSTATION_WAITINGLIST'), 'fa fa-hourglass-half');

        $toolbar = Toolbar::getInstance('toolbar');

        $toolbar->standardButton('confirm', 'COM_TICKETSTATION_TOOLBAR_CONFIRM_WAITINGLIST', 'waitinglist.confirm')
            ->icon('fa fa-check')
            ->listCheck(true);

        $toolbar->delete('waitinglist.remove')
            ->message('JGLOBAL_CONFIRM_DELETE')
            ->listCheck(true);

        ToolbarHelper::custom('', 'spacer');
        ToolbarHelper::custom('controlpanel', 'icon-home', '', 'COM_TICKETSTATION_VIEW_CPANEL_TITLE_SHORT', false);
        Docs::toolbarButton('waitinglist');

        $model = $this->getModel();

        $this->filters = [
            'search'    => (string) $model->getState('filter.search'),
            'event'     => (int) $model->getState('filter.event'),
            'ticket'    => (int) $model->getState('filter.ticket'),
            'confirmed' => (string) $model->getState('filter.confirmed'),
        ];

        $this->ordering  = (string) $model->getState('list.ordering');
        $this->direction = (string) $model->getState('list.direction');

        $this->config = $this->get('config');

        // Only the events and tickets people are waiting for. With an event chosen only its
        // tickets are offered; without, the event comes first, as ticket names repeat.
        $events  = [];
        $tickets = [];

        foreach ($model->getFilterOptions() as $option)
        {
            $events[$option->eventid] = $option->eventname . ($option->eventdate ? ' (' . Date::display($option->eventdate, $this->config->dateformat) . ')' : '');

            if (!$this->filters['event'] || (int) $option->eventid === $this->filters['event'])
            {
                $tickets[$option->ticketid] = $this->filters['event'] ? $option->ticketname : $option->eventname . ': ' . $option->ticketname;
            }
        }

        $this->lists = [
            'event'     => ListControls::filter('filter_event', 'COM_TICKETSTATION_SELECTLIST_EVENT', $events, $this->filters['event']),
            'ticket'    => ListControls::filter('filter_ticket', 'COM_TICKETSTATION_SELECTLIST_TICKET', $tickets, $this->filters['ticket']),
            'confirmed' => ListControls::filter('filter_confirmed', 'COM_TICKETSTATION_BOXOFFICE_FILTER_CONFIRMED', [
                1 => Text::_('COM_TICKETSTATION_BOXOFFICE_FILTER_CONFIRMED_YES'),
                0 => Text::_('COM_TICKETSTATION_BOXOFFICE_FILTER_CONFIRMED_NO'),
            ], $this->filters['confirmed']),
            'ordering'  => ListControls::ordering([
                'date_added' => 'COM_TICKETSTATION_COUPON_ADDED',
                'eventname'  => 'COM_TICKETSTATION_EVENT',
                'name'       => 'COM_TICKETSTATION_CLIENT',
            ], $this->ordering, $this->direction),
            'limit'     => ListControls::limit((int) $model->getState('limit')),
        ];

        $this->items      = $this->get('list');
        $this->pagination = $this->get('Pagination');

        parent::display($tpl);
    }
}
