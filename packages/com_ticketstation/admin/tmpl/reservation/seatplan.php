<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

/**
 * Admin equivalent of site/tmpl/seatedevent/default.php, wired to
 * ReservationController::makeReservation()/removeSeat()/finishSeats() (admin session) instead
 * of OrderseatedController (site session). Simple seat-by-seat selection only - the multi-seat
 * "pick a price per seat" step that the frontend has for row/section tickets is out of scope.
 */

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Ticketstation\Component\Ticketstation\Administrator\Helper\SeatChart;
use Ticketstation\Component\Ticketstation\Administrator\Helper\TicketstationFunctions;

// No direct access to this file
defined('_JEXEC') or die('Restricted Access');

HTMLHelper::_('jquery.framework');

// The same scalable chart as the frontend seat picker (site assets/css/seatmap.css).
SeatChart::loadAssets();

// Which seat_sector ids are already part of THIS reservation (so they render as "mine" /
// removable, rather than as booked-by-someone-else).
$mySeats = [];

foreach ($this->summary as $row)
{
    if ($row->seat_sector)
    {
        $mySeats[(int) $row->seat_sector] = true;
    }
}

$chartOwner      = (int) $this->ticket->ticketid;

// Whether this chart has seats in the reservation (the "remove all seats" button needs them).
$hasChartSeats = false;

foreach ($this->lines as $line)
{
    if ($line->seated && $line->owner === $chartOwner)
    {
        $hasChartSeats = true;
    }
}

$chartSettings   = SeatChart::settings($chartOwner);
$chartBackground = SeatChart::background($chartSettings, $chartOwner);
$chartShapes     = SeatChart::shapes($chartSettings);
$chartCanvas     = SeatChart::canvas($chartSettings, $this->seats, $chartBackground, $chartShapes);
?>

<div class="btn-toolbar mb-3" role="toolbar">
    <a class="btn btn-danger" href="<?= Route::_('index.php?option=com_ticketstation&controller=reservation&task=cancel&' . \Joomla\CMS\Session\Session::getFormToken() . '=1') ?>">
        <span class="icon-cancel" aria-hidden="true"></span> <?= Text::_('JTOOLBAR_CANCEL') ?>
    </a>
    <a class="btn btn-primary ms-2" href="<?= Route::_('index.php?option=com_ticketstation&view=controlpanel') ?>">
        <span class="icon-home" aria-hidden="true"></span> <?= Text::_('COM_TICKETSTATION_VIEW_CPANEL_TITLE_SHORT') ?>
    </a>
    <a class="btn btn-secondary ms-2" href="<?= Route::_('index.php?option=com_ticketstation&view=reservation') ?>">
        <span class="icon-arrow-left" aria-hidden="true"></span> <?= Text::_('COM_TICKETSTATION_RESERVATION_BACK') ?>
    </a>
</div>

<style>
    .seat-element {
        cursor: pointer;
    }
    .seat-element.seat-mine {
        background-color: #FFA500 !important;
        color: #fff !important;
        border-color: #000 !important;
        cursor: pointer;
    }
    .seat-element.seat-taken {
        cursor: no-drop;
    }
    .seat-element.seat-blocked {
        cursor: pointer;
    }
</style>

<div class="card mt-3 rounded-to">
    <h3 class="card-header"><?= Text::_('COM_TICKETSTATION_RESERVATION_STEP2B_TITLE') ?></h3>
    <div class="card-body">

        <p>
            <strong><?= htmlspecialchars($this->ticket->ticketname, ENT_QUOTES, 'UTF-8') ?></strong>
            &mdash; <?= TicketstationFunctions::showprice($this->config->priceformat, $this->ticket->ticketprice, $this->config->valuta) ?>
            &mdash; <?= (int) $this->available ?> <?= Text::_('COM_TICKETSTATION_AVAILABLE') ?>
        </p>

        <div class="row">
            <div class="col-xl-8">

                <div id="ajaxMessage" class="alert alert-danger" style="display:none;"></div>

                <?php if (!empty($this->categories)) : ?>
                    <div class="mb-3" style="max-width: 400px;">
                        <label for="price-category" class="form-label"><?= Text::_('COM_TICKETSTATION_RESERVATION_PRICE_CATEGORY') ?></label>
                        <select id="price-category" class="form-select">
                            <?php foreach ($this->categories as $category) : ?>
                                <option value="<?= (int) $category->ticketid ?>"><?= htmlspecialchars($category->ticketname, ENT_QUOTES, 'UTF-8') ?> &ndash; <?= TicketstationFunctions::showprice($this->config->priceformat, $category->ticketprice, $this->config->valuta) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text"><?= Text::_('COM_TICKETSTATION_RESERVATION_PRICE_CATEGORY_DESC') ?></div>
                    </div>
                <?php endif; ?>

                <div>
                    <?= SeatChart::open($chartCanvas, $chartBackground, $chartSettings, $chartShapes, $this->seats, 'glassbox', true) ?>
                        <?php foreach ($this->seats as $row) :
                            $mine       = isset($mySeats[(int) $row->id]);
                            $lineHeight = '';

                            // A blocked seat can still be booked here (after a confirmation); it
                            // shows grey, and goes back to grey when it is removed again.
                            $blocked = (int) $row->blocked === 1;
                            $taken   = ! $mine && $row->booked > 0 && ! ($blocked && (int) $row->orderid === 0);

                            if ($taken)
                            {
                                $seatClass  = 'seat-element seat-taken';
                                $style      = 'color:#fff; border-color:#000; ' . $lineHeight;
                                $background = 'background-color:#FF0000;';
                            }
                            elseif ($blocked)
                            {
                                $seatClass  = 'seat-element seat-blocked';
                                $style      = 'color:#fff; border-color:#000; ' . $lineHeight;
                                $background = 'background-color:#888888;';
                            }
                            else
                            {
                                $seatClass  = 'seat-element';
                                $style      = 'color:#' . htmlspecialchars($row->font_color, ENT_QUOTES, 'UTF-8')
                                    . '; border-color:#' . htmlspecialchars($row->border_color, ENT_QUOTES, 'UTF-8') . '; ' . $lineHeight;
                                $bg         = $row->background_color !== '' ? '#' . htmlspecialchars($row->background_color, ENT_QUOTES, 'UTF-8') : '#e1fdda';
                                $background = 'background-color:' . $bg . ';';
                            }

                            if ($mine)
                            {
                                $seatClass .= ' seat-mine';
                            }

                            // Why it is blocked: in the seat's tooltip and in the confirmation.
                            $reason = $blocked && ! $taken ? (string) $row->block_reason : '';
                            $tip    = $reason !== ''
                                ? $row->row_name . $row->seatid . "\n" . Text::_('COM_TICKETSTATION_SEATS_BLOCKED') . ': ' . $reason
                                : '';
                            ?>
                            <div id="seat-<?= (int) $row->id ?>" class="<?= $seatClass ?>"
                                 data-mine="<?= $mine ? '1' : '0' ?>" data-taken="<?= $taken ? '1' : '0' ?>" data-blocked="<?= $blocked ? '1' : '0' ?>"
                                 <?php if ($tip !== '') : ?>
                                     data-reason="<?= htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') ?>" data-ts-tip="<?= htmlspecialchars($tip, ENT_QUOTES, 'UTF-8') ?>"
                                 <?php endif; ?>
                                 style="<?= SeatChart::seatStyle($row, $chartCanvas) . $background . $style ?>">
                                <?php if ((int) $row->type === 1) : ?>
                                    <?= htmlspecialchars($row->row_name . $row->seatid, ENT_QUOTES, 'UTF-8') ?>
                                <?php else : ?>
                                    <strong><?= htmlspecialchars($row->ticketname, ENT_QUOTES, 'UTF-8') ?></strong>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?= SeatChart::close() ?>
                </div>

            </div>

            <div class="col-xl-4">
                <h4><?= Text::_('COM_TICKETSTATION_RESERVATION_CART_TITLE') ?></h4>
                <div id="cart-list">
                    <?= LayoutHelper::render('lines', [
                        'lines'      => $this->lines,
                        'config'     => $this->config,
                        'chart'      => $chartOwner,
                        'return'     => 'seatplan',
                        'categories' => $this->categories,
                        'total'      => true,
                    ], __DIR__ . '/layouts') ?>
                </div>

                <a id="finish-seats-btn" class="btn btn-primary <?= ! $this->lines ? 'disabled' : '' ?>"
                   href="<?= Route::_('index.php?option=com_ticketstation&controller=reservation&task=finishSeats') ?>">
                    <?= Text::_('COM_TICKETSTATION_RESERVATION_CONTINUE') ?>
                </a>
                <button type="button" id="remove-all-seats-btn" class="btn btn-outline-danger ms-2"<?= $hasChartSeats ? '' : ' disabled' ?>>
                    <span class="icon-trash" aria-hidden="true"></span> <?= Text::_('COM_TICKETSTATION_RESERVATION_REMOVE_ALL_SEATS') ?>
                </button>
            </div>
        </div>

    </div>
</div>

<script>
    (function ($) {
        'use strict';

        function showMessage(msg) {
            $('#ajaxMessage').text(msg).show();
            setTimeout(function () { $('#ajaxMessage').hide(); }, 4000);
        }

        // CSRF token name/value pair for this session, sent with every write request below.
        var csrfTokenName = '<?php echo \Joomla\CMS\Session\Session::getFormToken(); ?>';

        // The reservation so far is rendered by the server (grouped per ticket type, like the
        // checkout), so it is fetched again after every change.
        function refreshLines() {
            return $.ajax({
                type: 'post',
                url: 'index.php?option=com_ticketstation&controller=reservation&task=lines&format=raw',
                data: {[csrfTokenName]: 1}
            }).done(function (html) {
                $('#cart-list').html(html);
                $('#finish-seats-btn').toggleClass('disabled', $('#reservation-lines').data('rows') < 1);
                // Only the seats of this chart can be removed here (they carry a remove-seat button)
                $('#remove-all-seats-btn').prop('disabled', $('#cart-list .remove-seat').length < 1);
            }).fail(function () {
                showMessage(<?= json_encode(Text::_('COM_TICKETSTATION_RESERVATION_SAVE_FAILED')) ?>);
            });
        }

        $(document).ready(function () {

            $('#glassbox').on('click', '.seat-element', function () {
                var $seat = $(this);

                if ($seat.data('taken') == 1) {
                    return;
                }

                // A seat that is already chosen is given back by clicking it again
                if ($seat.data('mine') == 1) {
                    removeSeat($seat.attr('id').replace('seat-', ''));
                    return;
                }

                if ($seat.data('blocked') == 1) {
                    var question = <?= json_encode(Text::_('COM_TICKETSTATION_RESERVATION_BOOK_BLOCKED_CONFIRM')) ?>;
                    var reason = $seat.attr('data-reason');

                    if (reason) {
                        question += '\n\n' + <?= json_encode(Text::_('COM_TICKETSTATION_SE_BLOCK_REASON')) ?> + ': ' + reason;
                    }

                    if (!window.confirm(question)) {
                        return;
                    }
                }

                var id = $seat.attr('id').replace('seat-', '');

                $.ajax({
                    type: 'post',
                    url: 'index.php?option=com_ticketstation&controller=reservation&task=makeReservation&format=raw',
                    data: {id: id, categoryid: $('#price-category').val() || 0, [csrfTokenName]: 1},
                    dataType: 'json'
                }).done(function (result) {
                    if (result.error === '0') {
                        $seat.addClass('seat-mine').data('mine', 1);
                        refreshLines();
                    } else {
                        showMessage(result.msg);
                    }
                }).fail(function () {
                    showMessage('<?= Text::_('COM_TICKETSTATION_RESERVATION_SAVE_FAILED') ?>');
                });
            });

            $('#cart-list').on('click', '.remove-seat', function (e) {
                e.preventDefault();

                removeSeat($(this).data('id'));
            });

            // Gives a chosen seat back: from the list of chosen seats, or by clicking the seat again.
            function removeSeat(id) {
                $.ajax({
                    type: 'post',
                    url: 'index.php?option=com_ticketstation&controller=reservation&task=removeSeat&format=raw',
                    data: {id: id, [csrfTokenName]: 1},
                    dataType: 'json'
                }).done(function (result) {
                    if (result.error === '0') {
                        $('#seat-' + id).removeClass('seat-mine').data('mine', 0);
                        refreshLines();
                    } else {
                        showMessage(result.msg);
                    }
                }).fail(function () {
                    showMessage('<?= Text::_('COM_TICKETSTATION_RESERVATION_SAVE_FAILED') ?>');
                });
            }

            // Gives all chosen seats of this chart back at once, after a confirmation.
            $('#remove-all-seats-btn').on('click', function () {
                if (!window.confirm(<?= json_encode(Text::_('COM_TICKETSTATION_RESERVATION_REMOVE_ALL_SEATS_CONFIRM')) ?>)) {
                    return;
                }

                var $button = $(this).prop('disabled', true);

                $.ajax({
                    type: 'post',
                    url: 'index.php?option=com_ticketstation&controller=reservation&task=removeSeats&format=raw',
                    data: {[csrfTokenName]: 1},
                    dataType: 'json'
                }).done(function (result) {
                    if (result.error === '0') {
                        $('.seat-element.seat-mine').each(function () {
                            // A seat of another chart in the reservation is not on this chart
                            if ($.inArray(parseInt(this.id.replace('seat-', ''), 10), result.removed) !== -1) {
                                $(this).removeClass('seat-mine').data('mine', 0);
                            }
                        });
                    } else {
                        showMessage(result.msg);
                    }
                    refreshLines();
                }).fail(function () {
                    showMessage(<?= json_encode(Text::_('COM_TICKETSTATION_RESERVATION_SAVE_FAILED')) ?>);
                    $button.prop('disabled', false);
                });
            });

            // A free seat can still be switched to another price category after it was clicked.
            $('#cart-list').on('change', '.seat-category', function () {
                $.ajax({
                    type: 'post',
                    url: 'index.php?option=com_ticketstation&controller=reservation&task=updateSeat&format=raw',
                    data: {orderid: $(this).data('orderid'), categoryid: $(this).val(), [csrfTokenName]: 1},
                    dataType: 'json'
                }).done(function (result) {
                    if (result.error !== '0') {
                        showMessage(result.msg);
                    }
                    refreshLines();
                }).fail(function () {
                    showMessage('<?= Text::_('COM_TICKETSTATION_RESERVATION_SAVE_FAILED') ?>');
                });
            });

            $('#finish-seats-btn').on('click', function (e) {
                if ($(this).hasClass('disabled')) {
                    e.preventDefault();
                }
            });

        });
    })(jQuery);
</script>
