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
use Joomla\CMS\Language\Text;

/**
 * Early access: a coupon with early_access = 1 lets the holder of one of its codes buy its events
 * and tickets before they are on sale for everyone, from access_from on.
 *
 * - The customer enters the code once (enter()); it is kept in the session, one code at a time,
 *   as an order also carries one coupon only.
 * - unlocks() says whether the code opens up a ticket; Shop::sells() and the page models let such
 *   a ticket through as if it were published. A ticket past its end or its sales stop is never
 *   opened up again.
 * - The code counts as used once it is on the order (ordertotals), which reserve() sees to when a
 *   ticket the code is valid for goes into the basket, with its discount, if it has one. There too
 *   the ticket caps of the coupon are checked (max_tickets_code, max_tickets_total), as long as the
 *   ticket is not on sale for everyone, under the same lock per coupon as Coupon::check().
 */
final class EarlyAccess
{
    public const SESSION = 'com_ticketstation.early_access';

    /** Discount type of a coupon that gives access only */
    public const TYPE_NONE = 2;

    /** The reason reserve() refused, as a translated message; empty when the store itself failed */
    public static string $error = '';

    /** @var array|null  per request: [code, coupon|null, ticket ids] */
    private static ?array $cache = null;

    /**
     * The code in the session, as stored (capitals), or ''.
     */
    public static function code(): string
    {
        return (string) Factory::getApplication()->getSession()->get(self::SESSION, '');
    }

    /**
     * Keeps a code in the session when it gives early access now. Returns '' when it does, or
     * else the translated reason it doesn't; the session then keeps the code it had.
     */
    public static function enter(string $code): string
    {
        $coupon = Coupon::find($code);
        $reason = self::refusal($coupon);

        // A code whose uses are gone gives no access, unless it is on the basket's order already.
        if ($reason === '') {
            $onOrder = OrderTotals::coupon((int) Factory::getApplication()->getSession()->get('ordercode'));

            if (!$onOrder || (string) $onOrder->coupon !== Coupon::normalise($code)) {
                $reason = self::usedUp($coupon, Coupon::normalise($code));
            }
        }

        if ($reason === '') {
            Factory::getApplication()->getSession()->set(self::SESSION, Coupon::normalise($code));
            self::reset();
        }

        return $reason;
    }

    /**
     * enter() for a code the visitor typed or followed a link with, behind the brake on guessing
     * (Attempts): a wrong code counts, and after too many the visitor has to wait.
     */
    public static function attempt(string $code): string
    {
        if (Attempts::blocked()) {
            return Text::sprintf('COM_TICKETSTATION_CODE_TOO_MANY_ATTEMPTS', Attempts::MINUTES);
        }

        $reason = self::enter($code);

        if ($reason !== '') {
            Attempts::failed();
        }

        return $reason;
    }

    /**
     * Whether the shop has an early access coupon that is current, so the field for the code is
     * worth showing. Once per request.
     */
    public static function offered(): bool
    {
        static $offered = null;

        if ($offered === null) {
            $db    = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->getQuery(true)
                ->select('COUNT(*)')
                ->from($db->quoteName('#__ticketstation_coupons'))
                ->where($db->quoteName('published') . ' = 1')
                ->where($db->quoteName('early_access') . ' = 1')
                ->where('(' . $db->quoteName('coupon_valid_to') . ' IS NULL OR ' . $db->quoteName('coupon_valid_to') . ' >= ' . $db->quote(Date::localNow('Y-m-d')) . ')');

            $db->setQuery($query);
            $offered = (int) $db->loadResult() > 0;
        }

        return $offered;
    }

    /**
     * The current early access coupons that open up a ticket (published, not expired), for the
     * note on Ticket edit: why an unpublished ticket is sold all the same.
     *
     * @return  object[]  coupon_id, coupon_name, access_from
     */
    public static function couponsFor(int $ticketid): array
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__ticketstation_coupons'))
            ->where($db->quoteName('published') . ' = 1')
            ->where($db->quoteName('early_access') . ' = 1')
            ->where('(' . $db->quoteName('coupon_valid_to') . ' IS NULL OR ' . $db->quoteName('coupon_valid_to') . ' >= ' . $db->quote(Date::localNow('Y-m-d')) . ')')
            ->order($db->quoteName('coupon_name'));

        $db->setQuery($query);

        return array_values(array_filter($db->loadObjectList(), fn ($coupon) => in_array($ticketid, self::openTickets($coupon), true)));
    }

    /**
     * A page with tickets the code opens up is for this visitor only: no browser or proxy may
     * keep it. Joomla's page cache is switched off by the system plugin (onPageCacheSetCaching),
     * which has to decide before the component runs.
     */
    public static function noStore(): void
    {
        if (self::code() === '') {
            return;
        }

        $app = Factory::getApplication();
        $app->allowCache(false);
        $app->setHeader('Cache-Control', 'no-store, private', true);
    }

    /**
     * Takes the code out of the session.
     */
    public static function forget(): void
    {
        $session   = Factory::getApplication()->getSession();
        $code      = self::code();
        $ordercode = (int) $session->get('ordercode');

        $session->clear(self::SESSION);
        self::reset();

        if ($code !== '' && $ordercode > 0)
        {
            self::release($ordercode, $code);
        }
    }

    /**
     * The code leaves the basket as well, so another code can be used there. Not while the
     * basket holds a ticket that is only on sale through the code: that one was bought with it.
     */
    private static function release(int $ordercode, string $code): void
    {
        $coupon = OrderTotals::coupon($ordercode);

        if (!$coupon || Coupon::normalise((string) $coupon->coupon) !== Coupon::normalise($code))
        {
            return;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $db->setQuery($db->getQuery(true)
            ->select('DISTINCT ' . $db->quoteName('ticketid'))
            ->from($db->quoteName('#__ticketstation_orders'))
            ->where($db->quoteName('ordercode') . ' = ' . $ordercode));

        foreach ($db->loadColumn() as $ticketid)
        {
            if (!self::onSale((int) $ticketid))
            {
                return;
            }
        }

        Coupon::remove($ordercode);
    }

    /**
     * The coupon of the code in the session, while it gives access; null otherwise.
     */
    public static function coupon(): ?object
    {
        return self::state()[1];
    }

    /**
     * The tickets the code in the session opens up at this moment.
     *
     * @return  int[]
     */
    public static function tickets(): array
    {
        return self::state()[2];
    }

    public static function unlocks(int $ticketid): bool
    {
        return in_array($ticketid, self::tickets(), true);
    }

    /**
     * Whether this ticket can only be bought through early access: the code opens it up, and it
     * is not on sale for everyone (the ticket, its parent or its event unpublished).
     */
    public static function onlyThrough(int $ticketid): bool
    {
        return self::unlocks($ticketid) && !self::onSale($ticketid);
    }

    /**
     * Whether a ticket is on sale for everyone: it, its parent (for a child ticket) and its event
     * are published.
     */
    public static function onSale(int $ticketid): bool
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__ticketstation_tickets', 't'))
            ->join('INNER', $db->quoteName('#__ticketstation_events', 'e') . ' ON ' . $db->quoteName('e.eventid') . ' = ' . $db->quoteName('t.eventid'))
            ->join('LEFT', $db->quoteName('#__ticketstation_tickets', 'p') . ' ON ' . $db->quoteName('p.ticketid') . ' = ' . $db->quoteName('t.parent'))
            ->where($db->quoteName('t.ticketid') . ' = ' . $ticketid)
            ->where($db->quoteName('t.published') . ' = 1')
            ->where($db->quoteName('e.published') . ' = 1')
            ->where('(' . $db->quoteName('t.parent') . ' = 0 OR ' . $db->quoteName('p.published') . ' = 1)');

        $db->setQuery($query);

        return (int) $db->loadResult() > 0;
    }

    /**
     * The tickets the code opens up as an SQL condition on a ticket id column, e.g. "a.ticketid";
     * "0" without a code.
     */
    public static function sql(string $column): string
    {
        $ids = self::tickets();

        return $ids ? '(' . $column . ' IN (' . implode(',', $ids) . '))' : '0';
    }

    /**
     * Whether the code in the session and the coupon allow these tickets to be added; and when
     * they do, adds them ($store) and puts the code on the order if it isn't yet, so its use and
     * its discount count. Tickets the code isn't valid for are just stored.
     *
     * @param   callable  $store  saves the order rows; returns whether it did
     *
     * @return  bool  false with $error set when the code refuses, or with $error empty when $store failed
     */
    public static function reserve(int $ticketid, int $amount, int $ordercode, callable $store): bool
    {
        self::$error = '';
        $coupon      = self::coupon();

        if (!$coupon || !in_array($ticketid, Coupon::couponTickets($coupon), true)) {
            return (bool) $store();
        }

        $code      = self::code();
        $early     = self::onlyThrough($ticketid);
        $onOrder   = OrderTotals::coupon($ordercode);
        $applied   = $onOrder && (string) $onOrder->coupon === $code;

        // Another code on the order: a ticket on sale for everyone can still be bought (without
        // this code's discount), a ticket in early access can't.
        if ($onOrder && !$applied) {
            if ($early) {
                self::$error = Text::sprintf('COM_TICKETSTATION_EARLY_ACCESS_OTHER_COUPON', $onOrder->coupon);

                return false;
            }

            return (bool) $store();
        }

        $db   = Factory::getContainer()->get('DatabaseDriver');
        $lock = $db->getPrefix() . 'ts_coupon_' . (int) $coupon->coupon_id;

        $db->setQuery('SELECT GET_LOCK(' . $db->quote($lock) . ', 10)');

        if ((int) $db->loadResult() !== 1) {
            self::$error = Text::_('COM_TICKETSTATION_COUPON_BUSY');

            return false;
        }

        try {
            // Putting the code on the order uses it once: check its limits as Coupon::check() does.
            $limited = !$applied && self::usedUp($coupon, $code);

            if ($limited && $early) {
                self::$error = $limited;

                return false;
            }

            if ($early) {
                $refusal = self::capRefusal($coupon, $code, $amount);

                if ($refusal !== '') {
                    self::$error = $refusal;

                    return false;
                }
            }

            if (!$store()) {
                return false;
            }

            if (!$applied && !$limited) {
                // A coupon that gives its discount once per code: an order after the one that
                // has it carries the code (access, caps) without discount.
                [$type, $amount] = Coupon::termsFor($coupon, $code);

                OrderTotals::setCoupon($ordercode, $code, $type, $amount, implode(',', Coupon::couponTickets($coupon)));

                if ($type !== (int) $coupon->coupon_type) {
                    Factory::getApplication()->enqueueMessage(Text::_('COM_TICKETSTATION_COUPON_DISCOUNT_USED'), 'warning');
                }
            }
        } finally {
            $db->setQuery('SELECT RELEASE_LOCK(' . $db->quote($lock) . ')');
            $db->loadResult();
        }

        Coupon::refresh($ordercode);

        return true;
    }

    /**
     * The tickets bought with one code, or with all codes of the coupon ($code null), counted
     * over the tickets the coupon is valid for, in the mode the shop is in.
     */
    public static function ticketsUsed(object $coupon, ?string $code = null): int
    {
        $tickets = Coupon::couponTickets($coupon);

        if (!$tickets) {
            return 0;
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $codes = $code !== null ? $db->quote($code) : self::codesSql($coupon);

        $db->setQuery('SELECT COUNT(*) FROM #__ticketstation_orders AS o'
            . ' INNER JOIN #__ticketstation_ordertotals AS ot ON ot.ordercode = o.ordercode'
            . ' WHERE ot.coupon IN (' . $codes . ')'
            . ' AND o.ticketid IN (' . implode(',', $tickets) . ')'
            . ' AND ' . TestData::condition('o.test'));

        return (int) $db->loadResult();
    }

    /**
     * How many more tickets the code in the session may still buy in early access, or null when
     * there is no cap.
     */
    public static function ticketsLeft(): ?int
    {
        $coupon = self::coupon();

        if (!$coupon) {
            return null;
        }

        $left = [];

        if ((int) $coupon->max_tickets_code > 0) {
            $left[] = (int) $coupon->max_tickets_code - self::ticketsUsed($coupon, self::code());
        }

        if ((int) $coupon->max_tickets_total > 0) {
            $left[] = (int) $coupon->max_tickets_total - self::ticketsUsed($coupon);
        }

        return $left ? max(0, min($left)) : null;
    }

    /**
     * Forgets what was looked up during this request (after a change of the code or the coupons).
     */
    public static function reset(): void
    {
        self::$cache = null;
    }

    /**
     * Why a coupon (Coupon::find()) gives no early access now, translated; '' when it does.
     */
    private static function refusal(?object $coupon): string
    {
        if (!$coupon || (int) ($coupon->code_published ?? 1) !== 1 || (int) ($coupon->early_access ?? 0) !== 1) {
            return Text::_('COM_TICKETSTATION_EARLY_ACCESS_INVALID');
        }

        if (!empty($coupon->coupon_valid_to) && $coupon->coupon_valid_to < Date::localNow('Y-m-d')) {
            return Text::_('COM_TICKETSTATION_COUPON_EXPIRED');
        }

        if (!empty($coupon->access_from) && $coupon->access_from > Date::localNow()) {
            return Text::sprintf('COM_TICKETSTATION_EARLY_ACCESS_NOT_YET', Date::display($coupon->access_from, Text::_('DATE_FORMAT_LC2'), true));
        }

        return '';
    }

    /**
     * Why putting the code on another order is refused, translated: its own uses or those of the
     * coupon are used up; '' when it can still be used.
     */
    private static function usedUp(object $coupon, string $code): string
    {
        if ((int) $coupon->unique_codes === 1 && (int) $coupon->code_limit > 0 && Coupon::usage($code) >= (int) $coupon->code_limit) {
            return Text::_('COM_TICKETSTATION_COUPON_CODE_USED');
        }

        if ((int) $coupon->coupon_limit > 0 && Coupon::couponUsage((int) $coupon->coupon_id) >= (int) $coupon->coupon_limit) {
            return Text::_('COM_TICKETSTATION_COUPON_WAS_LIMITED');
        }

        return '';
    }

    /**
     * Why $amount more tickets would go over a ticket cap of the coupon, translated; '' when they
     * fit.
     */
    private static function capRefusal(object $coupon, string $code, int $amount): string
    {
        $left  = null;
        $total = null;

        if ((int) $coupon->max_tickets_code > 0) {
            $left = (int) $coupon->max_tickets_code - self::ticketsUsed($coupon, $code);
        }

        if ((int) $coupon->max_tickets_total > 0) {
            $total = (int) $coupon->max_tickets_total - self::ticketsUsed($coupon);
            $left  = $left === null ? $total : min($left, $total);
        }

        if ($left === null || $amount <= $left) {
            return '';
        }

        if ($left > 0) {
            return Text::plural('COM_TICKETSTATION_EARLY_ACCESS_TICKETS_LEFT', $left);
        }

        // Nothing left for anyone, or nothing left for this code.
        return Text::_($total !== null && $total <= 0 ? 'COM_TICKETSTATION_EARLY_ACCESS_SOLD_OUT' : 'COM_TICKETSTATION_EARLY_ACCESS_NO_TICKETS_LEFT');
    }

    /**
     * The codes of a coupon as an SQL list: its own code, or a subquery of its unique codes.
     */
    private static function codesSql(object $coupon): string
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        return (int) $coupon->unique_codes === 1
            ? 'SELECT eacc.code FROM #__ticketstation_coupon_codes AS eacc WHERE eacc.coupon_id = ' . (int) $coupon->coupon_id
            : $db->quote((string) $coupon->coupon_code);
    }

    /**
     * [code, coupon, ticket ids] for the code in the session, looked up once per request (and
     * again when the code changes).
     */
    private static function state(): array
    {
        $code = self::code();

        if (self::$cache !== null && self::$cache[0] === $code) {
            return self::$cache;
        }

        $coupon  = $code === '' ? null : Coupon::find($code);
        $coupon  = $coupon && self::refusal($coupon) === '' ? $coupon : null;
        $tickets = $coupon ? self::openTickets($coupon) : [];

        return self::$cache = [$code, $coupon, $tickets];
    }

    /**
     * The tickets of a coupon that early access opens up: not past their end or sales stop.
     *
     * @return  int[]
     */
    private static function openTickets(object $coupon): array
    {
        $ids = Coupon::couponTickets($coupon);

        if (!$ids) {
            return [];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        // A variant chosen on its own (only "Adult") opens up its parent as well: the ticket page
        // and the seat chart belong to the parent. The page then offers only the variants the
        // code opens up (and those on sale for everyone).
        $parents = $db->setQuery(
            $db->getQuery(true)
                ->select('DISTINCT ' . $db->quoteName('parent'))
                ->from($db->quoteName('#__ticketstation_tickets'))
                ->whereIn($db->quoteName('ticketid'), $ids)
                ->where($db->quoteName('parent') . ' > 0')
        )->loadColumn();

        $ids = array_values(array_unique(array_merge($ids, array_map('intval', $parents))));

        $now   = $db->quote(Date::localNow());
        $query = $db->getQuery(true)
            ->select($db->quoteName('ticketid'))
            ->from($db->quoteName('#__ticketstation_tickets'))
            ->whereIn($db->quoteName('ticketid'), $ids)
            // A switched-off category is sold nowhere, and a ticket with only switched-off
            // categories has nothing to sell (TicketCategories::allOff())
            ->where($db->quoteName('active') . ' = 1')
            ->where('NOT ' . Ticketstarter::endedSql($db))
            ->where('NOT (' . $db->quoteName('use_sale_stop') . ' = 1 AND ' . $db->quoteName('sale_stop') . ' < ' . $now . ')');

        $db->setQuery($query);
        $open = array_map('intval', $db->loadColumn());

        return array_values(array_diff($open, TicketCategories::allOff($open)));
    }
}
