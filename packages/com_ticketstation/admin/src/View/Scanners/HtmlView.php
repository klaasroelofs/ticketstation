<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Administrator\View\Scanners;

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Uri\Uri;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Docs;
use Ticketstation\Component\Ticketstation\Administrator\Helper\ListControls;
use Ticketstation\Component\Ticketstation\Administrator\Helper\YesNoSwitch;

/**
 * Ticketstation Scanners Admin View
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


        // Setup the toolbars.
        ToolBarHelper::title(Text::_('COM_TICKETSTATION_VIEW_SCANNERS_TITLE'), 'fa fa-qrcode');
        ToolBarHelper::addNew();
        ToolBarHelper::deleteList();
        ToolbarHelper::custom('','spacer');
        ToolbarHelper::custom('controlpanel', 'icon-home', '', 'COM_TICKETSTATION_VIEW_CPANEL_TITLE_SHORT', false);

        // The scanning page itself is on the website, the same link as in the Quick links module
        Toolbar::getInstance('toolbar')
            ->linkButton('scanpage', 'COM_TICKETSTATION_SCANNING_SCANPAGE')
            ->url(Uri::root() . 'index.php?option=com_ticketstation&view=ticketscanning')
            ->icon('fa fa-qrcode')
            ->target('blank');

        Docs::toolbarButton('scanning');

        $items = $this->get('list');
        $pagination = $this->get('pagination');

        $model = $this->getModel();

        $this->filters   = ['search' => (string) $model->getState('filter.search')];
        $this->ordering  = (string) $model->getState('list.ordering');
        $this->direction = (string) $model->getState('list.direction');

        $this->listControls = [
            'ordering' => ListControls::ordering([
                'name' => 'COM_TICKETSTATION_SCANNING_USER',
                'id'   => 'JGRID_HEADING_ID',
            ], $this->ordering, $this->direction),
            'limit'    => ListControls::limit((int) $model->getState('limit')),
        ];

        $this->items = $items;
        $this->pagination = $pagination;

        parent::display($tpl);
    }

    function _displayForm($tpl = null)
    {

        // Set up the toolbar
        ToolBarHelper::apply();
        ToolBarHelper::save();
        ToolBarHelper::cancel();
        Docs::toolbarButton('scanning');

        $data	    = $this->get('data');
        $config	    = $this->get('config');
        $events		= $this->get('events');
        $tickets	= $this->get('tickets');

        // A scanner needs a user: the browser scanner logs in with it and every approved ticket records it.
        // The empty placeholder value lets the form validator refuse saving without a choice.
        $users[]	     = HTMLHelper::_('select.option',  '', Text::_( 'COM_TICKETSTATION_SCANNING_SELECT_USER' ), 'id', 'name' );
        $users	         = array_merge( $users, $this->get('users'));
        $lists['users'] = HTMLHelper::_('select.genericlist',  $users, 'userid', 'class="form-select required" required','id',
            'name', !empty($data->userid) ? $data->userid : '' );

        $lists['totals_visible'] = YesNoSwitch::render('totals_visible', 'totals_visible', Text::_('COM_TICKETSTATION_SCANNING_TOTALS_VISIBLE'),
            $data->totals_visible ?? 0);

        $lists['manual_entry'] = YesNoSwitch::render('manual_entry', 'manual_entry', Text::_('COM_TICKETSTATION_SCANNING_MANUAL_ENTRY'),
            $data->manual_entry ?? 0);

        // The ids stored as JSON, as a clean list of integers (empty for a new scanner)
        $assigned_events  = array_map('intval', (array) json_decode($data->events ?? '[]'));
        $assigned_tickets = array_map('intval', (array) json_decode($data->tickets ?? '[]'));

        // Prepare API key display - it's a read-only field shown to help configure scanner apps
        $apikey = isset($data->apikey) ? $data->apikey : '';

        $this->config           = $config;
        $this->data             = $data;
        $this->events           = $events;
        $this->tickets          = $tickets;
        $this->assigned_events  = $assigned_events;
        $this->assigned_tickets = $assigned_tickets;
        $this->lists            = $lists;
        $this->apikey           = $apikey;

        $text = empty($this->data->id) ? Text::_('COM_TICKETSTATION_ADD') : Text::_('COM_TICKETSTATION_EDIT');
        ToolBarHelper::title($text . ' ' . Text::_('COM_TICKETSTATION_VIEW_SCANNER_TITLE'), 'fa fa-qrcode');

        parent::display($tpl);
    }
}