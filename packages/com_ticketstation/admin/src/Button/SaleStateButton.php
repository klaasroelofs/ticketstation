<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Administrator\Button;

defined('_JEXEC') or die;

use Joomla\CMS\Button\ActionButton;
use Joomla\CMS\Button\PublishedButton;
use Joomla\CMS\Language\Text;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Date;

/**
 * The publish toggle of the Events and Tickets lists: Joomla's PublishedButton, with its icons
 * for Published, but pending and Published, but has expired. The dates come as stored (site-local
 * time) and the tooltip shows them in the date and time format of the Ticketstation configuration,
 * where Joomla's own button converts from UTC and always uses DATE_FORMAT_LC5 (2027-01-20 10:00).
 */
class SaleStateButton extends PublishedButton
{
    /**
     * @param   int|null     $value   the admin's choice (state)
     * @param   int|null     $row     the row number
     * @param   array        $options button options, as for PublishedButton
     * @param   string|null  $up      when a published item goes on sale (site-local), or null
     * @param   string|null  $down    when it goes off sale (site-local), or null
     * @param   string       $format  PHP date format for the tooltip
     */
    public function renderSale(?int $value, ?int $row, array $options, ?string $up, ?string $down, string $format): string
    {
        $up   = Date::isDate($up) ? $up : null;
        $down = Date::isDate($down) ? $down : null;

        // Unpublished: Joomla's own tooltip. Published: the dates, if any, and always what a click does.
        if ($value !== 1) {
            return ActionButton::render($value, $row, $options);
        }

        $backup  = $this->getState($value);
        $default = $backup ?? $this->unknownState;
        $now     = Date::localNow();
        $tips    = [];

        if ($up !== null) {
            $tips[] = Text::sprintf('JLIB_HTML_PUBLISHED_START', Date::display($up, $format));
        }

        if ($down !== null) {
            $tips[] = Text::sprintf('JLIB_HTML_PUBLISHED_FINISHED', Date::display($down, $format));
        }

        // What a click does, also with only an end date (Joomla's own button leaves it out then)
        $tips[] = Text::_('JLIB_HTML_PUBLISHED_UNPUBLISH');

        $default['title']     = implode('<br>', $tips);
        $options['tip_title'] = Text::_('JLIB_HTML_PUBLISHED_ITEM');

        // Dates are stored in site-local time, so they compare with "now" in that time as text
        if ($up !== null && $now < $up) {
            $options['tip_title'] = Text::_('JLIB_HTML_PUBLISHED_PENDING_ITEM');
            $default['icon']      = 'pending';
        }

        if ($down !== null && $now > $down) {
            $options['tip_title'] = Text::_('JLIB_HTML_PUBLISHED_EXPIRED_ITEM');
            $default['icon']      = 'expired';
        }

        $this->states[$value] = $default;
        $html = ActionButton::render($value, $row, $options);
        $this->states[$value] = $backup;

        return $html;
    }
}
