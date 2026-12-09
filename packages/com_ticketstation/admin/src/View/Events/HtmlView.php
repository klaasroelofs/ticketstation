<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Administrator\View\Events;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Ticketstation\Component\Ticketstation\Administrator\Helper\AclGate;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Docs;
use Ticketstation\Component\Ticketstation\Administrator\Helper\ListControls;

/**
 * Ticketstation Events Admin View
 */
class HtmlView extends BaseHtmlView
{

    /**
     * Display the Ticketstation Events view
     *
     * @param string $tpl The name of the template file to parse; automatically searches through the template paths.
     * @return  void
     */

    function display($tpl = null)
    {
        // Setup the toolbars.
        ToolBarHelper::title(Text::_('COM_TICKETSTATION_VIEW_EVENTS_TITLE'), 'fa fa-calendar-alt');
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
            $childBar->publish('events.publish')
                ->icon('fa fa-check-circle')
                ->text('JTOOLBAR_PUBLISH')
                ->listCheck(true);
        }

        if (AclGate::can('core.edit.state')) {
            $childBar->unpublish('events.unpublish')
                ->icon('fa fa-times-circle')
                ->text('JTOOLBAR_UNPUBLISH')
                ->listCheck(true);
        }

        if (AclGate::can('core.create')) {
            $childBar->standardButton('duplicate', 'COM_TICKETSTATION_COPY', 'events.duplicate')
                ->icon('fa fa-copy')
                ->listCheck(true);
        }

        if (AclGate::can('core.delete')) {
            $childBar->delete('events.remove')
                ->message('JGLOBAL_CONFIRM_DELETE')
                ->listCheck(true);
        }

        if (AclGate::can('core.edit')) {
            ToolbarHelper::custom('events.mailbuyers', 'fa fa-bullhorn', '', 'COM_TICKETSTATION_EVENTMAIL_BUTTON', true);
        }

        ToolbarHelper::custom('tickets', 'fa fa-ticket-alt', '', 'COM_TICKETSTATION_TICKETS', false);

        ToolbarHelper::custom('','spacer');
        ToolbarHelper::custom('controlpanel', 'icon-home', '', 'COM_TICKETSTATION_VIEW_CPANEL_TITLE_SHORT', false);
        Docs::toolbarButton('events');

        $items      = $this->get('list');
        $config     = $this->get('config');
        $sold       = $this->get('sold');
        $added      = $this->get('added');
        $pending    = $this->get('pending');
        $unfinished = $this->get('unfinished');
        $pagination = $this->get('pagination');

        $model = $this->getModel();

        $this->filters = [
            'search' => (string) $model->getState('filter.search'),
            'state'  => (string) $model->getState('filter.state'),
            'period' => (string) $model->getState('filter.period'),
        ];

        $this->ordering  = (string) $model->getState('list.ordering');
        $this->direction = (string) $model->getState('list.direction');

        $this->lists = [
            'state'    => ListControls::filter('filter_state', 'COM_TICKETSTATION_SELECTLIST_PUBLISHING_STATE', [
                1 => Text::_('COM_TICKETSTATION_PUBLISHED'),
                0 => Text::_('COM_TICKETSTATION_UNPUBLSIHED'),
            ], $this->filters['state']),
            'period'   => ListControls::filter('filter_period', 'COM_TICKETSTATION_SELECTLIST_PERIOD', [
                'upcoming' => Text::_('COM_TICKETSTATION_COMMUNICATION_PERIOD_UPCOMING'),
                'past'     => Text::_('COM_TICKETSTATION_COMMUNICATION_PERIOD_PAST'),
            ], $this->filters['period']),
            'ordering' => ListControls::ordering([
                'eventdate' => 'COM_TICKETSTATION_EVENTDATE',
                'eventname' => 'COM_TICKETSTATION_EVENTNAME',
                'eventid'   => 'JGRID_HEADING_ID',
            ], $this->ordering, $this->direction),
            'limit'    => ListControls::limit((int) $model->getState('limit')),
        ];

        $this->items = $items;
        $this->config = $config;
        $this->sold = $sold;
        $this->added = $added;
        $this->pending = $pending;
        $this->unfinished = $unfinished;
        $this->pagination = $pagination;

        parent::display($tpl);

    }
}
