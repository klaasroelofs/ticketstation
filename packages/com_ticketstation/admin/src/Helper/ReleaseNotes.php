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
 * The "What's new" message on the control panel after an update.
 *
 * Joomla shows the release notes of the new version only, while updates often skip a few
 * versions. The package script (pkg_script.php) remembers which version an update came from in
 * the parameters of pkg_ticketstation (updated_from); the build puts the release notes of every
 * stable version in admin/release-notes. The control panel shows the notes of the versions since
 * the old one until an administrator dismisses them, which clears updated_from.
 */
class ReleaseNotes
{
    /** The page with every release and its notes. */
    public const RELEASES_URL = 'https://github.com/klaasroelofs/ticketstation/releases';

    /**
     * The version the last update came from, null when there is nothing to show.
     */
    public static function updatedFrom(): ?string
    {
        $params = self::params();

        return isset($params['updated_from']) && $params['updated_from'] !== '' ? (string) $params['updated_from'] : null;
    }

    /**
     * The release notes of the versions after $from up to and including $to, newest first, each
     * as an object with version and html.
     *
     * @return  object[]
     */
    public static function since(string $from, string $to): array
    {
        $folder = JPATH_ADMINISTRATOR . '/components/com_ticketstation/release-notes';
        $notes  = [];

        foreach (glob($folder . '/*.md') ?: [] as $file) {
            $version = basename($file, '.md');

            if (!preg_match('/^\d+\.\d+\.\d+$/', $version)
                || version_compare($version, $from, '<=')
                || version_compare($version, $to, '>')) {
                continue;
            }

            $notes[] = (object) ['version' => $version, 'html' => self::toHtml((string) file_get_contents($file))];
        }

        usort($notes, static fn($a, $b) => version_compare($b->version, $a->version));

        return $notes;
    }

    /**
     * Hides the message again, for every administrator.
     */
    public static function dismiss(): void
    {
        $params = self::params();
        unset($params['updated_from']);

        $db = Factory::getContainer()->get('DatabaseDriver');
        $db->setQuery(
            $db->getQuery(true)
                ->update($db->quoteName('#__extensions'))
                ->set($db->quoteName('params') . ' = ' . $db->quote(json_encode((object) $params)))
                ->where($db->quoteName('type') . ' = ' . $db->quote('package'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('pkg_ticketstation'))
        )->execute();
    }

    private static function params(): array
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        try {
            $params = $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName('params'))
                    ->from($db->quoteName('#__extensions'))
                    ->where($db->quoteName('type') . ' = ' . $db->quote('package'))
                    ->where($db->quoteName('element') . ' = ' . $db->quote('pkg_ticketstation'))
            )->loadResult();
        } catch (\Throwable $e) {
            return [];
        }

        return json_decode((string) $params, true) ?: [];
    }

    /**
     * Converts the small Markdown subset the release notes use, as pkg_script.php does: ## and ###
     * headings, "- " list items with indented "  - " sub items, paragraphs, **bold**, *italic*,
     * `code` and [links](https://...). The "## What's new in <version>" heading is left out, as
     * the message gives each version a heading of its own.
     */
    public static function toHtml(string $markdown): string
    {
        $html  = '';
        $list  = false;
        $item  = false;
        $sub   = false;
        $para  = [];
        $lines = preg_split('/\R/', trim($markdown));

        if ($lines && preg_match('/^## What.s new in /i', $lines[0])) {
            array_shift($lines);
        }

        $flushPara = static function () use (&$html, &$para) {
            if ($para) {
                $html .= '<p>' . self::inline(implode(' ', $para)) . '</p>';
                $para  = [];
            }
        };

        $closeList = static function () use (&$html, &$list, &$item, &$sub) {
            if ($sub) {
                $html .= '</ul>';
                $sub   = false;
            }

            if ($item) {
                $html .= '</li>';
                $item  = false;
            }

            if ($list) {
                $html .= '</ul>';
                $list  = false;
            }
        };

        foreach ($lines as $line) {
            $line = rtrim($line);

            if ($item && preg_match('/^ {2,}- (.*)$/', $line, $m)) {
                if (!$sub) {
                    $html .= '<ul>';
                    $sub   = true;
                }

                $html .= '<li>' . self::inline($m[1]) . '</li>';
                continue;
            }

            if (preg_match('/^- (.*)$/', $line, $m)) {
                $flushPara();

                if ($sub) {
                    $html .= '</ul>';
                    $sub   = false;
                }

                if ($item) {
                    $html .= '</li>';
                }

                if (!$list) {
                    $html .= '<ul>';
                    $list  = true;
                }

                $html .= '<li>' . self::inline($m[1]);
                $item  = true;
                continue;
            }

            $closeList();

            if (preg_match('/^(#{2,3}) (.*)$/', $line, $m)) {
                $flushPara();
                // Below the heading of the version itself (h3 in the control panel)
                $tag   = strlen($m[1]) === 2 ? 'h4' : 'h5';
                $html .= "<$tag class=\"h6 mt-3\">" . self::inline($m[2]) . "</$tag>";
            } elseif ($line === '') {
                $flushPara();
            } else {
                $para[] = $line;
            }
        }

        $flushPara();
        $closeList();

        return $html;
    }

    private static function inline(string $text): string
    {
        $text = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        $text = preg_replace('/`([^`]+)`/', '<code>$1</code>', $text);
        $text = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $text);
        $text = preg_replace('/\*(.+?)\*/', '<em>$1</em>', $text);

        return preg_replace('/\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)/', '<a href="$2" target="blank" rel="noopener">$1</a>', $text);
    }
}
