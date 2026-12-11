<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use \Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Router\Route;
use Ticketstation\Component\Ticketstation\Administrator\Helper\TicketstationFunctions;

// No direct access to this file
defined('_JEXEC') or die('Restricted Access');
?>

<div class="card mt-3 rounded-to">
    <h3 class="card-header"><?= Text::_('COM_TICKETSTATION_RESERVATION_STEP2_TITLE') ?></h3>
    <div class="card-body">

        <p>
            <strong><?= htmlspecialchars($this->ticket->ticketname, ENT_QUOTES, 'UTF-8') ?></strong>
            &mdash; <?= TicketstationFunctions::showprice($this->config->priceformat, $this->ticket->ticketprice, $this->config->valuta) ?>
            &mdash; <?= (int) $this->available ?> <?= Text::_('COM_TICKETSTATION_AVAILABLE') ?>
        </p>

        <form action="<?= Route::_('index.php?option=com_ticketstation&controller=reservation&task=addQuantity') ?>" method="post">
            <div class="row mb-3">
                <label for="amount" class="col-sm-3 col-form-label"><?= Text::_('COM_TICKETSTATION_RESERVATION_AMOUNT') ?></label>
                <div class="col-sm-9">
                    <input type="number" name="amount" id="amount" class="form-control" style="max-width:150px;"
                           min="1" max="<?= (int) $this->available ?>" value="1" required />
                </div>
            </div>
            <button type="submit" class="btn btn-primary"><?= Text::_('COM_TICKETSTATION_RESERVATION_CONTINUE') ?></button>
            <?= HTMLHelper::_( 'form.token' ); ?>
        </form>

    </div>
</div>

<?php if ($this->lines) : ?>
<div class="card mt-3 rounded-to">
    <h3 class="card-header"><?= Text::_('COM_TICKETSTATION_RESERVATION_CART_TITLE') ?></h3>
    <div class="card-body">
        <?= LayoutHelper::render('lines', ['lines' => $this->lines, 'config' => $this->config, 'return' => 'quantity'], __DIR__ . '/layouts') ?>
    </div>
</div>
<?php endif; ?>
