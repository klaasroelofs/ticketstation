<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Administrator\Helper;

defined('_JEXEC') or die;

/**
 * Single source of truth for which com_ticketstation controller.task combinations
 * are exempt from the centralised anti-CSRF token check performed once per request
 * by the admin and site Dispatchers, instead of the ~74 individual
 * `$this->checkToken(...) or jexit(...)` calls this replaces.
 *
 * Every task is checked by default (deny-by-default). A task only needs to be
 * listed here when it is either:
 *  - read-only (no database write / no state change), or
 *  - reached by something that structurally can never carry a Joomla session
 *    CSRF token: a payment provider's server-to-server webhook or browser
 *    redirect-back, a scanning device authenticated by its own API key, or a
 *    single-use emailed link opened outside any Joomla browser session.
 *
 * @since  __DEPLOY_VERSION__
 */
class CsrfGate
{
    /**
     * Admin (administrator app) controller => exempt task list.
     * Controller and task names are matched case-insensitively.
     *
     * @var array<string, string[]>
     */
    private const ADMIN_EXEMPT = [
        'display'          => ['display'],
        'controlpanel'     => ['main', 'quickicon', 'door'],
        'invoices'         => ['display', 'controlpanel', 'download'],
        'coupon'           => ['display', 'cancel', 'controlpanel'],
        'payments'         => ['main', 'cancel'],
        'scanners'         => ['display', 'edit', 'cancel', 'controlpanel'],
        'boxoffice'        => ['display', 'edit', 'cancel', 'reservation', 'controlpanel', 'downloadtickets', 'refundform'],
        'configuration'    => ['main', 'cancel'],
        'clients'          => ['display', 'edit', 'cancel', 'controlpanel'],
        'templates'        => ['display', 'edit', 'cancel', 'controlpanel'],
        'events'           => ['display', 'edit', 'controlpanel', 'mailbuyers'],
        'eventmail'        => ['display', 'cancel'],
        'communication'    => ['display', 'controlpanel'],
        'tickets'          => ['display', 'seatplans', 'edit', 'controlpanel'],
        'coupons'          => ['display', 'edit', 'controlpanel'],
        'venues'           => ['display', 'edit', 'cancel', 'controlpanel', 'exporttemplate'],
        'waitinglist'      => ['display', 'controlpanel'],
        'docs'             => ['main', 'controlpanel'],
        'transactions'     => ['display', 'cancel', 'controlpanel'],
        'reservation'      => ['start', 'finishseats'],
        'ticket'           => ['display', 'cancel', 'ticketlayout', 'previewticket'],
        'event'            => ['display', 'cancel'],
        'seatplans'        => ['display', 'displaychart', 'editsettings', 'cancel', 'controlpanel', 'tickets', 'exporttemplate', 'token'],
    ];

    /**
     * Site app controller => exempt task list.
     *
     * @var array<string, string[]>
     */
    private const SITE_EXEMPT = [
        // The default fallback controller Joomla instantiates for every plain
        // "view=..." page request that carries no explicit controller= param.
        'display' => ['display'],

        'cart'         => ['refresh'],
        'order'        => ['updateavailable', 'updatecart', 'itemcount'],
        'orderseated'  => ['loadseat'],

        // Payment-provider webhook / browser redirect-back endpoints: these are
        // never a form submission from our own UI and can never carry a Joomla
        // session CSRF token. Each has its own independent protection (Mollie's
        // signed callback, single-use free-order token, session-side redirect state).
        // "webhook" and "return" are the provider-neutral addresses; "mollie" and
        // "ipnprocesspayment" are those of payments started before them, and stay.
        'payment'       => ['webhook', 'return', 'mollie', 'freeorder', 'ipnprocesspayment'],
        'paymentresult' => ['poll', 'return', 'calendar'],

        // "Add to wallet" links in the ticket mail: read-only, authorised by the order's
        // signed key in the link (Wallet::token()); the pass logo is public.
        'wallet' => ['apple', 'google', 'logo'],

        // The customer portal: the links in its mails (authorised by their signed key) and the
        // downloads, which Portal::canAccess() checks per order. Requesting a link and leaving
        // are forms, and carry a token.
        'portal' => ['enter', 'order', 'download', 'invoice', 'calendar'],

        // Ticket scanning hardware authenticates with its own API key
        // (checked in the constructor via hash_equals), not a browser session.
        'codescanner' => ['validation'],

        // Reached only via single-use tokens embedded in emailed links
        // (waiting-list confirmation, pay-later) that are opened outside any
        // Joomla browser session and authenticate themselves.
        'validate' => ['waitinglist', 'pay'],
    ];

    /**
     * @param   string  $app         'administrator' or 'site'
     * @param   string  $controller  Resolved controller name for this request
     * @param   string  $task        Resolved task name for this request
     *
     * @return  boolean  True when this controller.task must NOT be required to carry a CSRF token.
     *
     * @since  __DEPLOY_VERSION__
     */
    public static function isExempt(string $app, string $controller, string $task): bool
    {
        $map = $app === 'site' ? self::SITE_EXEMPT : self::ADMIN_EXEMPT;

        $controller = strtolower($controller);
        $task       = strtolower($task);

        if (!isset($map[$controller])) {
            return false;
        }

        return \in_array($task, $map[$controller], true);
    }
}
