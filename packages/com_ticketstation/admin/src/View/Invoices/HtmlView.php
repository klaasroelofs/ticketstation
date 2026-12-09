<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Administrator\View\Invoices;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Docs;
use Ticketstation\Component\Ticketstation\Administrator\Helper\ListControls;

/**
 * Ticketstation Invoices Admin View
 */
class HtmlView extends BaseHtmlView
{
    /**
     * Display the Ticketstation invoices view
     *
     * @param string $tpl The name of the template file to parse; automatically searches through the template paths.
     * @return  void
     */
    function display($tpl = null)
    {
        ToolBarHelper::title(Text::_('COM_TICKETSTATION_INVOICES'), 'fa fa-file-invoice');

        ToolbarHelper::custom('controlpanel', 'icon-home', '', 'COM_TICKETSTATION_VIEW_CPANEL_TITLE_SHORT', false);
        Docs::toolbarButton('invoicing');

        $model = $this->getModel();

        $this->filters = [
            'search'   => (string) $model->getState('filter.search'),
            'sent'     => (string) $model->getState('filter.sent'),
            'datefrom' => (string) $model->getState('filter.datefrom'),
            'dateto'   => (string) $model->getState('filter.dateto'),
        ];

        $this->ordering  = (string) $model->getState('list.ordering');
        $this->direction = (string) $model->getState('list.direction');

        $this->lists = [
            'sent'     => ListControls::filter('filter_sent', 'COM_TICKETSTATION_INVOICES_FILTER_SENT', [
                1 => Text::_('COM_TICKETSTATION_INVOICES_FILTER_SENT_YES'),
                0 => Text::_('COM_TICKETSTATION_INVOICE_NOT_SENT'),
            ], $this->filters['sent']),
            'ordering' => ListControls::ordering([
                'invoicedate' => 'COM_TICKETSTATION_DATE',
                'number'      => 'COM_TICKETSTATION_INVOICE_ID',
                'amount'      => 'COM_TICKETSTATION_INVOICE_AMOUNT',
                'name'        => 'COM_TICKETSTATION_CLIENT',
            ], $this->ordering, $this->direction),
            'limit'    => ListControls::limit((int) $model->getState('limit')),
        ];

        $this->items      = $this->get('list');
        $this->config     = $this->get('config');
        $this->pagination = $this->get('Pagination');

        parent::display($tpl);
    }
}
