<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Administrator\View\Transactions;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Docs;
use Ticketstation\Component\Ticketstation\Administrator\Helper\ListControls;
use Ticketstation\Component\Ticketstation\Administrator\Payment\ProviderRegistry;

/**
 * Ticketstation Transactions View: the payments overview. A payment opens in its order.
 */
class HtmlView extends BaseHtmlView
{

    /**
     * Display the Ticketstation transactions view
     *
     * @param string $tpl The name of the template file to parse; automatically searches through the template paths.
     * @return  void
     */

    function display($tpl = null)
    {
        // Set up the toolbar
        ToolbarHelper::title(Text::_('COM_TICKETSTATION_VIEW_TRANSACTIONS_TITLE'), 'fa fa-credit-card');
        ToolbarHelper::custom('controlpanel', 'icon-home', '', 'COM_TICKETSTATION_VIEW_CPANEL_TITLE_SHORT', false);
        Docs::toolbarButton('records-transactions');

        $model = $this->getModel();

        $this->filters = [
            'search'   => (string) $model->getState('filter.search'),
            'provider' => (string) $model->getState('filter.provider'),
            'type'     => (string) $model->getState('filter.type'),
            'datefrom' => (string) $model->getState('filter.datefrom'),
            'dateto'   => (string) $model->getState('filter.dateto'),
        ];

        $this->ordering  = (string) $model->getState('list.ordering');
        $this->direction = (string) $model->getState('list.direction');

        // The providers and methods that occur; a method that several providers offer is one choice.
        $providers = [];
        $methods   = [];

        foreach ($model->getMethodOptions() as $option)
        {
            $provider = (string) $option->provider;
            $type     = (string) $option->type;

            // An empty provider or method (old payments) can't be chosen: the empty value means "all".
            if ($provider !== '')
            {
                $providers[$provider] = ProviderRegistry::providerLabel($provider);
            }

            if ($type !== '')
            {
                $methods[$type] = ProviderRegistry::methodLabel(strtolower($type), $provider);
            }
        }

        asort($methods);

        $this->lists = [
            'provider' => ListControls::filter('filter_provider', 'COM_TICKETSTATION_SELECTLIST_PAYMENT_PROVIDER', $providers, $this->filters['provider']),
            'type'     => ListControls::filter('filter_type', 'COM_TICKETSTATION_SELECTLIST_PAYMENT_TYPE', $methods, $this->filters['type']),
            'ordering' => ListControls::ordering([
                'date'   => 'COM_TICKETSTATION_DATE',
                'amount' => 'COM_TICKETSTATION_TRANSACTION_AMOUNT',
                'name'   => 'COM_TICKETSTATION_CLIENT',
            ], $this->ordering, $this->direction),
            'limit'    => ListControls::limit((int) $model->getState('limit')),
        ];

        $items		= $this->get('list');
        $pagination	= $this->get('pagination');
        $data		= $this->get('config');

        $this->items = $items;
        $this->pagination = $pagination;
        $this->data = $data;

        parent::display($tpl);
    }

}
