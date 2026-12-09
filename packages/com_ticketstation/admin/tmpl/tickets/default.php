<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

use \Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Button\PublishedButton;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Availability;
use Ticketstation\Component\Ticketstation\Administrator\Helper\TicketstationFunctions;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Date;
use Ticketstation\Component\Ticketstation\Administrator\Helper\ListControls;


// No direct access to this file
defined('_JEXEC') or die('Restricted Access');
$app = Factory::getApplication();
$document = $app->getDocument();
$document->setTitle(Text::_('COM_TICKETSTATION_VIEW_TICKETS_TITLE') . ' - ' . $app->get('sitename'));
$wa = $document->getWebAssetManager();
$wa->registerAndUseStyle('ticketstation', Uri::base() . 'components\com_ticketstation\assets\css\ticketstation.css');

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
                            echo (new PublishedButton)->render((int) $row->published, $i, $options);
                            ?>
                        </td>
                        <td>
                            <strong><?= $row->eventname; ?></strong><br />
                            <a href="<?= $link;?>"> <?= $row->ticketname; ?></a> <small>(<?= $row->ticketcode; ?>)</small>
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
                            <?= TicketstationFunctions::showprice($this->config->priceformat ,$row->ticketprice, $this->config->valuta); ?>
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
                        <?php

                        for ($i2 = 0, $n2 = count($this->childs); $i2 < $n2; $i2++ ){

                        ## Give give $row the this->item[$i]
                        $second     = $this->childs[$i2];
                        $publishing = HTMLHelper::_('grid.published', $second, $i2 );
                        $checking   = HTMLHelper::_('grid.id', 1000 + $i2, $second->ticketid );
                        $link       = 'index.php?option=com_ticketstation&controller=tickets&task=edit&cid='.$second->ticketid;

                        $start_time = date ($this->config->time_format, strtotime($second->startdate));

                        if ($row->ticketid == $second->parent) { ?>
                        <tr class="row<?= $i;?>.<?= $i2;?>">
                            <td class="text-center"><?= $checking; ?></td>
                            <td class="text-center">
                                <?php
                                $options = [
                                    'id' => 'state-' . $second->ticketid
                                ];
                                echo (new PublishedButton)->render((int) $second->published, 1000 + $i2, $options);
                                ?>
                            </td>
                            <td>
                                <strong><?= $row->eventname; ?></strong><br />
                                <?= $row->ticketname; ?><br />
                                <span class="d-inline-block ms-3">&ndash; <a href="<?= $link;?>"><?= $second->ticketname; ?></a> <small>(<?= $second->ticketcode; ?>)</small></span>
                            </td>
                            <td class="d-none d-md-table-cell">
                                <?= Date::display($second->startdate, $this->config->dateformat); ?>
                            </td>
                            <td class="d-none d-lg-table-cell">
                                <?= $start_time; ?>
                            </td>
                            <td class="d-none d-lg-table-cell">
                                <?= $second->venue; ?> - <?= $second->city; ?>
                            </td>
                            <td class="d-none d-lg-table-cell text-center">
                                <?= TicketstationFunctions::showprice($this->config->priceformat, $second->ticketprice, $this->config->valuta); ?>
                            </td>
                            <td class="d-none d-lg-table-cell">
                            </td>
                            <td class="text-center">
                                <?php $variant = Availability::forVariant((int) $second->ticketid); ?>
                                <?= $availabilityBadge($variant); ?>
                                <?php if ($variant->shared) { ?>
                                    <span title="<?= Text::_( 'COM_TICKETSTATION_USING_PARENT_COUNTER' ); ?>" class="fa fa-arrow-up ms-1" ></span>
                                <?php } ?>
                            </td>
                            <td class="small d-none d-lg-table-cell text-center">
                            </td>
                        </tr>
                        <?php } ?>
                        <?php } ?>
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
