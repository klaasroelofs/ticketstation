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
 * The codes of coupons as an Excel or CSV file, one line per code: a coupon with unique codes
 * gives all its codes, a coupon with one shared code that code. For handing codes out (a
 * mailing, a sponsor, a printer), so no customer names or addresses: only the order codes that
 * used a code, which lead to the order in the Box Office.
 */
class CouponExport
{
    /**
     * Sends the file and ends the request.
     *
     * @param   int[]   $couponIds
     * @param   string  $format      'xlsx' or 'csv'
     * @param   bool    $unusedOnly  only the codes never used and not revoked
     *
     * @return  bool  false when nothing was sent: no codes, or no Excel file could be made (the
     *                reason is enqueued)
     */
    public static function send(array $couponIds, string $format, bool $unusedOnly): bool
    {
        $app       = Factory::getApplication();
        $couponIds = array_values(array_filter(array_map('intval', $couponIds)));
        $coupons   = self::coupons($couponIds);

        if (!$coupons)
        {
            $app->enqueueMessage(Text::_('COM_TICKETSTATION_SELECT_ITEM'), 'error');

            return false;
        }

        $config   = (new Config)->getPartialConfig(['dateformat', 'time_format', 'valuta']);
        $dateTime = trim(($config->dateformat ?: 'd-m-Y') . ' ' . ($config->time_format ?: 'H:i'));
        $today    = Date::localNow('Y-m-d');
        $names    = self::scopeNames($coupons);
        $lines    = [];

        foreach ($coupons as $coupon)
        {
            $unique   = (int) $coupon->unique_codes === 1;
            $perCode  = $unique ? (int) $coupon->code_limit : (int) $coupon->coupon_limit;
            $atLimit  = (int) $coupon->coupon_limit > 0 && Coupon::couponUsage((int) $coupon->coupon_id) >= (int) $coupon->coupon_limit;
            $expired  = !empty($coupon->coupon_valid_to) && $coupon->coupon_valid_to < $today;
            $discount = (int) $coupon->coupon_type === EarlyAccess::TYPE_NONE
                ? Text::_('COM_TICKETSTATION_COUPON_TYPE_NONE')
                : ((int) $coupon->coupon_type === 1
                ? (float) $coupon->coupon_discount . '%'
                : ($format === 'xlsx' ? (float) $coupon->coupon_discount : Price::plain($coupon->coupon_discount)));

            // Early access: from when the code gives access (right away without a start)
            $earlyFrom = (int) ($coupon->early_access ?? 0) !== 1 ? ''
                : (!empty($coupon->access_from) ? Date::display($coupon->access_from, $dateTime) : Text::_('COM_TICKETSTATION_COUPON_EXPORT_EARLY_NOW'));

            foreach (self::codes($coupon) as $code)
            {
                $used = (int) $code->used;

                if ($unusedOnly && ($used > 0 || (int) $code->published !== 1))
                {
                    continue;
                }

                if ((int) $code->published !== 1)
                {
                    $status = 'COM_TICKETSTATION_COUPON_STATUS_REVOKED';
                }
                elseif ((int) $coupon->published !== 1)
                {
                    $status = 'COM_TICKETSTATION_COUPON_STATUS_UNPUBLISHED';
                }
                elseif ($perCode > 0 && $used >= $perCode)
                {
                    $status = 'COM_TICKETSTATION_COUPON_STATUS_USED_UP';
                }
                elseif ($expired)
                {
                    $status = 'COM_TICKETSTATION_COUPON_STATUS_EXPIRED';
                }
                elseif ($atLimit)
                {
                    $status = 'COM_TICKETSTATION_COUPON_STATUS_LIMIT';
                }
                else
                {
                    $status = 'COM_TICKETSTATION_COUPON_STATUS_AVAILABLE';
                }

                $lines[] = [
                    $code->code,
                    $coupon->coupon_name,
                    $discount,
                    $coupon->coupon_valid_to ? Date::display($coupon->coupon_valid_to, $config->dateformat ?: 'd-m-Y') : '',
                    $earlyFrom,
                    $names[(int) $coupon->coupon_id],
                    $format === 'xlsx' ? $used : (string) $used,
                    $perCode > 0 ? ($format === 'xlsx' ? $perCode : (string) $perCode) : Text::_('COM_TICKETSTATION_UNLIMITED'),
                    Text::_($status),
                    (string) $code->ordercodes,
                    $code->last_used ? Date::screen($code->last_used, $dateTime) : '',
                ];
            }
        }

        $header = [
            Text::_('COM_TICKETSTATION_COUPON_CODE'),
            Text::_('COM_TICKETSTATION_COUPON_NAME'),
            Text::_('COM_TICKETSTATION_COUPON_DISCOUNT'),
            Text::_('COM_TICKETSTATION_COUPON_EXPIRATION'),
            Text::_('COM_TICKETSTATION_COUPON_EXPORT_EARLY_FROM'),
            Text::_('COM_TICKETSTATION_COUPON_EXPORT_VALID_FOR'),
            Text::_('COM_TICKETSTATION_COUPON_EXPORT_USED'),
            Text::_('COM_TICKETSTATION_COUPON_EXPORT_PER_CODE'),
            Text::_('COM_TICKETSTATION_COUPON_EXPORT_STATUS'),
            Text::_('COM_TICKETSTATION_COUPON_EXPORT_ORDERS'),
            Text::_('COM_TICKETSTATION_COUPON_EXPORT_LAST_USED'),
        ];

        $name = count($coupons) === 1 ? reset($coupons)->coupon_name : Text::_('COM_TICKETSTATION_COUPONS');
        $name = Text::_('COM_TICKETSTATION_COUPON_EXPORT_FILE') . '-' . $name . '-' . date('Y-m-d');

        if (!Export::send($format, $name, $header, $lines, Text::_('COM_TICKETSTATION_COUPONS')))
        {
            $app->enqueueMessage(Text::_('COM_TICKETSTATION_BOXOFFICE_EXPORT_XLSX_FAILED'), 'error');

            return false;
        }

        return true;
    }

    /**
     * @return  object[]  the coupons, by id
     */
    private static function coupons(array $ids): array
    {
        if (!$ids)
        {
            return [];
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__ticketstation_coupons'))
            ->whereIn($db->quoteName('coupon_id'), $ids)
            ->order($db->quoteName('coupon_name') . ' ASC');

        $db->setQuery($query);

        return $db->loadObjectList('coupon_id');
    }

    /**
     * The codes of a coupon with their use: its unique codes, or its one shared code.
     */
    private static function codes(object $coupon): array
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        if ((int) $coupon->unique_codes === 1)
        {
            $db->setQuery('SELECT cc.code, cc.published, ' . Coupon::usageSql('cc.code') . ' AS used, '
                . CouponCodes::ordersSql('cc.code') . ' AS ordercodes, ' . CouponCodes::lastUsedSql('cc.code') . ' AS last_used'
                . ' FROM #__ticketstation_coupon_codes AS cc WHERE cc.coupon_id = ' . (int) $coupon->coupon_id . ' ORDER BY cc.id');

            return $db->loadObjectList();
        }

        if ((string) $coupon->coupon_code === '')
        {
            return [];
        }

        $code = $db->quote($coupon->coupon_code);

        $db->setQuery('SELECT ' . $code . ' AS code, 1 AS published, ' . Coupon::usageSql($code) . ' AS used, '
            . CouponCodes::ordersSql($code) . ' AS ordercodes, ' . CouponCodes::lastUsedSql($code) . ' AS last_used');

        return [$db->loadObject()];
    }

    /**
     * What each coupon is valid for, in words: the names of its events and tickets, or "All
     * tickets".
     *
     * @return  string[]  by coupon id
     */
    private static function scopeNames(array $coupons): array
    {
        $events  = [];
        $tickets = [];

        foreach ($coupons as $coupon)
        {
            $events  = array_merge($events, Coupon::ticketIds($coupon->coupon_events ?? ''));
            $tickets = array_merge($tickets, Coupon::ticketIds($coupon->coupon_tickets ?? ''));
        }

        $db         = Factory::getContainer()->get('DatabaseDriver');
        $eventNames = [];
        $ticketNames = [];

        if ($events)
        {
            $query = $db->getQuery(true)
                ->select([$db->quoteName('eventid'), $db->quoteName('eventname')])
                ->from($db->quoteName('#__ticketstation_events'))
                ->whereIn($db->quoteName('eventid'), array_unique($events));

            $db->setQuery($query);
            $eventNames = $db->loadAssocList('eventid', 'eventname');
        }

        if ($tickets)
        {
            // A category is named after its ticket too: "Ticket - Category", as on the coupon form.
            $query = $db->getQuery(true)
                ->select([
                    $db->quoteName('t.ticketid'),
                    'CASE WHEN ' . $db->quoteName('p.ticketid') . ' IS NULL THEN ' . $db->quoteName('t.ticketname')
                        . ' ELSE CONCAT(' . $db->quoteName('p.ticketname') . ', ' . $db->quote(' - ') . ', ' . $db->quoteName('t.ticketname') . ') END AS ' . $db->quoteName('ticketname'),
                ])
                ->from($db->quoteName('#__ticketstation_tickets', 't'))
                ->join('LEFT', $db->quoteName('#__ticketstation_tickets', 'p'), $db->quoteName('p.ticketid') . ' = ' . $db->quoteName('t.parent') . ' AND ' . $db->quoteName('t.parent') . ' > 0')
                ->whereIn($db->quoteName('t.ticketid'), array_unique($tickets));

            $db->setQuery($query);
            $ticketNames = $db->loadAssocList('ticketid', 'ticketname');
        }

        $names = [];

        foreach ($coupons as $id => $coupon)
        {
            $parts = [];

            foreach (Coupon::ticketIds($coupon->coupon_events ?? '') as $event)
            {
                $parts[] = $eventNames[$event] ?? ('#' . $event);
            }

            foreach (Coupon::ticketIds($coupon->coupon_tickets ?? '') as $ticket)
            {
                $parts[] = $ticketNames[$ticket] ?? ('#' . $ticket);
            }

            $names[(int) $id] = $parts ? implode(', ', $parts) : Text::_('COM_TICKETSTATION_COUPON_TICKETS_ALL');
        }

        return $names;
    }
}
