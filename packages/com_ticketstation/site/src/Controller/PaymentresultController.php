<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Site\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Calendar;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Config;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Tickets;
use Ticketstation\Component\Ticketstation\Administrator\Helper\TicketstationFunctions;
use Ticketstation\Component\Ticketstation\Administrator\Payment\PaymentService;
use Ticketstation\Component\Ticketstation\Site\View\Paymentresult\HtmlView;

/**
 * Ticketstation Payment Controller
 * @since  0.2.11
 */
class PaymentresultController extends BaseController
{
    private $ordercode;

    function __construct()
    {
        parent::__construct();

        $jinput = Factory::getApplication()->getInput();

        // Get Ordercode
        $this->ordercode = $jinput->get('ordercode', '0', 'int');
    }

    function downloadTicketAfterPurchase()
    {
        $jinput   = Factory::getApplication()->getInput();
        $ordercode = $jinput->get('order', '0', 'int');

        // Only the browser session that just completed this specific order may download
        // its ticket - otherwise guessing an ordercode would be enough to get someone
        // else's ticket PDF (and the QR code printed on it).
        $session = Factory::getApplication()->getSession();
        $authorized_ordercode = $session->get('ticketstation.authorized_ordercode');

        if ($authorized_ordercode === null || (int) $authorized_ordercode !== $ordercode)
        {
            exit(Text::sprintf('COM_TICKETSTATION_DOWNLOAD_NOT_AUTHORIZED', (new Config)->getContactEmail()));
        }

        // With "Send tickets directly" off the customer doesn't get the tickets here either
        if (!PaymentService::sendTicketsDirectly())
        {
            $itemid = TicketstationFunctions::getSiteItemid();
            Factory::getApplication()->redirect(Route::_('index.php?option=com_ticketstation&view=paymentresult&ordercode=' . $ordercode . ($itemid ? '&Itemid=' . $itemid : '')));
            exit();
        }

        // Get orderid's from the database.
        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true)
            ->select(['*'])
            ->from($db->quoteName('#__ticketstation_orders'))
            ->where($db->quoteName('ordercode') . ' = ' . (int) $ordercode);

        $db->setQuery($query);

        $orderids = $db->loadObjectList();

        if ($orderids[0]->downloaded != 1) {

            //Mark downloaded
            $this->MarkDownloaded($ordercode);

            // The order's PDF: all its tickets, or its single ticket
            $path = file_exists(Tickets::combinedPath($ordercode)) ? Tickets::combinedPath($ordercode) : Tickets::singlePath($ordercode);

            header('Pragma: public');    // required
            header('Expires: 0');        // no cache
            header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
            header('Last-Modified: ' . gmdate('D, d M Y H:i:s', filemtime($path)) . ' GMT');
            header('Cache-Control: private', false);
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . Tickets::displayName($path) . '"');
            header('Content-Transfer-Encoding: binary');
            header('Content-Length: ' . filesize($path));
            header('Connection: close');
            readfile($path);
            exit();

        } else {

            $itemid = TicketstationFunctions::getSiteItemid();
            Factory::getApplication()->redirect(Route::_('index.php?option=com_ticketstation&view=paymentresult&ordercode=' . $ordercode . ($itemid ? '&Itemid=' . $itemid : '')));
            exit();

        }

    }

    /**
     * "Add to calendar": the order's events as an .ics file. Read-only, and like the ticket
     * download only for the browser session that completed this order.
     */
    public function calendar()
    {
        $app       = Factory::getApplication();
        $ordercode = $app->getInput()->getInt('order', 0);

        $authorized_ordercode = $app->getSession()->get('ticketstation.authorized_ordercode');

        if ($ordercode === 0 || $authorized_ordercode === null || (int) $authorized_ordercode !== $ordercode)
        {
            exit(Text::sprintf('COM_TICKETSTATION_DOWNLOAD_NOT_AUTHORIZED', (new Config)->getContactEmail()));
        }

        $ics = Calendar::ics($ordercode);

        if ($ics === '')
        {
            $itemid = TicketstationFunctions::getSiteItemid();
            $app->redirect(Route::_('index.php?option=com_ticketstation&view=paymentresult&ordercode=' . $ordercode . ($itemid ? '&Itemid=' . $itemid : ''), false));
        }

        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: attachment; filename="event-' . $ordercode . '.ics"');
        header('Cache-Control: private, no-store');
        header('Content-Length: ' . strlen($ics));
        echo $ics;

        $app->close();
    }

    function MarkDownloaded($ordercode)
    {

        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true);

        $fields = [
            $db->quoteName('downloaded') . ' = 1',
        ];

        $conditions = [$db->quoteName('ordercode') . ' = ' . (int) $ordercode];

        $query->update($db->quoteName('#__ticketstation_orders'))->set($fields)->where($conditions);

        $db->setQuery($query);

        $db->execute();

    }

    public function return()
    {
        $input = Factory::getApplication()->getInput();

        $view = new HtmlView();
        $view->setLayout('wait');
        $view->orderCode    = $input->getInt('ordercode');
        $view->contactEmail = (new Config)->getContactEmail();

        // No $app->close() here: the output ends up in the component buffer, so the
        // site template and component.css are rendered around the wait page.
        $view->display();
    }

    public function poll()
    {
        $app   = Factory::getApplication();
        $input = $app->getInput();
        $db = Factory::getContainer()->get('DatabaseDriver');

        $orderCode = $input->getString('ordercode');

        $query = $db->getQuery(true)
            ->select($db->quoteName('processed'))
            ->from($db->quoteName('#__ticketstation_transactions_temp'))
            ->where($db->quoteName('ordercode') . ' = ' . $db->quote($orderCode));

        $db->setQuery($query);
        $processed = (int) $db->loadResult();

        echo json_encode([
            'processed' => $processed === 1 || $processed === 5
        ]);

        $app->close();
    }


}	
