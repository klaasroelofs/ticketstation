<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Administrator\View\Venues;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Ticketstation\Component\Ticketstation\Administrator\Helper\AclGate;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Docs;
use Ticketstation\Component\Ticketstation\Administrator\Helper\ListControls;

/**
 * Ticketstation Venues Admin View
 */
class HtmlView extends BaseHtmlView
{

    /**
     * Display the Ticketstation Venues view
     *
     * @param string $tpl The name of the template file to parse; automatically searches through the template paths.
     * @return  void
     */

    function display($tpl = null)
    {
        if ($this->getLayout() == 'form') {
            $this->_displayForm($tpl);
            return;
        }

        if ($this->getLayout() == 'modal') {
            $this->_displayModal($tpl);
            return;
        }

        // Setup the toolbars.
        ToolBarHelper::title(Text::_('COM_TICKETSTATION_VIEW_VENUES_TITLE'), 'fa fa-hotel');
        if (AclGate::can('core.create')) {
            ToolBarHelper::addNew();
        }

        $toolbar = Toolbar::getInstance('toolbar');

        if (AclGate::can('core.delete')) {
            $toolbar->delete('venues.remove')
                ->message('JGLOBAL_CONFIRM_DELETE')
                ->listCheck(true);
        }

        ToolbarHelper::custom('','spacer');
        ToolbarHelper::custom('controlpanel', 'icon-home', '', 'COM_TICKETSTATION_VIEW_CPANEL_TITLE_SHORT', false);
        Docs::toolbarButton('records-venues');

        $items = $this->get('list');
        $pagination = $this->get('Pagination');

        $model = $this->getModel();

        $this->filters = [
            'search' => (string) $model->getState('filter.search'),
        ];

        $this->ordering  = (string) $model->getState('list.ordering');
        $this->direction = (string) $model->getState('list.direction');

        $this->lists = [
            'ordering' => ListControls::ordering([
                'venue' => 'COM_TICKETSTATION_VENUE_NAME',
                'city'  => 'COM_TICKETSTATION_CITY',
                'id'    => 'JGRID_HEADING_ID',
            ], $this->ordering, $this->direction),
            'limit'    => ListControls::limit((int) $model->getState('limit')),
        ];

        $this->items = $items;
        $this->pagination = $pagination;

        parent::display($tpl);
    }

    function _displayModal($tpl = null)
    {

        $items = $this->get('list');

        $this->items = $items;

        parent::display($tpl);
    }


    function _displayForm($tpl = null)
    {

        // Set up the toolbar
        ToolBarHelper::apply();
        ToolBarHelper::save();
        ToolBarHelper::cancel();
        Docs::toolbarButton('records-venues');

        $data = $this->get('data');
        $config = $this->get('config');

        $this->data = $data;
        $this->config = $config;

        ## Seat plan templates of this venue (made in the seat plan editor of its tickets).
        $this->seatplanTemplates = \Ticketstation\Component\Ticketstation\Administrator\Helper\SeatplanLayout::templates((int) ($data->id ?? 0));

        $text = empty($this->data->id) ? Text::_('COM_TICKETSTATION_ADD') : Text::_('COM_TICKETSTATION_EDIT');
        ToolBarHelper::title($text . ' ' . Text::_('COM_TICKETSTATION_VIEW_VENUE_TITLE'), 'fa fa-hotel');

        parent::display($tpl);
    }
}