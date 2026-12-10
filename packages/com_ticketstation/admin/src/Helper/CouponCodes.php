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

/**
 * The unique codes of a coupon (unique_codes = 1), kept in #__ticketstation_coupon_codes.
 *
 * The codes are random, made with random_int() from an alphabet without characters that are
 * easily mixed up (no 0/O, 1/I/L), after an optional prefix. They are unique over both the
 * unique codes and the codes of other coupons. The coupon's terms apply to all of them; how
 * often a code was used is counted like a coupon code (Coupon::usage()).
 */
class CouponCodes
{
    /** The characters of the random part. */
    public const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    /** Bounds of the random part, and of the code as a whole (the database column). */
    public const MIN_LENGTH = 6;
    public const DEFAULT_LENGTH = 8;
    public const MAX_CODE = 25;

    /** The longest prefix, which still leaves room for a random part of 13 characters. */
    public const MAX_PREFIX = 12;

    /** The most codes made in one go. */
    public const MAX_PER_RUN = 5000;

    /**
     * A prefix as it is used: capitals, digits and hyphens only, at most MAX_PREFIX long.
     */
    public static function normalisePrefix(?string $prefix): string
    {
        $prefix = preg_replace('/[^A-Z0-9-]/', '', strtoupper(trim((string) $prefix)));

        return substr($prefix, 0, self::MAX_PREFIX);
    }

    /**
     * The length of the random part, within its bounds for this prefix.
     */
    public static function normaliseLength($length, string $prefix): int
    {
        $length = (int) $length ?: self::DEFAULT_LENGTH;

        return max(self::MIN_LENGTH, min($length, self::MAX_CODE - strlen($prefix)));
    }

    /**
     * Makes $count new codes for a coupon with unique codes, with its prefix and length.
     *
     * @return  int  the number of codes made
     */
    public static function generate(int $couponId, int $count): int
    {
        $count = min(max($count, 0), self::MAX_PER_RUN);
        $db    = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true)
            ->select([$db->quoteName('code_prefix'), $db->quoteName('code_length')])
            ->from($db->quoteName('#__ticketstation_coupons'))
            ->where($db->quoteName('coupon_id') . ' = ' . $couponId)
            ->where($db->quoteName('unique_codes') . ' = 1');

        $db->setQuery($query);
        $coupon = $db->loadObject();

        if (!$coupon || $count === 0)
        {
            return 0;
        }

        $prefix  = self::normalisePrefix($coupon->code_prefix);
        $length  = self::normaliseLength($coupon->code_length, $prefix);
        $created = Factory::getDate()->toSql();
        $made    = 0;

        // A clash is very rare (31^6 at the shortest); a few rounds always suffice.
        for ($round = 0; $made < $count && $round < 20; $round++)
        {
            $candidates = [];

            while (count($candidates) < $count - $made)
            {
                $candidates[self::random($prefix, $length)] = true;
            }

            $fresh = array_diff(array_map('strval', array_keys($candidates)), self::existing(array_map('strval', array_keys($candidates))));

            foreach (array_chunk($fresh, 500) as $chunk)
            {
                $query = $db->getQuery(true)
                    ->insert($db->quoteName('#__ticketstation_coupon_codes'))
                    ->columns($db->quoteName(['coupon_id', 'code', 'published', 'created']));

                foreach ($chunk as $code)
                {
                    $query->values($couponId . ', ' . $db->quote($code) . ', 1, ' . $db->quote($created));
                }

                try
                {
                    $db->setQuery($query)->execute();
                    $made += count($chunk);
                }
                catch (\RuntimeException $e)
                {
                    // Someone else took one of these codes in the meantime: the next round
                    // makes up for the chunk.
                }
            }
        }

        return $made;
    }

    /**
     * Of these codes, the ones already in use: as a unique code or as the code of a coupon.
     *
     * @return  string[]
     */
    private static function existing(array $codes): array
    {
        if (!$codes)
        {
            return [];
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $found = [];

        foreach (array_chunk($codes, 500) as $chunk)
        {
            $quoted = implode(',', array_map([$db, 'quote'], $chunk));

            $db->setQuery('SELECT code FROM #__ticketstation_coupon_codes WHERE code IN (' . $quoted . ')'
                . ' UNION SELECT coupon_code FROM #__ticketstation_coupons WHERE coupon_code IN (' . $quoted . ')');

            $found = array_merge($found, array_map('strval', $db->loadColumn()));
        }

        return $found;
    }

    /**
     * Whether a code is one of the unique codes of any coupon.
     */
    public static function exists(string $code): bool
    {
        if ($code === '')
        {
            return false;
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__ticketstation_coupon_codes'))
            ->where($db->quoteName('code') . ' = ' . $db->quote($code));

        $db->setQuery($query);

        return (int) $db->loadResult() > 0;
    }

    private static function random(string $prefix, int $length): string
    {
        $last = strlen(self::ALPHABET) - 1;
        $code = $prefix;

        for ($i = 0; $i < $length; $i++)
        {
            $code .= self::ALPHABET[random_int(0, $last)];
        }

        return $code;
    }

    /**
     * Counts of a coupon's codes: total, used (at least once), available (published and below
     * the uses per code) and revoked.
     */
    public static function stats(int $couponId, int $codeLimit): object
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery('SELECT COUNT(*) AS total, COALESCE(SUM(t.used > 0), 0) AS used,'
            . ' COALESCE(SUM(t.published = 1 AND (' . $codeLimit . ' = 0 OR t.used < ' . $codeLimit . ')), 0) AS available,'
            . ' COALESCE(SUM(t.published = 0), 0) AS revoked'
            . ' FROM (SELECT cc.published, ' . Coupon::usageSql('cc.code') . ' AS used'
            . ' FROM #__ticketstation_coupon_codes AS cc WHERE cc.coupon_id = ' . $couponId . ') AS t');

        $stats = $db->loadObject();

        foreach (['total', 'used', 'available', 'revoked'] as $key)
        {
            $stats->$key = (int) $stats->$key;
        }

        return $stats;
    }

    /**
     * A page of a coupon's codes, with how often each was used and by which orders.
     *
     * @return  array  [rows, total number of matching codes]
     */
    public static function page(int $couponId, string $search, int $start, int $limit): array
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->from($db->quoteName('#__ticketstation_coupon_codes', 'cc'))
            ->where($db->quoteName('cc.coupon_id') . ' = ' . $couponId);

        if ($search !== '')
        {
            $like = '%' . strtoupper($search) . '%';
            $query->where($db->quoteName('cc.code') . ' LIKE ' . $db->quote($like));
        }

        $count = clone $query;
        $db->setQuery($count->select('COUNT(*)'));
        $total = (int) $db->loadResult();

        $query->select(['cc.id', 'cc.code', 'cc.published', 'cc.created',
                Coupon::usageSql('cc.code') . ' AS used',
                self::ordersSql('cc.code') . ' AS ordercodes'])
            ->order($db->quoteName('cc.id') . ' ASC');

        $db->setQuery($query, max(0, $start), $limit);

        return [$db->loadObjectList(), $total];
    }

    /**
     * The order codes that use a code, comma separated, as an SQL expression; only the orders of
     * the mode the shop is in (see Coupon::usageSql()).
     */
    public static function ordersSql(string $codeColumn): string
    {
        return '(SELECT GROUP_CONCAT(oot.ordercode ORDER BY oot.ordercode SEPARATOR \', \') FROM #__ticketstation_ordertotals AS oot WHERE oot.coupon = ' . $codeColumn
            . ' AND EXISTS (SELECT 1 FROM #__ticketstation_orders AS oo WHERE oo.ordercode = oot.ordercode AND ' . TestData::condition('oo.test') . '))';
    }

    /**
     * The date of the latest order that uses a code, as an SQL expression.
     */
    public static function lastUsedSql(string $codeColumn): string
    {
        return '(SELECT MAX(lo.orderdate) FROM #__ticketstation_ordertotals AS lot'
            . ' INNER JOIN #__ticketstation_orders AS lo ON lo.ordercode = lot.ordercode'
            . ' WHERE lot.coupon = ' . $codeColumn . ' AND ' . TestData::condition('lo.test') . ')';
    }

    /**
     * Revokes a code, or brings a revoked one back.
     *
     * @return  int|null  the new state (1 usable, 0 revoked), or null when the code isn't one of
     *                    this coupon's
     */
    public static function toggle(int $couponId, int $codeId): ?int
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->select($db->quoteName('published'))
            ->from($db->quoteName('#__ticketstation_coupon_codes'))
            ->where($db->quoteName('id') . ' = ' . $codeId)
            ->where($db->quoteName('coupon_id') . ' = ' . $couponId);

        $db->setQuery($query);
        $state = $db->loadResult();

        if ($state === null)
        {
            return null;
        }

        $state = (int) $state === 1 ? 0 : 1;

        $query = $db->getQuery(true)
            ->update($db->quoteName('#__ticketstation_coupon_codes'))
            ->set($db->quoteName('published') . ' = ' . $state)
            ->where($db->quoteName('id') . ' = ' . $codeId);

        $db->setQuery($query)->execute();

        return $state;
    }

    /**
     * Deletes the codes of these coupons. Orders that used one keep the code and its terms.
     *
     * @param   int[]  $couponIds
     */
    public static function deleteFor(array $couponIds): bool
    {
        $couponIds = array_values(array_filter(array_map('intval', $couponIds)));

        if (!$couponIds)
        {
            return true;
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->delete($db->quoteName('#__ticketstation_coupon_codes'))
            ->whereIn($db->quoteName('coupon_id'), $couponIds);

        return (bool) $db->setQuery($query)->execute();
    }
}
