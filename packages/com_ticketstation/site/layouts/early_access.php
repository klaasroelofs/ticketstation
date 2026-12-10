<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

// No direct access to this file
defined('_JEXEC') or die('Restricted Access');

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Ticketstation\Component\Ticketstation\Administrator\Helper\EarlyAccess;

/**
 * Early access on the ticket list and the ticket and seat pages: the bar "Early access active"
 * while a code is in the session, or else the field to enter one, folded away, when the shop has
 * an early access coupon that is current. Nothing otherwise.
 *
 * The ticket and seat pages pass ['form' => false]: there only the bar is shown, as the field
 * belongs on the ticket list (a link with ?code= works on every page).
 *
 * Rendered with LayoutHelper::render('early_access', [], null, ['component' => 'com_ticketstation', 'client' => 0]),
 * so a template can override it in templates/<template>/html/layouts/com_ticketstation/early_access.php.
 *
 * @var  array  $displayData  'form' => false to leave out the field (default true)
 */

$coupon = EarlyAccess::coupon();
$form   = (bool) ($displayData['form'] ?? true);

if (!$coupon && (!$form || !EarlyAccess::offered())) {
    return;
}

// Back to this page after entering or removing the code
$return = base64_encode(Uri::getInstance()->toString());
$action = Route::_('index.php?option=com_ticketstation');
?>
<?php if ($coupon) {
    $left = EarlyAccess::ticketsLeft();
    ?>
    <div class="ts-alert ts-alert--success ts-early-access" role="status">
        <p class="ts-early-access__text">
            <?= Text::sprintf('COM_TICKETSTATION_EARLY_ACCESS_ACTIVE', '<strong>' . htmlspecialchars(EarlyAccess::code(), ENT_QUOTES, 'UTF-8') . '</strong>'); ?>
            <?php if ($left !== null) { ?>
                <?= $left > 0 ? Text::plural('COM_TICKETSTATION_EARLY_ACCESS_TICKETS_LEFT', $left) : Text::_('COM_TICKETSTATION_EARLY_ACCESS_NO_TICKETS_LEFT'); ?>
            <?php } ?>
        </p>

        <form action="<?= $action; ?>" method="post" class="ts-early-access__remove">
            <button type="submit" class="ts-btn ts-btn--secondary ts-btn--sm"><?= Text::_('COM_TICKETSTATION_EARLY_ACCESS_REMOVE'); ?></button>
            <input type="hidden" name="controller" value="earlyaccess" />
            <input type="hidden" name="task" value="forget" />
            <input type="hidden" name="return" value="<?= $return; ?>" />
            <?= HTMLHelper::_('form.token'); ?>
        </form>
    </div>
<?php } else { ?>
    <details class="ts-early-access-form">
        <summary><?= Text::_('COM_TICKETSTATION_EARLY_ACCESS_QUESTION'); ?></summary>

        <form action="<?= $action; ?>" method="post">
            <label class="ts-label" for="ts-early-access-code"><?= Text::_('COM_TICKETSTATION_EARLY_ACCESS_FIELD'); ?></label>

            <div class="ts-inline-form">
                <input type="text" name="code" id="ts-early-access-code" class="ts-input" maxlength="50" autocomplete="off" autocapitalize="characters" spellcheck="false" required />
                <button type="submit" class="ts-btn ts-btn--secondary"><?= Text::_('COM_TICKETSTATION_EARLY_ACCESS_SUBMIT'); ?></button>
            </div>

            <input type="hidden" name="controller" value="earlyaccess" />
            <input type="hidden" name="task" value="enter" />
            <input type="hidden" name="return" value="<?= $return; ?>" />
            <?= HTMLHelper::_('form.token'); ?>
        </form>
    </details>
<?php } ?>
