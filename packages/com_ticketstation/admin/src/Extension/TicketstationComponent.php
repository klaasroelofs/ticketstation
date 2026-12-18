<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Administrator\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Component\Router\RouterServiceInterface;
use Joomla\CMS\Component\Router\RouterServiceTrait;
use Joomla\CMS\Dispatcher\DispatcherInterface;
use Joomla\CMS\Extension\BootableExtensionInterface;
use Joomla\CMS\Extension\MVCComponent;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLRegistryAwareTrait;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Psr\Container\ContainerInterface;
use Joomla\Component\Content\Administrator\Service\HTML\AdministratorService;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Ordercode;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Ticketcleaner;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Ticketstarter;

/**
 * Component class for com_ticketstation
 *
 * @since  4.0.0
 */
class TicketstationComponent extends MVCComponent implements
BootableExtensionInterface, RouterServiceInterface
{
    use RouterServiceTrait;
    use HTMLRegistryAwareTrait;

    private $container;

    /**
     * Booting the extension. This is the function to set up the environment of the extension like
     * registering new class loaders, etc.
     *
     * If required, some initial set up can be done from services of the container, eg.
     * registering HTML services.
     *
     * @param   ContainerInterface  $container  The container
     *
     * @return  void
     *
     * @since   4.0.0
     */
    public function boot(ContainerInterface $container)
    {
        $this->getRegistry()->register('ticketstationadministrator', new AdministratorService);

        $this->container = $container;

        $this->runStartupTasks();
    }

    /**
     * Housekeeping that used to run inline in services/provider.php::register(). Moved here so a
     * failure (eg. a DB hiccup) can never break container registration itself, and wrapped in a
     * try/catch since this is best-effort startup logic, not a hard requirement for the page to render.
     *
     * @return  void
     *
     * @since   1.7.0
     */
    private function runStartupTasks(): void
    {
        try
        {
            $session = Factory::getApplication()->getSession();

            $auto_cleanup = $session->get('auto_cleanup', '0');

            // The setting is looked up once per session (and on every request while it is off).
            if ($auto_cleanup == 0)
            {
                $db = Factory::getContainer()->get('DatabaseDriver');

                $query = $db->getQuery(true)
                    ->select(['remove_unfinished'])
                    ->from($db->quoteName('#__ticketstation_config'))
                    ->where($db->quoteName('configid') . ' = 1');

                $db->setQuery($query);

                $data         = $db->loadObject();
                $auto_cleanup = $data->remove_unfinished ?? 0;
                $session->set('auto_cleanup', $auto_cleanup);
            }

            // Also on the first request of a session, not only from the second one on.
            if ($auto_cleanup == 1)
            {
                $ticketcleaner = new Ticketcleaner;
                $ticketcleaner->cleanup();

                // Events and tickets on or off sale by their state and dates
                Ticketstarter::syncEvents(null, true);
                Ticketstarter::syncTickets(null, true);
            }

            $ordercode = $session->get('ordercode');

            // A finished order is never a cart. The cart is emptied when the customer comes back
            // from the payment provider, but a customer who paid on another device (a bank app on
            // the phone) or closed the tab never comes back in this browser: tickets added then
            // would land on the paid order and be paid for separately on the same order number.
            if ($ordercode != '' && $this->isFinishedOrder((string) $ordercode))
            {
                $ordercode = '';
            }

            if ($ordercode == '')
            {
                $ordercode = (new Ordercode)->getTemporaryOrdercode();
                $session->set('ordercode', $ordercode);
            }
        }
        catch (\Throwable $e)
        {
            Log::add('Ticketstation startup housekeeping failed: ' . $e->getMessage(), Log::WARNING, 'com_ticketstation');
        }
    }

    /**
     * Whether the session's ordercode is an order of the website that has been completed: it has
     * its final ordercode and has rows, none of them open (unpaid or pending). A temporary
     * ordercode is still a cart and is never looked up. In the backend the New booking flow keeps
     * its own ordercode, so only the website is checked.
     */
    private function isFinishedOrder(string $ordercode): bool
    {
        if (!Factory::getApplication()->isClient('site') || Ordercode::isTemporaryOrdercode($ordercode))
        {
            return false;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true)
            ->select([
                'COUNT(*) AS items',
                'SUM(CASE WHEN ' . $db->quoteName('paid') . ' IN (0, 3) THEN 1 ELSE 0 END) AS open',
            ])
            ->from($db->quoteName('#__ticketstation_orders'))
            ->where($db->quoteName('ordercode') . ' = ' . $db->quote($ordercode));

        $row = $db->setQuery($query)->loadObject();

        return $row && (int) $row->items > 0 && (int) $row->open === 0;
    }

    public function getContainer(): Container
    {
        return $this->container;
    }

    public function getDispatcher(CMSApplicationInterface $application): DispatcherInterface
    {
        $dispatcher = parent::getDispatcher($application);

        if (method_exists($dispatcher, 'setDatabase'))
        {
            $dispatcher->setDatabase($this->container->get(DatabaseInterface::class));
        }

        return $dispatcher;
    }
}
