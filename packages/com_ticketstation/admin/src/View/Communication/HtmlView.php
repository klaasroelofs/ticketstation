<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Administrator\View\Communication;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Config;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Docs;
use Ticketstation\Component\Ticketstation\Administrator\Helper\WalletUpdate;

/**
 * The Communication overview: one row per event with its buyers, what has been sent and what is
 * waiting for the wallets, each opening the Communication screen of that event.
 *
 * @since 2.39.0
 */
class HtmlView extends BaseHtmlView
{
    public $items      = [];
    public $pagination;
    public $filters    = [];
    public $config;

    /** Live updates are on for at least one wallet. */
    public $walletOn = false;

    function display($tpl = null)
    {
        ToolbarHelper::title(Text::_('COM_TICKETSTATION_COMMUNICATION'), 'fa fa-bullhorn');
        ToolbarHelper::custom('controlpanel', 'icon-home', '', 'COM_TICKETSTATION_VIEW_CPANEL_TITLE_SHORT', false);
        Docs::toolbarButton('events');

        $this->items      = $this->get('list');
        $this->pagination = $this->get('Pagination');
        $this->filters    = $this->get('Filters');
        $this->config     = (new Config)->get();
        $this->walletOn   = WalletUpdate::enabled();

        parent::display($tpl);
    }
}
