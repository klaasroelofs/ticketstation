<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Site\View\Event;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Ticketstation\Component\Ticketstation\Administrator\Helper\JsonLd;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Shop;
use Ticketstation\Component\Ticketstation\Administrator\Helper\TicketstationFunctions;


class HtmlView extends BaseHtmlView {


    /**
     * Display the view
     *
     * @param   string  $tpl  The name of the layout file to parse.
     * @return  void
     */
    public function display($tpl = null) {

        $db = Factory::getContainer()->get('DatabaseDriver');
        $app 	= Factory::getApplication();

        $items	= $this->get('items');
        $childs = $this->get('childs');
        $config	= $this->get('config');
        $soldtickets = $this->get('soldtickets');

        if (!$items || Shop::isClosed())
        {
            $app->enqueueMessage(Text::_('COM_TICKETSTATION_TICKET_NOT_AVAILABLE'), 'error');
            $itemid = TicketstationFunctions::getSiteItemid();
            $app->redirect(Route::_('index.php?option=com_ticketstation&view=upcoming' . ($itemid ? '&Itemid=' . $itemid : '')));
        }

        // A ticket only the visitor's early access code opens up isn't announced to search engines.
        if (empty($items->early_access)) {
            JsonLd::single($items, array_filter($childs ?: [], fn ($child) => empty($child->early_access)), $config, JsonLd::currency());
        }

        ## Starting a session.
        $session = $app->getSession();
        ## Gettig the orderid if there is one.
        $ordercode = $session->get('ordercode');

        $query = $db->getQuery(true);
        $query->select(array('COUNT(orderid) AS total'));
        $query->from($db->quoteName('#__ticketstation_orders'));
        $query->where($db->quoteName('ordercode')." = ".$db->quote((int)$ordercode));
        $query->where($db->quoteName('paid')." = 0");
        $db->setQuery($query);
        $ticket = $db->loadObject();

        $query = $db->getQuery(true)
            ->select(['*'])
            ->from($db->quoteName('#__ticketstation_orders'))
            ->where($db->quoteName('ordercode') . ' = '. $db->quote($ordercode));

        $db->setQuery($query);
        $ordered = $db->loadObjectList();

        // Tickets on the waiting list also need the "Verder" button, so the customer can reach
        // the checkout to leave their details.
        $query = $db->getQuery(true)
            ->select('COUNT(id)')
            ->from($db->quoteName('#__ticketstation_waitinglist'))
            ->where($db->quoteName('ordercode') . ' = ' . $db->quote($ordercode))
            ->where($db->quoteName('processed') . ' = 0');

        $db->setQuery($query);
        $waiting = (int) $db->loadResult();


        $this->ticket       = $ticket;
        $this->ordered      = $ordered;
        $this->waiting      = $waiting;
        $this->items        = $items;
        $this->childs       = $childs;
        $this->config       = $config;
        $this->soldtickets  = $soldtickets;
        $this->paymentsOn   = Shop::paymentsOn();

        parent::display($tpl);
    }

}