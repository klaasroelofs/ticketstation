<?php
/**
 * @package     Ticketstation
 * @subpackage  plg_system_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Plugin\System\Ticketstation\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;
use Ticketstation\Component\Ticketstation\Administrator\Helper\EarlyAccess;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Portal;
use Ticketstation\Component\Ticketstation\Administrator\Helper\WalletAppleService;

/**
 * Hands the requests of Apple Wallet for passes that can be updated to Ticketstation. Apple adds
 * fixed paths (/v1/devices/..., /v1/passes/...) to the address in the pass, which a Joomla
 * component can't answer by itself; this plugin recognises them before Joomla's router does.
 * Every other request passes through at the cost of one string search.
 *
 * It also keeps Joomla's page cache away from visitors with an early access code, and removes
 * the addresses an account had linked in the customer portal when the account is deleted.
 */
final class Ticketstation extends CMSPlugin implements SubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            'onAfterInitialise' => 'onAfterInitialise',
            'onUserAfterDelete' => 'onUserAfterDelete',
            'onPageCacheSetCaching' => 'onPageCacheSetCaching',
        ];
    }

    /**
     * An account that is deleted takes the addresses it had linked in the customer portal with it.
     */
    public function onUserAfterDelete($event = null): void
    {
        if (!class_exists(Portal::class) || !is_object($event))
        {
            return;
        }

        // 'subject' holds the deleted account's data (the first argument of the event)
        $user    = $event->getArgument('subject') ?? $event->getArgument('user');
        $success = $event->getArgument('deletingResult') ?? $event->getArgument('success') ?? true;

        if ($success && is_array($user) && !empty($user['id']))
        {
            Portal::forgetUser((int) $user['id']);
        }
    }

    /**
     * Joomla's page cache (System - Page Cache) serves and stores pages before the component runs.
     * A visitor with an early access code sees tickets that are not on sale for everyone: that page
     * must never be stored for others, nor should this visitor get the page others see.
     */
    public function onPageCacheSetCaching($event = null): void
    {
        if (!is_object($event) || !class_exists(EarlyAccess::class) || !$this->getApplication()->isClient('site')) {
            return;
        }

        if ((string) $this->getApplication()->getSession()->get(EarlyAccess::SESSION, '') !== '') {
            $event->addResult(false);
        }
    }

    public function onAfterInitialise($event = null): void
    {
        // The same path as WalletAppleService::PATH, written out so a missing component costs nothing
        if (!str_contains((string) ($_SERVER['REQUEST_URI'] ?? ''), '/ticketstation-wallet/v1/')) {
            return;
        }

        if (!$this->getApplication()->isClient('site') || !class_exists(WalletAppleService::class)) {
            return;
        }

        WalletAppleService::handle();
    }
}
