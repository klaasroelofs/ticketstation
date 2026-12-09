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

use Joomla\CMS\Factory;
use Joomla\Utilities\ArrayHelper;

/**
 * Which box office actions apply to an order, so the Actions menu of the list (which skips
 * the orders an action doesn't apply to) and the toolbar of the order page (which only shows
 * the actions that apply) follow the same rules.
 *
 * Only tickets that are still valid count: a ticket made invalid by a refund is never created
 * or sent again.
 */
class OrderActions
{
    /**
     * The state of the given orders, by ordercode: open (Not Paid or Pending), paid, and the
     * number of valid tickets, of those created and of those sent.
     *
     * @param   int[]  $ordercodes
     *
     * @return  object[]
     */
    public static function states(array $ordercodes): array
    {
        $ordercodes = array_filter(ArrayHelper::toInteger($ordercodes));

        if (!$ordercodes)
        {
            return [];
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $valid = Refund::validSql();

        $query = $db->getQuery(true)
            ->select([
                $db->quoteName('ordercode'),
                'MAX(' . $db->quoteName('paid') . ' IN (0, 3)) AS ' . $db->quoteName('open'),
                'MIN(' . $db->quoteName('paid') . ' = 1) AS ' . $db->quoteName('paid'),
                'SUM(' . $valid . ') AS ' . $db->quoteName('valid'),
                'SUM(' . $valid . ' AND COALESCE(' . $db->quoteName('pdfcreated') . ', 0) = 1) AS ' . $db->quoteName('created'),
                'SUM(' . $valid . ' AND COALESCE(' . $db->quoteName('pdfsent') . ', 0) = 1) AS ' . $db->quoteName('sent'),
            ])
            ->from($db->quoteName('#__ticketstation_orders'))
            ->whereIn($db->quoteName('ordercode'), $ordercodes)
            ->group($db->quoteName('ordercode'));

        $states = [];

        foreach ($db->setQuery($query)->loadObjectList() as $row)
        {
            $states[(int) $row->ordercode] = (object) [
                'open'    => (int) $row->open === 1,
                'paid'    => (int) $row->paid === 1,
                'valid'   => (int) $row->valid,
                'created' => (int) $row->created,
                'sent'    => (int) $row->sent,
            ];
        }

        return $states;
    }

    /**
     * Send payment request: only an order that still has to be paid.
     */
    public static function canRequestPayment(object $state): bool
    {
        return $state->open;
    }

    /**
     * Mark as paid: only an order that still has to be paid.
     */
    public static function canMarkPaid(object $state): bool
    {
        return $state->open;
    }

    /**
     * Complete Order: an order that still has to be paid, or a paid order whose tickets
     * haven't all been created or sent yet. A refunded order, or a paid one that is done,
     * has nothing left to complete.
     */
    public static function canComplete(object $state): bool
    {
        if ($state->open)
        {
            return true;
        }

        return $state->paid && $state->valid > 0 && ($state->created < $state->valid || $state->sent < $state->valid);
    }

    /**
     * Send tickets (as after payment): a paid order whose tickets have all been created and
     * haven't all been sent yet. Sending them again goes through Resend tickets (copy).
     */
    public static function canSendTickets(object $state): bool
    {
        return $state->paid && $state->valid > 0 && $state->created === $state->valid && $state->sent < $state->valid;
    }

    /**
     * The ordercodes of $ordercodes that $rule doesn't apply to (including ordercodes that
     * don't exist), so the caller can leave them out and name them in a message.
     *
     * @param   int[]     $ordercodes
     * @param   callable  $rule        One of the can...() methods.
     *
     * @return  int[]
     */
    public static function skipped(array $ordercodes, callable $rule): array
    {
        $states = self::states($ordercodes);

        return array_values(array_filter(
            ArrayHelper::toInteger($ordercodes),
            static fn ($ordercode) => !isset($states[$ordercode]) || !$rule($states[$ordercode])
        ));
    }
}
