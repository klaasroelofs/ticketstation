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

use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;

/**
 * A brake on guessing codes: after too many wrong codes in a short time, a visitor has to wait.
 * Used for the early access field (and the ?code= link) and the discount field of the basket,
 * which share one count, as either can be used to try codes.
 *
 * Wrong attempts are counted per session and per IP address. The session count stops the
 * ordinary visitor; the higher IP count stops a script that starts a new session every time,
 * while a group behind one address (a school, the foyer's wifi) is not shut out at once.
 * The IP count is kept in Joomla's cache, which is used here even when caching is off for the
 * site, so no table is needed.
 */
final class Attempts
{
    /** The window in minutes */
    public const MINUTES = 10;

    /** Wrong attempts allowed in the window, per session */
    public const PER_SESSION = 10;

    /** Wrong attempts allowed in the window, per IP address */
    public const PER_IP = 30;

    private const SESSION = 'com_ticketstation.code_attempts';

    /**
     * Whether this visitor has to wait before trying another code.
     */
    public static function blocked(): bool
    {
        return count(self::recent(self::fromSession())) >= self::PER_SESSION
            || count(self::recent(self::fromCache())) >= self::PER_IP;
    }

    /**
     * Counts a wrong code.
     */
    public static function failed(): void
    {
        $now = time();

        $session   = self::recent(self::fromSession());
        $session[] = $now;
        Factory::getApplication()->getSession()->set(self::SESSION, $session);

        $ip   = self::recent(self::fromCache());
        $ip[] = $now;

        $cache = self::cache();

        if ($cache) {
            $cache->store($ip, self::key());
        }
    }

    /**
     * The moments within the window.
     *
     * @param   int[]  $moments
     *
     * @return  int[]
     */
    private static function recent(array $moments): array
    {
        $since = time() - self::MINUTES * 60;

        return array_values(array_filter(array_map('intval', $moments), fn ($moment) => $moment > $since));
    }

    private static function fromSession(): array
    {
        return (array) Factory::getApplication()->getSession()->get(self::SESSION, []);
    }

    private static function fromCache(): array
    {
        $cache = self::cache();
        $data  = $cache ? $cache->get(self::key()) : false;

        return is_array($data) ? $data : [];
    }

    /**
     * The cache entry of this IP address, hashed so the address itself is not stored.
     */
    private static function key(): string
    {
        return hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? '') . Factory::getApplication()->get('secret'));
    }

    /**
     * The cache for the IP counts, always on, kept as long as the window; null when the cache
     * can't be used, in which case only the session count applies.
     */
    private static function cache()
    {
        static $cache = false;

        if ($cache === false) {
            try {
                $cache = Factory::getContainer()->get(CacheControllerFactoryInterface::class)
                    ->createCacheController('output', [
                        'defaultgroup' => 'com_ticketstation_attempts',
                        'caching'      => true,
                        'lifetime'     => self::MINUTES,
                    ]);
            } catch (\Throwable $e) {
                $cache = null;
            }
        }

        return $cache;
    }
}
