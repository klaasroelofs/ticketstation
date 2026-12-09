<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Administrator\View\Tickets;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Ticketstation\Component\Ticketstation\Administrator\Helper\AclGate;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Date;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Docs;
use Ticketstation\Component\Ticketstation\Administrator\Helper\ListControls;

/**
 * Ticketstation Tickets Admin View
 */
class HtmlView extends BaseHtmlView
{

    /**
     * Display the Ticketstation Tickets view
     *
     * @param string $tpl The name of the template file to parse; automatically searches through the template paths.
     * @return  void
     */

    function display($tpl = null)
    {
        // Setup the toolbar
        ToolBarHelper::title(Text::_('COM_TICKETSTATION_VIEW_TICKETS_TITLE'), 'fa fa-ticket-alt');
        if (AclGate::can('core.create')) {
            ToolBarHelper::addNew();
        }

        $toolbar = Toolbar::getInstance('toolbar');
        $dropdown = $toolbar->dropdownButton('status-group')
            ->text('JTOOLBAR_CHANGE_STATUS')
            ->toggleSplit(false)
            ->icon('icon-ellipsis-h')
            ->buttonClass('btn btn-action')
            ->listCheck(true);

        /** @var Toolbar $childBar */
        $childBar = $dropdown->getChildToolbar();

        if (AclGate::can('core.edit.state')) {
            $childBar->publish('tickets.publish')
                ->icon('fa fa-check-circle')
                ->text('JTOOLBAR_PUBLISH')
                ->listCheck(true);
        }

        if (AclGate::can('core.edit.state')) {
            $childBar->unpublish('tickets.unpublish')
                ->icon('fa fa-times-circle')
                ->text('JTOOLBAR_UNPUBLISH')
                ->listCheck(true);
        }

        if (AclGate::can('core.create')) {
            $childBar->standardButton('duplicate', 'COM_TICKETSTATION_COPY', 'tickets.duplicate')
                ->icon('fa fa-copy')
                ->listCheck(true);
        }

        if (AclGate::can('ticketstation.boxoffice')) {
            $childBar->delete('tickets.resetscanstate', 'COM_TICKETSTATION_TOOLBAR_RESET_SCANS')
                ->icon('fa fa-eye-slash')
                ->message('COM_TICKETSTATION_CONFIRM_RESET_SCANS')
                ->listCheck(true);
        }

        if (AclGate::can('core.delete')) {
            $childBar->delete('tickets.remove')
                ->message('JGLOBAL_CONFIRM_DELETE')
                ->listCheck(true);
        }

        ToolbarHelper::custom('seatplans', 'fa-solid fa-chair', '', 'COM_TICKETSTATION_SEATPLANS', false,false);
        ToolbarHelper::custom('events', 'fa fa-calendar-alt', '', 'COM_TICKETSTATION_EVENTS', false);

        ToolbarHelper::custom('','spacer');
        ToolbarHelper::custom('controlpanel', 'icon-home', '', 'COM_TICKETSTATION_VIEW_CPANEL_TITLE_SHORT', false);
        Docs::toolbarButton('events');

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $model = $this->getModel();

        $this->filters = [
            'search' => (string) $model->getState('filter.search'),
            'event'  => (int) $model->getState('filter.event'),
            'state'  => (string) $model->getState('filter.state'),
            'venue'  => (int) $model->getState('filter.venue'),
        ];

        $this->ordering  = (string) $model->getState('list.ordering');
        $this->direction = (string) $model->getState('list.direction');

        // The events, the most recent first, with their date so events with the same name (a
        // series) can be told apart.
        $config = $model->getConfig();

        $db->setQuery($db->getQuery(true)
            ->select($db->quoteName(['eventid', 'eventname', 'eventdate']))
            ->from($db->quoteName('#__ticketstation_events'))
            ->order($db->quoteName('eventdate') . ' DESC'));

        $events = [];

        foreach ($db->loadObjectList() as $event)
        {
            $events[$event->eventid] = $event->eventname . ' (' . Date::display($event->eventdate, $config->dateformat) . ')';
        }

        $db->setQuery($db->getQuery(true)
            ->select($db->quoteName(['id', 'venue']))
            ->from($db->quoteName('#__ticketstation_venues'))
            ->order($db->quoteName('venue') . ' ASC'));

        $venues = array_column($db->loadObjectList(), 'venue', 'id');

        $lists = [
            'state'    => ListControls::filter('filter_state', 'COM_TICKETSTATION_SELECTLIST_PUBLISHING_STATE', [
                1 => Text::_('COM_TICKETSTATION_PUBLISHED'),
                0 => Text::_('COM_TICKETSTATION_UNPUBLSIHED'),
            ], $this->filters['state']),
            'event'    => ListControls::filter('filter_event', 'COM_TICKETSTATION_SELECTLIST_EVENT', $events, $this->filters['event']),
            'venue'    => ListControls::filter('filter_venue', 'COM_TICKETSTATION_SELECTLIST_VENUE', $venues, $this->filters['venue']),
            'ordering' => ListControls::ordering([
                'startdate'   => 'COM_TICKETSTATION_DATE',
                'ticketname'  => 'COM_TICKETSTATION_TICKETNAME',
                'eventname'   => 'COM_TICKETSTATION_EVENTNAME',
                'venue'       => 'COM_TICKETSTATION_VENUE',
                'ticketprice' => 'COM_TICKETSTATION_PRICE',
            ], $this->ordering, $this->direction),
            'limit'    => ListControls::limit((int) $model->getState('limit')),
        ];

        $items     = $model->getList();
        $sold       = $model->getSold();
        $config     = $model->getConfig();
        $pagination = $model->getPagination();
        $childs     = $model->getChilds();

        $this->lists = $lists;
        $this->items = $items;
        $this->sold = $sold;
        $this->config = $config;
        $this->pagination = $pagination;
        $this->childs = $childs;

        parent::display($tpl);

    }
}
