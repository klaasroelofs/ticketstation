<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

use \Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Availability;
use Ticketstation\Component\Ticketstation\Administrator\Helper\TicketstationFunctions;
use Ticketstation\Component\Ticketstation\Administrator\Button\SaleStateButton;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Date;
use Ticketstation\Component\Ticketstation\Administrator\Helper\DemoData;
use Ticketstation\Component\Ticketstation\Administrator\Helper\TicketCategories;
use Ticketstation\Component\Ticketstation\Administrator\Helper\ListControls;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Ticketstarter;


// No direct access to this file
defined('_JEXEC') or die('Restricted Access');

// The publish dates count only while the automatic tasks run (pending and expired icons).
$datesCount = Ticketstarter::datesCount();
$stateFormat = $this->config->dateformat . ' ' . $this->config->time_format;

// Rows that belong to the example data get a badge.
$demo = array_flip(DemoData::ids(DemoData::TICKET));
$app = Factory::getApplication();
$document = $app->getDocument();
$document->setTitle(Text::_('COM_TICKETSTATION_VIEW_TICKETS_TITLE') . ' - ' . $app->get('sitename'));
$wa = $document->getWebAssetManager();
$wa->registerAndUseStyle('ticketstation', Uri::base() . 'components\com_ticketstation\assets\css\ticketstation.css');

## Child tickets the update to 2.45.0 aligned with their parent, marked until they are saved.
$aligned = TicketCategories::aligned();

## The price categories and sections of each parent, managed on the parent's tab; they are no
## rows of their own in this list.
$categories = [];

foreach ($this->childs as $child) {
    if ((int) $child->parent > 0) {
        $categories[(int) $child->parent][] = $child;
    }
}

## Tickets left / capacity as a coloured badge (see Availability).
$availabilityBadge = function (object $availability) {
    // The colour follows the share still available, with the same thresholds as the frontend.
    $percentage = ($availability->capacity > 0)
        ? round((($availability->available / $availability->capacity) * 100), 0)
        : 0;
    $class = $percentage < 11 ? 'bg-danger' : ($percentage < 26 ? 'bg-warning' : 'bg-success');

    return '<span class="badge ' . $class . '">' . (int) $availability->available . ' / ' . (int) $availability->capacity . '</span>';
};
?>

<form action="<?= Route::_('index.php?option=com_ticketstation&view=Tickets'); ?>" method="post" name="adminForm" id="adminForm">
    <div class="row">
        <div class="col-md-12">
            <div id="j-main-container" class="j-main-container">
                <?= \Ticketstation\Component\Ticketstation\Administrator\Helper\TestData::banner() ?>
                <?php $filtersOn = ListControls::anyOn([$this->filters['state'], $this->filters['event'], $this->filters['venue']]); ?>
                <?= ListControls::bar([
                    'search'            => $this->filters['search'],
                    'searchDescription' => 'COM_TICKETSTATION_TICKETS_SEARCH_DESC',
                    'filters'           => [$this->lists['state'], $this->lists['event'], $this->lists['venue']],
                    'active'            => $filtersOn,
                    'ordering'          => $this->lists['ordering'],
                    'limit'             => $this->lists['limit'],
                ]); ?>

                <?php if (!$this->items && ($this->filters['search'] !== '' || $filtersOn)) { ?>
                    <div class="alert alert-info"><?= Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?></div>
                <?php } ?>
                <table class="table itemList">
                    <thead>
                        <tr>
                            <td class="w-1 text-center">
                                <input class="form-check-input" type="checkbox" name="checkall-toggle" value="" title="<?= Text::_('JGLOBAL_CHECK_ALL'); ?>" onclick="Joomla.checkAll(this)">
                            </td>
                            <th scope="col" class="w-1 text-center"><?= Text::_( 'COM_TICKETSTATION_PUBLISHING_STATE' ); ?></th>
                            <th scope="col" class="w-15"><?= ListControls::sort('COM_TICKETSTATION_TICKETNAME', 'ticketname', $this->ordering, $this->direction); ?></th>
                            <th scope="col" class="w-10 d-none d-md-table-cell"><?= ListControls::sort('COM_TICKETSTATION_DATE', 'startdate', $this->ordering, $this->direction, 'desc'); ?></th>
                            <th scope="col" class="w-6 d-none d-lg-table-cell"><?= Text::_( 'COM_TICKETSTATION_START_EVENT' ); ?></th>
                            <th scope="col" class="w-10 d-none d-lg-table-cell"><?= ListControls::sort('COM_TICKETSTATION_VENUE', 'venue', $this->ordering, $this->direction); ?></th>
                            <th scope="col" class="w-10 d-none d-lg-table-cell text-center"><?= ListControls::sort('COM_TICKETSTATION_PRICE', 'ticketprice', $this->ordering, $this->direction, 'desc'); ?></th>
                            <th scope="col" class="w-1 d-none d-lg-table-cell text-center"></th>
                            <th scope="col" class="w-1 text-center"><?= Text::_( 'COM_TICKETSTATION_AVAILABLE' ); ?></th>
                            <th scope="col" class="w-1 d-none d-lg-table-cell text-center"><?= Text::_( 'COM_TICKETSTATION_SALESSTOP' ); ?></th>
                        </tr>
                    </thead>
                    <?php

                    for ($i = 0, $n = count($this->items); $i < $n; $i++ ){

                    ## Give give $row the this->item[$i]
                    $row        = $this->items[$i];
                    $published  = HTMLHelper::_('grid.published', $row, $i);
                    $checked    = HTMLHelper::_('grid.id', $i, $row->ticketid );
                    $link       = 'index.php?option=com_ticketstation&controller=tickets&task=edit&cid='.$row->ticketid;
                    $charts     = 'index.php?option=com_ticketstation&controller=seatplans&task=displaychart&cid='.$row->ticketid;

                    ## The same figure the storefront shows: for a parent with child tickets the total
                    ## over all published variants, for a seated ticket the free seats.
                    $availability = Availability::summary((int) $row->ticketid);

                    $start_time = Date::display($row->startdate, $this->config->time_format);

                    ?>
                    <tr class="row<?= $i;?>">
                        <td class="text-center"><?= $checked; ?></td>
                        <td class="text-center">
                            <?php
                            $options = [
                                'id' => 'state-' . $row->ticketid
                            ];
                            // The admin's choice, as in Joomla's article list: published, but pending
                            // before the publish date and published, but expired after the sales stop or end.
                            echo (new SaleStateButton)->renderSale((int) $row->state, $i, $options,
                                $datesCount && (int) $row->use_auto_publish === 1 ? $row->publish_date_time : null,
                                $datesCount ? Ticketstarter::ticketEnd($row) : null, $stateFormat);
                            ?>
                        </td>
                        <td>
                            <strong><?= $row->eventname; ?></strong><br />
                            <a href="<?= $link;?>"> <?= $row->ticketname; ?></a> <small>(<?= $row->ticketcode; ?>)</small><?php if (isset($demo[(int) $row->ticketid])) { ?> <span class="badge bg-info" title="<?= $this->escape(Text::_('COM_TICKETSTATION_DEMO_BADGE_DESC')); ?>"><?= Text::_('COM_TICKETSTATION_DEMO_BADGE'); ?></span><?php } ?>
                            <?php $own = $categories[(int) $row->ticketid] ?? []; ?>
                            <?php if ($own) { ?>
                                <div class="small text-muted">
                                    <span class="fa fa-sitemap me-1" aria-hidden="true"></span><?= Text::plural('COM_TICKETSTATION_TICKET_N_CATEGORIES', count($own)); ?>:
                                    <?= implode(', ', array_map(function ($child) {
                                        $name = $this->escape($child->ticketname);

                                        // Switched off: shown, but struck through
                                        return (int) $child->active === 1 ? $name : '<del title="' . $this->escape(Text::_('COM_TICKETSTATION_CATEGORY_OFF')) . '">' . $name . '</del>';
                                    }, $own)); ?>
                                </div>
                                <?php if (array_intersect_key($aligned, array_flip(array_map(fn ($child) => (int) $child->ticketid, $own)))) { ?>
                                    <span class="badge bg-warning text-dark"><?= Text::_('COM_TICKETSTATION_CATEGORY_ALIGNED_BADGE'); ?></span>
                                <?php } ?>
                            <?php } ?>
                        </td>
                        <td class="d-none d-md-table-cell">
                            <?= Date::display($row->startdate, $this->config->dateformat); ?>
                        </td>
                        <td class="d-none d-lg-table-cell">
                            <?= $start_time; ?>
                        </td>
                        <td class="d-none d-lg-table-cell">
                            <?= $row->venue; ?> - <?= $row->city; ?>
                        </td>
                        <td class="d-none d-lg-table-cell text-center">
                            <?php
                            // With categories the range of their prices, the parent's own price isn't sold
                            $prices = array_map(fn ($child) => (float) $child->ticketprice, array_filter($own, fn ($child) => (int) $child->active === 1));
                            $show   = fn ($price) => TicketstationFunctions::showprice($this->config->priceformat, $price, $this->config->valuta);

                            if (!$own) {
                                echo $show($row->ticketprice);
                            } elseif ($prices) {
                                echo min($prices) === max($prices) ? $show(min($prices)) : $show(min($prices)) . ' &ndash; ' . $show(max($prices));
                            }
                            ?>
                        </td>
                        <td class="d-none d-lg-table-cell text-center">
                            <?php if ($row->show_seatplans == 1) { ?>
                                <a href="<?= $charts; ?>" title="<?= $row->ticketname; ?>" class="btn btn-primary">
                                    <?= Text::_( 'COM_TICKETSTATION_SEATCHARTS' ); ?>
                                </a>
                            <?php } ?>
                        </td>
                        <td class="text-center">
                            <div><?= $availabilityBadge($availability); ?></div>
                        </td>
                        <td class="d-none d-lg-table-cell text-center">
                            <?php  if ($row->use_sale_stop == 1){ ?>
                                <span class="badge badge bg-success" title="<?= Text::_( 'COM_TICKETSTATION_SALESSTOP_TURNED_ON' ); ?> <?= date ($this->config->dateformat.' '.$this->config->time_format, strtotime($row->sale_stop)); ?>">
                                    <?= Text::_('COM_TICKETSTATION_YES'); ?>
                                </span>
                            <?php }else{ ?>
                                <span class="badge badge bg-danger" title="<?= Text::_( 'COM_TICKETSTATION_SALESSTOP_TURNED_OFF' ); ?>">
                                    <?= Text::_('COM_TICKETSTATION_NO'); ?>
                                </span>
                            <?php } ?>
                        </td>
                    </tr>
                    <?php } ?>
                </table>
            </div>
        </div>
    </div>

    <table width="100%" align="center" class="adminlist">
        <tfoot>
        <tr>
            <td colspan="7"><div align="center"><?= $this->pagination->getListFooter(); ?></div></td>
        </tr>
        </tfoot>
    </table>

    <input name="option" type="hidden" value="com_ticketstation"/>
    <input name="controller" type="hidden" value="tickets"/>
    <input name="task" type="hidden" value=""/>
    <input name="boxchecked" type="hidden" value="0"/>
    <?= HTMLHelper::_( 'form.token' ); ?>

</form>
