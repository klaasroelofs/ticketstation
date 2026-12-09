<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Administrator\View\Clients;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormFactoryInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Ticketstation\Component\Ticketstation\Administrator\Helper\AclGate;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Docs;
use Ticketstation\Component\Ticketstation\Administrator\Helper\ListControls;

/**
 * Ticketstation Clients Admin View
 */
class HtmlView extends BaseHtmlView
{

    /**
     * Display the Ticketstation clients view
     *
     * @param string $tpl The name of the template file to parse; automatically searches through the template paths.
     * @return  void
     */

    function display($tpl = null)
    {

        if($this->getLayout() == 'form') {
            $this->_displayForm($tpl);
            return;
        }

        // Set up the toolbar
        ToolbarHelper::title(Text::_('COM_TICKETSTATION_VIEW_CUSTOMER_TITLE'), 'icon-users');

        $toolbar = Toolbar::getInstance('toolbar');
        $dropdown = $toolbar->dropdownButton('status-group')
            ->text('JTOOLBAR_CHANGE_STATUS')
            ->toggleSplit(false)
            ->icon('icon-ellipsis-h')
            ->buttonClass('btn btn-action')
            ->listCheck(true);

        /** @var Toolbar $childBar */
        $childBar = $dropdown->getChildToolbar();

        $childBar->publish('clients.publish')
            ->icon('fa fa-check-circle')
            ->text('JTOOLBAR_PUBLISH')
            ->listCheck(true);

        $childBar->unpublish('clients.unpublish')
            ->icon('fa fa-times-circle')
            ->text('JTOOLBAR_UNPUBLISH')
            ->listCheck(true);

        if (AclGate::can('ticketstation.order.delete')) {
            $childBar->delete('clients.remove')
                ->message('JGLOBAL_CONFIRM_DELETE')
                ->listCheck(true);
        }

        ToolbarHelper::custom('','spacer');
        ToolbarHelper::custom('controlpanel', 'icon-home', '', 'COM_TICKETSTATION_VIEW_CPANEL_TITLE_SHORT', false);
        Docs::toolbarButton('records-customers');

        ## Getting the items into a variable
        $items	= $this->get('list');
        $pagination = $this->get( 'Pagination' );

        $model = $this->getModel();

        $this->filters = [
            'search' => (string) $model->getState('filter.search'),
            'state'  => (string) $model->getState('filter.state'),
        ];

        $this->ordering  = (string) $model->getState('list.ordering');
        $this->direction = (string) $model->getState('list.direction');

        $this->lists = [
            'state'    => ListControls::filter('filter_state', 'COM_TICKETSTATION_SELECTLIST_PUBLISHING_STATE', [
                1 => Text::_('COM_TICKETSTATION_PUBLISHED'),
                0 => Text::_('COM_TICKETSTATION_UNPUBLSIHED'),
            ], $this->filters['state']),
            'ordering' => ListControls::ordering([
                'clientid'     => 'COM_TICKETSTATION_CLIENTID',
                'name'         => 'COM_TICKETSTATION_CUSTOMER_NAME',
                'emailaddress' => 'COM_TICKETSTATION_EMAILADDRESS',
            ], $this->ordering, $this->direction),
            'limit'    => ListControls::limit((int) $model->getState('limit')),
        ];

        $this->pagination = $pagination;
        $this->items = $items;

        parent::display($tpl);
    }

    function _displayForm($tpl = null)
    {
        // Set up the toolbar
        ToolbarHelper::title(Text::_('COM_TICKETSTATION_VIEW_CUSTOMER_DETAILS'), 'icon-user');

        ToolbarHelper::apply();
        ToolbarHelper::save();
        ToolBarHelper::cancel();
        Docs::toolbarButton('records-customers');

        ## Getting the items into a variable
        $data	= $this->get('data');
        $items	= $this->get('orderlist');
        $config	= $this->get('config');

        // The standard Joomla form escapes the stored values. No control, so the fields post
        // under their own names, as ClientsModel::store() expects.
        $form = Factory::getContainer()->get(FormFactoryInterface::class)->createForm('com_ticketstation.client');
        $form->loadFile(JPATH_ADMINISTRATOR . '/components/com_ticketstation/forms/client.xml');
        $form->bind($data ?: []);

        $this->data = $data;
        $this->form = $form;
        $this->items = $items;
        $this->config = $config;

        parent::display($tpl);
    }

}