<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Administrator\Helper;

## no direct access

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

defined('_JEXEC') or die('Restricted access');

/**
 * Discount coupons.
 *
 * One coupon per order. Applying it stores its code and terms (discount_type 1 = percentage,
 * 0 = amount; discount_amount; coupon_tickets) with the order in #__ticketstation_ordertotals
 * (see OrderTotals::setCoupon()), so later edits of the coupon don't change an order that
 * already uses it. A coupon counts for the whole order, or only for the tickets it is limited
 * to (coupon_tickets; a parent ticket brings its child tickets, see expandTickets()). The
 * discount itself is taken over the total of the tickets it counts for (see discountFor()): a
 * percentage of it, or the fixed amount, but never more than that total.
 *
 * How often a coupon is used is not counted up anywhere: it is the number of orders that
 * carry its code and still have rows, whatever their status (see usage()). Just like a
 * ticket, a use is given back as soon as the order is gone: cleaned up by the ticketcleaner or
 * deleted in the Box Office.
 *
 * A coupon has either one code for everyone (coupon_code), or a set of generated unique codes
 * (unique_codes = 1, see CouponCodes), each usable code_limit times; coupon_limit then caps the
 * coupon over all its codes. An order keeps the unique code it used, so its use counts per code.
 */
class Coupon
{
    /**
     * Applies a coupon code to the order in the visitor's session.
     *
     * @param   string  $code   The code as the customer typed it.
     * @param   bool    $staff  For staff (New booking): a code that was already used names the
     *                          orders it was used in, linked to the Box Office. Never for customers.
     *
     * @return  bool
     */
    public function check($code, bool $staff = false)
    {
        $app       = Factory::getApplication();
        $ordercode = (int) $app->getSession()->get('ordercode');
        $code      = $this->sanitizeCouponCode((string) $code);
        $coupon    = $code === '' ? null : $this->getCouponFromDatabase($code);

        // A unique code that was revoked is refused like an unknown one.
        if (empty($coupon) || (int) ($coupon->code_published ?? 1) !== 1)
        {
            $app->enqueueMessage(Text::_('COM_TICKETSTATION_INVALID_COUPON'), 'error');

            return false;
        }

        if (!empty($coupon->coupon_valid_to) && $coupon->coupon_valid_to < Date::localNow('Y-m-d'))
        {
            $app->enqueueMessage(Text::_('COM_TICKETSTATION_COUPON_EXPIRED'), 'error');

            return false;
        }

        // An early access code works from its start of access on, also as a discount code.
        if ((int) ($coupon->early_access ?? 0) === 1 && !empty($coupon->access_from) && $coupon->access_from > Date::localNow())
        {
            $app->enqueueMessage(Text::sprintf('COM_TICKETSTATION_EARLY_ACCESS_NOT_YET', Date::display($coupon->access_from, Text::_('DATE_FORMAT_LC2'), true)), 'error');

            return false;
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__ticketstation_orders'))
            ->where($db->quoteName('ordercode') . ' = ' . $ordercode);

        $db->setQuery($query);

        if (!$ordercode || (int) $db->loadResult() === 0)
        {
            $app->enqueueMessage(Text::_('COM_TICKETSTATION_EMPTY_CART'), 'error');

            return false;
        }

        if (OrderTotals::coupon($ordercode))
        {
            $app->enqueueMessage(Text::_('COM_TICKETSTATION_COUPON_ALREADY_APPLIED'), 'error');

            return false;
        }

        // A coupon for certain tickets only: the cart must hold at least one of them.
        $tickets = self::couponTickets($coupon);

        if ($tickets)
        {
            $query = $db->getQuery(true)
                ->select('COUNT(*)')
                ->from($db->quoteName('#__ticketstation_orders'))
                ->where($db->quoteName('ordercode') . ' = ' . $ordercode)
                ->whereIn($db->quoteName('ticketid'), $tickets);

            $db->setQuery($query);

            if ((int) $db->loadResult() === 0)
            {
                $app->enqueueMessage(Text::_('COM_TICKETSTATION_COUPON_NOT_FOR_CART'), 'error');

                return false;
            }
        }

        // The limits are checked and the use recorded under a lock per coupon, so two customers
        // who enter the last allowed use at the same moment can't both get it. The use counts
        // from the moment setCoupon() has written it (see usageSql()).
        $lock = $db->getPrefix() . 'ts_coupon_' . (int) $coupon->coupon_id;

        $db->setQuery('SELECT GET_LOCK(' . $db->quote($lock) . ', 10)');

        if ((int) $db->loadResult() !== 1)
        {
            $app->enqueueMessage(Text::_('COM_TICKETSTATION_COUPON_BUSY'), 'error');

            return false;
        }

        try
        {
            // A unique code: how often this code itself may be used (0 = no limit).
            if ((int) $coupon->unique_codes === 1 && (int) $coupon->code_limit > 0 && self::usage($code) >= (int) $coupon->code_limit)
            {
                $app->enqueueMessage(Text::_('COM_TICKETSTATION_COUPON_CODE_USED') . ($staff ? self::usedInOrders(self::ordersUsing([$code])) : ''), 'error');

                return false;
            }

            // The limit of the coupon as a whole, over all its codes.
            if ($coupon->coupon_limit > 0 && self::couponUsage((int) $coupon->coupon_id) >= $coupon->coupon_limit)
            {
                $app->enqueueMessage(Text::_('COM_TICKETSTATION_COUPON_WAS_LIMITED') . ($staff ? self::usedInOrders(self::ordersUsing(self::codesOf($coupon))) : ''), 'error');

                return false;
            }

            // The order keeps the code the customer used: for a coupon with unique codes that
            // unique code, so its use is counted per code.
            [$type, $amount] = self::termsFor($coupon, $code);

            if (!OrderTotals::setCoupon($ordercode, $code, $type, $amount, implode(',', $tickets)))
            {
                return false;
            }

            if ($type !== (int) $coupon->coupon_type)
            {
                $app->enqueueMessage(Text::_('COM_TICKETSTATION_COUPON_DISCOUNT_USED') . ($staff ? self::usedInOrders(self::ordersUsing([$code], true, $ordercode)) : ''), 'warning');
            }
        }
        finally
        {
            $db->setQuery('SELECT RELEASE_LOCK(' . $db->quote($lock) . ')');
            $db->loadResult();
        }

        return self::refresh($ordercode);
    }

    /**
     * The discount terms an order gets when this code goes on it: the coupon's own, or none
     * (EarlyAccess::TYPE_NONE, 0) for a coupon that gives its discount once per code when an
     * order with this code already has it. Call it under the coupon's lock (see check()).
     *
     * @return  array  [type, amount]
     */
    public static function termsFor(object $coupon, string $code): array
    {
        if ((int) ($coupon->discount_once ?? 0) === 1 && self::discountUsed($code))
        {
            return [EarlyAccess::TYPE_NONE, 0.0];
        }

        return [(int) $coupon->coupon_type, (float) $coupon->coupon_discount];
    }

    /**
     * Whether an order carries this code with its discount: an order whose terms give a
     * discount, that still has rows, in the mode the shop is in. Just like a use, the discount is
     * given back as soon as the order is gone.
     */
    public static function discountUsed(string $code): bool
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery('SELECT COUNT(*) FROM #__ticketstation_ordertotals AS dot WHERE dot.coupon = ' . $db->quote($code)
            . ' AND dot.discount_type <> ' . EarlyAccess::TYPE_NONE . ' AND dot.discount_amount > 0'
            . ' AND EXISTS (SELECT 1 FROM #__ticketstation_orders AS dor WHERE dor.ordercode = dot.ordercode AND ' . TestData::condition('dor.test') . ')');

        return (int) $db->loadResult() > 0;
    }

    /**
     * The orders (ordercodes, newest first) that carry one of these codes, counted like usage():
     * orders that still have rows, in the mode the shop is in.
     *
     * @param   string[]  $codes         The codes
     * @param   bool      $withDiscount  Only orders that got the discount (see discountUsed())
     * @param   int       $except        An ordercode to leave out, e.g. the order being made
     *
     * @return  int[]
     */
    public static function ordersUsing(array $codes, bool $withDiscount = false, int $except = 0): array
    {
        $codes = array_values(array_filter(array_map('strval', $codes), static fn ($code) => $code !== ''));

        if (!$codes)
        {
            return [];
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->select('DISTINCT ' . $db->quoteName('ot.ordercode'))
            ->from($db->quoteName('#__ticketstation_ordertotals', 'ot'))
            ->whereIn($db->quoteName('ot.coupon'), $codes, \Joomla\Database\ParameterType::STRING)
            ->where('EXISTS (SELECT 1 FROM #__ticketstation_orders AS ouo WHERE ouo.ordercode = ot.ordercode AND ' . TestData::condition('ouo.test') . ')')
            ->order($db->quoteName('ot.ordercode') . ' DESC');

        if ($withDiscount)
        {
            $query->where($db->quoteName('ot.discount_type') . ' <> ' . EarlyAccess::TYPE_NONE)
                ->where($db->quoteName('ot.discount_amount') . ' > 0');
        }

        if ($except > 0)
        {
            $query->where($db->quoteName('ot.ordercode') . ' <> ' . $except);
        }

        return array_map('intval', $db->setQuery($query)->loadColumn());
    }

    /**
     * The codes of a coupon: its own code, or the unique codes made for it.
     *
     * @return  string[]
     */
    public static function codesOf(object $coupon): array
    {
        if ((int) ($coupon->unique_codes ?? 0) !== 1)
        {
            return [(string) $coupon->coupon_code];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $db->setQuery('SELECT code FROM #__ticketstation_coupon_codes WHERE coupon_id = ' . (int) $coupon->coupon_id);

        return $db->loadColumn();
    }

    /**
     * For staff: " Used in order 1234." with each order linked to its Box Office page in a new
     * tab; the five newest, with the number of others after them. Empty for no orders.
     *
     * @param   int[]  $ordercodes  Newest first, see ordersUsing()
     */
    public static function usedInOrders(array $ordercodes): string
    {
        if (!$ordercodes)
        {
            return '';
        }

        $links = array_map(
            static fn (int $ordercode) => '<a href="index.php?option=com_ticketstation&amp;controller=boxoffice&amp;task=edit&amp;cid=' . $ordercode . '" target="blank">' . $ordercode . '</a>',
            array_slice($ordercodes, 0, 5)
        );
        $list = implode(', ', $links);

        if (count($ordercodes) > 5)
        {
            $list = Text::sprintf('COM_TICKETSTATION_COUPON_USED_IN_MORE', $list, count($ordercodes) - 5);
        }

        return ' ' . Text::plural('COM_TICKETSTATION_COUPON_USED_IN_ORDERS', count($ordercodes), $list);
    }

    /**
     * The number of orders that use a coupon, over all its codes: its own code, or the unique
     * codes made for it.
     */
    public static function couponUsage(int $couponId): int
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery('SELECT ' . self::couponUsageSql('c') . ' FROM #__ticketstation_coupons AS c WHERE c.coupon_id = ' . $couponId);

        return (int) $db->loadResult();
    }

    /**
     * couponUsage() as an SQL expression, for lists of coupons: pass the alias of the coupons
     * table (e.g. "c").
     */
    public static function couponUsageSql(string $alias): string
    {
        return '(SELECT COUNT(*) FROM #__ticketstation_ordertotals AS cuot WHERE '
            . '((' . $alias . '.unique_codes = 0 AND ' . $alias . '.coupon_code <> \'\' AND cuot.coupon = ' . $alias . '.coupon_code)'
            . ' OR (' . $alias . '.unique_codes = 1 AND cuot.coupon IN (SELECT cucc.code FROM #__ticketstation_coupon_codes AS cucc WHERE cucc.coupon_id = ' . $alias . '.coupon_id)))'
            . ' AND EXISTS (SELECT 1 FROM #__ticketstation_orders AS cuo WHERE cuo.ordercode = cuot.ordercode AND ' . TestData::condition('cuo.test') . '))';
    }

    /**
     * The number of unique codes of a coupon that can still be used, as an SQL expression for
     * lists of coupons (pass the alias of the coupons table): published and below the number of
     * uses per code. 0 for a coupon with one shared code.
     */
    public static function availableCodesSql(string $alias): string
    {
        return '(SELECT COUNT(*) FROM #__ticketstation_coupon_codes AS acc WHERE acc.coupon_id = ' . $alias . '.coupon_id'
            . ' AND acc.published = 1 AND (' . $alias . '.code_limit = 0 OR ' . self::usageSql('acc.code') . ' < ' . $alias . '.code_limit))';
    }

    /**
     * The number of unique codes of a coupon, as an SQL expression (see availableCodesSql()).
     */
    public static function codeCountSql(string $alias): string
    {
        return '(SELECT COUNT(*) FROM #__ticketstation_coupon_codes AS ncc WHERE ncc.coupon_id = ' . $alias . '.coupon_id)';
    }

    /**
     * Whether a coupon can still be used at all, as an SQL condition for lists of coupons (pass
     * the alias of the coupons table; bind :today to today's date): not expired, below its limit
     * and, with unique codes, at least one code left. Published or not, and its events and
     * tickets, don't play a part.
     */
    public static function usableSql(string $alias): string
    {
        return '((' . $alias . '.coupon_valid_to IS NULL OR ' . $alias . '.coupon_valid_to >= :today)'
            . ' AND (' . $alias . '.coupon_limit = 0 OR ' . self::couponUsageSql($alias) . ' < ' . $alias . '.coupon_limit)'
            . ' AND (' . $alias . '.unique_codes = 0 OR ' . self::availableCodesSql($alias) . ' > 0))';
    }

    /**
     * The number of orders that use a coupon code.
     */
    public static function usage(string $code): int
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery('SELECT ' . self::usageSql($db->quote($code)));

        return (int) $db->loadResult();
    }

    /**
     * usage() as an SQL expression, for lists of coupons: pass the qualified column that holds
     * the coupon code (e.g. "c.coupon_code"). An order whose rows are all gone but whose
     * ordertotals row wasn't swept yet doesn't count. Only the orders of the mode the shop is in
     * count: a coupon tried out in test mode is not used up live.
     */
    public static function usageSql(string $codeColumn): string
    {
        return '(SELECT COUNT(*) FROM #__ticketstation_ordertotals AS uot WHERE uot.coupon = ' . $codeColumn
            . ' AND EXISTS (SELECT 1 FROM #__ticketstation_orders AS uo WHERE uo.ordercode = uot.ordercode AND ' . TestData::condition('uo.test') . '))';
    }

    /**
     * The discount on an order total for the given coupon terms, in cents precision: a
     * percentage of the total, or the fixed amount but never more than the total.
     */
    public static function discountFor(float $total, $type, $amount): float
    {
        if ($total <= 0 || (float) $amount <= 0)
        {
            return 0.0;
        }

        $discount = (int) $type === 1 ? $total / 100 * (float) $amount : min((float) $amount, $total);

        return round($discount, PaymentCurrencies::decimals());
    }

    /**
     * Brings the discount (and the VAT that goes with it) of every row of an order in line
     * with the coupon it carries, for everything that adds up the rows: the invoice, the
     * Box Office. The order's discount is spread over its rows in proportion to their price,
     * the last row taking the rounding difference, so the rows always add up to exactly the
     * discount the customer pays with (see OrderTotals::get()), also when rows were added
     * after the coupon was applied. An order without a coupon is left alone.
     */
    public static function refresh(int $ordercode): bool
    {
        $terms = OrderTotals::coupon($ordercode);

        if (!$terms)
        {
            return true;
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->select(['orderid', 'ticketid', 'price', 'vat_percentage'])
            ->from($db->quoteName('#__ticketstation_orders'))
            ->where($db->quoteName('ordercode') . ' = ' . $ordercode)
            ->order($db->quoteName('orderid') . ' ASC');

        $db->setQuery($query);
        $rows = $db->loadObjectList();

        // Only the rows of the tickets the coupon counts for share in the discount; the others
        // get none.
        $tickets  = self::ticketIds($terms->coupon_tickets ?? '');
        $counts   = fn ($row) => !$tickets || in_array((int) $row->ticketid, $tickets, true);
        $eligible = array_values(array_filter($rows, $counts));

        $total    = array_sum(array_map(fn ($row) => (float) $row->price, $eligible));
        $discount = self::discountFor($total, $terms->discount_type, $terms->discount_amount);
        $left     = $discount;
        $last     = $eligible ? (int) end($eligible)->orderid : 0;

        foreach ($rows as $row)
        {
            if (!$counts($row))
            {
                $share = 0.0;
            }
            else
            {
                $share = (int) $row->orderid === $last ? $left : ($total > 0 ? round($discount * (float) $row->price / $total, PaymentCurrencies::decimals()) : 0.0);
            }

            $share = min(max($share, 0.0), (float) $row->price);
            $left  = round($left - $share, PaymentCurrencies::decimals());
            $vat   = (new Amount)->calculateVatFromPrice((float) $row->price - $share, (float) $row->vat_percentage);

            $query = $db->getQuery(true)
                ->update($db->quoteName('#__ticketstation_orders'))
                ->set([
                    $db->quoteName('discount') . ' = ' . $share,
                    $db->quoteName('vat') . ' = ' . (float) $vat['vat_amount'],
                ])
                ->where($db->quoteName('orderid') . ' = ' . (int) $row->orderid);

            $db->setQuery($query);

            if (!$db->execute())
            {
                return false;
            }
        }

        return true;
    }

    /**
     * Takes the coupon off an order that hasn't been paid yet: no coupon in its totals and no
     * discount on its rows, with the VAT worked out again over the full price.
     */
    public static function remove(int $ordercode): void
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery($db->getQuery(true)
            ->update($db->quoteName('#__ticketstation_ordertotals'))
            ->set([
                $db->quoteName('coupon') . ' = NULL',
                $db->quoteName('discount_type') . ' = NULL',
                $db->quoteName('discount_amount') . ' = NULL',
                $db->quoteName('coupon_tickets') . ' = NULL',
            ])
            ->where($db->quoteName('ordercode') . ' = ' . $db->quote((string) $ordercode)));
        $db->execute();

        $db->setQuery($db->getQuery(true)
            ->select(['orderid', 'price', 'vat_percentage'])
            ->from($db->quoteName('#__ticketstation_orders'))
            ->where($db->quoteName('ordercode') . ' = ' . $ordercode));

        foreach ($db->loadObjectList() as $row)
        {
            $vat = (new Amount)->calculateVatFromPrice((float) $row->price, (float) $row->vat_percentage);

            $db->setQuery($db->getQuery(true)
                ->update($db->quoteName('#__ticketstation_orders'))
                ->set([
                    $db->quoteName('discount') . ' = 0',
                    $db->quoteName('vat') . ' = ' . (float) $vat['vat_amount'],
                ])
                ->where($db->quoteName('orderid') . ' = ' . (int) $row->orderid));
            $db->execute();
        }
    }

    /**
     * The ticket ids in a list as kept with a coupon or an order ("12,14"); empty for a coupon
     * that counts for the whole order.
     *
     * @return  int[]
     */
    public static function ticketIds(?string $list): array
    {
        return array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $list)))));
    }

    /**
     * The tickets a coupon limited to these tickets counts for: the tickets themselves and the
     * child tickets of any parent among them, as a seated or general-admission parent is sold
     * through its child tickets.
     *
     * @return  int[]  empty for a coupon that counts for the whole order
     */
    public static function expandTickets(string $list): array
    {
        $ids = self::ticketIds($list);

        if (!$ids)
        {
            return [];
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->select($db->quoteName('ticketid'))
            ->from($db->quoteName('#__ticketstation_tickets'))
            ->whereIn($db->quoteName('parent'), $ids);

        $db->setQuery($query);

        $all = array_merge($ids, array_map('intval', $db->loadColumn()));
        sort($all);

        return array_values(array_unique($all));
    }

    /**
     * The tickets a coupon counts for at this moment: the tickets selected by hand (see
     * expandTickets()) plus every ticket of the events it is limited to, so tickets added to such
     * an event later are included for new carts.
     *
     * @return  int[]  empty for a coupon that counts for the whole order
     */
    public static function couponTickets(object $coupon): array
    {
        $tickets = self::expandTickets((string) ($coupon->coupon_tickets ?? ''));
        $events  = self::ticketIds($coupon->coupon_events ?? '');

        if (!$events)
        {
            return $tickets;
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->select($db->quoteName('ticketid'))
            ->from($db->quoteName('#__ticketstation_tickets'))
            ->whereIn($db->quoteName('eventid'), $events);

        $db->setQuery($query);

        $all = array_merge($tickets, array_map('intval', $db->loadColumn()));
        sort($all);

        return array_values(array_unique($all));
    }

    /**
     * The published coupon with this code, or null: a coupon whose own code it is, or the coupon
     * it is one of the unique codes of. For a unique code, code_published says whether that code
     * itself was revoked.
     */
    private function getCouponFromDatabase($coupon)
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true)
            ->select(['*'])
            ->from($db->quoteName('#__ticketstation_coupons'))
            ->where($db->quoteName('coupon_code') . ' = ' . $db->quote($coupon))
            ->where($db->quoteName('unique_codes') . ' = 0')
            ->where($db->quoteName('published') . ' = 1');

        $db->setQuery($query);

        $found = $db->loadObject();

        if ($found)
        {
            return $found;
        }

        $query = $db->getQuery(true)
            ->select(['c.*', $db->quoteName('cc.published', 'code_published')])
            ->from($db->quoteName('#__ticketstation_coupon_codes', 'cc'))
            ->join('INNER', $db->quoteName('#__ticketstation_coupons', 'c'), $db->quoteName('c.coupon_id') . ' = ' . $db->quoteName('cc.coupon_id'))
            ->where($db->quoteName('cc.code') . ' = ' . $db->quote($coupon))
            ->where($db->quoteName('c.unique_codes') . ' = 1')
            ->where($db->quoteName('c.published') . ' = 1');

        $db->setQuery($query);

        return $db->loadObject();
    }

    /**
     * The published coupon a code belongs to, as getCouponFromDatabase() gives it, or null.
     */
    public static function find(string $code): ?object
    {
        $code = self::normalise($code);

        return $code === '' ? null : ((new self)->getCouponFromDatabase($code) ?: null);
    }

    /**
     * A code as it is stored and compared: see sanitizeCouponCode().
     */
    public static function normalise(string $code): string
    {
        return (new self)->sanitizeCouponCode($code);
    }

    /**
     * Codes are stored in capitals; what the customer types is compared in capitals too.
     */
    private function sanitizeCouponCode($coupon)
    {
        $coupon = str_replace([":", "/", "\\", "@", "#", "@", "!", "$", "?"], "", trim($coupon));

        return strtoupper($coupon);
    }
}
