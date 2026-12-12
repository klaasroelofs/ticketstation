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
use Ticketstation\Component\Ticketstation\Administrator\Button\SaleStateButton;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Date;
use Ticketstation\Component\Ticketstation\Administrator\Helper\DemoData;
use Ticketstation\Component\Ticketstation\Administrator\Helper\ListControls;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Ticketstarter;

// No direct access to this file
defined('_JEXEC') or die('Restricted Access');

// The publish dates count only while the automatic tasks run (pending and expired icons).
$datesCount = Ticketstarter::datesCount();
$stateFormat = $this->config->dateformat . ' ' . $this->config->time_format;

// Rows that belong to the example data get a badge.
$demo = array_flip(DemoData::ids(DemoData::EVENT));
$app = Factory::getApplication();
$document = $app->getDocument();
$document->setTitle(Text::_('COM_TICKETSTATION_VIEW_EVENTS_TITLE') . ' - ' . $app->get('sitename'));
$wa = $document->getWebAssetManager();
$wa->registerAndUseStyle('ticketstation', Uri::base() . 'components\com_ticketstation\assets\css\ticketstation.css');

for ($i = 0; $i < count($this->sold); $i++)
{
    $row = $this->sold[$i];
    $sold_tickets[$row->eventid] = $row->soldtickets;
}

$pending_tickets = array();

for ($i = 0; $i < count($this->pending); $i++)
{
    $row = $this->pending[$i];
    $pending_tickets[$row->eventid] = $row->pending_tickets;
}

$added_tickets = array();

for ($i = 0; $i < count($this->added); $i++)
{
    $row = $this->added[$i];
    $added_tickets[$row->eventid] = $row->total;
}

$unfinished_orders = array();

for ($i = 0; $i < count($this->unfinished); $i++)
{
    $row = $this->unfinished[$i];
    $unfinished_orders[$row->eventid] = $row->unfinished_orders;
}
?>

<form action="<?php echo Route::_('index.php?option=com_ticketstation&view=Events'); ?>" method="post" name="adminForm" id="adminForm">

    <div class="row">
        <div class="col-md-12">
            <div id="j-main-container" class="j-main-container">
                <?= \Ticketstation\Component\Ticketstation\Administrator\Helper\TestData::banner() ?>

                <?= ListControls::bar([
                    'search'            => $this->filters['search'],
                    'searchDescription' => 'COM_TICKETSTATION_EVENTS_SEARCH_DESC',
                    'filters'           => [$this->lists['state'], $this->lists['period']],
                    'active'            => ListControls::anyOn([$this->filters['state'], $this->filters['period']]),
                    'ordering'          => $this->lists['ordering'],
                    'limit'             => $this->lists['limit'],
                ]); ?>

                <?php if (!$this->items && ($this->filters['search'] !== '' || ListControls::anyOn([$this->filters['state'], $this->filters['period']]))) { ?>
                    <div class="alert alert-info"><?= Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?></div>
                <?php } ?>

                <table class="table itemList">
                    <thead>
                        <tr>
                            <td class="w-1 text-center">
                                <input class="form-check-input" type="checkbox" name="checkall-toggle" value="" title="<?= Text::_('JGLOBAL_CHECK_ALL'); ?>" onclick="Joomla.checkAll(this)">
                            </td>
                            <th scope="col" class="w-1 text-center"><?php echo Text::_( 'COM_TICKETSTATION_PUBLISHING_STATE' ); ?></th>
                            <th scope="col" class="w-15"><?= ListControls::sort('COM_TICKETSTATION_EVENTNAME', 'eventname', $this->ordering, $this->direction); ?></th>
                            <th scope="col" class="w-10"><?= ListControls::sort('COM_TICKETSTATION_EVENTDATE', 'eventdate', $this->ordering, $this->direction, 'desc'); ?></th>
                            <th scope="col" class="w-1 d-none d-md-table-cell text-center"><?php echo Text::_( 'COM_TICKETSTATION_EVENT_AUTO_PUBLISH_TICKETS' ); ?></th>
                            <th scope="col" class="w-6 d-none d-md-table-cell text-center"><?php echo Text::_( 'COM_TICKETSTATION_EVENT_AUTO_DATE_PUBLISH' ); ?></th>
                            <th scope="col" class="w-6 d-none d-md-table-cell text-center"><?php echo Text::_( 'COM_TICKETSTATION_EVENT_AUTO_DATE_UNPUBLISH' ); ?></th>
                            <th scope="col" class="w-3 d-none d-lg-table-cell text-center"><?php echo Text::_( 'COM_TICKETSTATION_EVENT_ADDED_TICKETS' ); ?></th>
                            <th scope="col" class="w-3 d-none d-lg-table-cell text-center"><?php echo Text::_( 'COM_TICKETSTATION_EVENT_SOLD_TICKETS' ); ?></th>
                            <th scope="col" class="w-3 d-none d-lg-table-cell text-center"><?php echo Text::_( 'COM_TICKETSTATION_EVENT_PENDING_TICKETS' ); ?></th>
                            <th scope="col" class="w-3 d-none d-lg-table-cell text-center"><?php echo Text::_( 'COM_TICKETSTATION_EVENT_AVAILABLE_TICKETS' ); ?></th>
                            <th scope="col" class="w-3 d-none d-lg-table-cell text-center"><?php echo Text::_( 'COM_TICKETSTATION_EVENT_UNFINISHED_TICKETS' ); ?></th>
                        </tr>
                    </thead>
                    <?php

                    for ($i = 0, $n = count($this->items); $i < $n; $i++)
                    {

                        ## Give give $row the this->item[$i]
                        $row        = $this->items[$i];
                        $published  = HTMLHelper::_('grid.published', $row, $i);
                        $checked    = HTMLHelper::_('grid.id', $i, $row->eventid);
                        $link       = 'index.php?option=com_ticketstation&view=event&layout=edit&cid=' . $row->eventid;

                        $addedtickets = isset($added_tickets['' . $row->eventid . '']) ? $added_tickets['' . $row->eventid . ''] : 0;
                        $soldtickets = isset($sold_tickets['' . $row->eventid . '']) ? $sold_tickets['' . $row->eventid . ''] : 0;
                        $pendingtickets = isset($pending_tickets['' . $row->eventid . '']) ? $pending_tickets['' . $row->eventid . ''] : 0;

                        $available_tickets = $addedtickets - ($soldtickets + $pendingtickets);
                        $check_tickets = isset($unfinished_orders['' . $row->eventid . '']) ? $unfinished_orders['' . $row->eventid . ''] : 0;

                        $class_unfinished = null;

                        if($check_tickets <= 5)
                        {
                            $class_unfinished = '';
                        }
                        else if($check_tickets > 5 && $check_tickets < 25)
                        {
                            $class_unfinished = ' label badge bg-warning';
                        }
                        else
                        {
                            $class_unfinished = ' label badge bg-danger';
                        }

                        ?>
                        <tr class="row<?= $i;?>">
                            <td class="text-center"><?php echo $checked; ?></td>
                            <td class="text-center">
                                <?php
                                $options = [
                                    'id' => 'state-' . $row->eventid
                                ];
                                // The admin's choice, as in Joomla's article list: published, but pending
                                // before the publish date and published, but expired after the unpublish date.
                                $byDates = $datesCount && (int) $row->automatic_change_state === 1;
                                echo (new SaleStateButton)->renderSale((int) $row->state, $i, $options,
                                    $byDates ? $row->startdate : null,
                                    $byDates ? $row->closingdate : null, $stateFormat);
                                ?>
                            </td>
                            <td>
                                <a href="<?php echo $link; ?>"><?php echo $row->eventname; ?></a> <small>(<?= $row->eventcode; ?>)</small><?php if (isset($demo[(int) $row->eventid])) { ?> <span class="badge bg-info" title="<?= $this->escape(Text::_('COM_TICKETSTATION_DEMO_BADGE_DESC')); ?>"><?= Text::_('COM_TICKETSTATION_DEMO_BADGE'); ?></span><?php } ?>
                            </td>
                            <td>
                                <?php echo Date::display($row->eventdate, $this->config->dateformat); ?>
                            </td>
                            <td class="small d-none d-md-table-cell text-center">
                                <?php if($row->automatic_change_state == 1)
                                { ?>
                                    <span class="label badge bg-success"><?= Text::_('COM_TICKETSTATION_AUTOMATIC'); ?></span>
                                <?php }
                                else
                                { ?>
                                    <span class="label badge bg-danger"><?= Text::_('COM_TICKETSTATION_MANUAL'); ?></span>
                                <?php } ?>
                            </td>
                            <td class="small d-none d-md-table-cell text-center">
                                <?php if($row->automatic_change_state == 1)
                                {
                                    echo Date::display($row->startdate, $this->config->dateformat . ' ' . $this->config->time_format);
                                } ?>
                            </td>
                            <td class="small d-none d-md-table-cell text-center">
                                <?php if($row->automatic_change_state == 1)
                                {
                                    echo Date::display($row->closingdate, $this->config->dateformat . ' ' . $this->config->time_format);
                                } ?>
                            </td>
                            <td class="small d-none d-lg-table-cell text-center">
                                <?= isset($added_tickets['' . $row->eventid . '']) ? $added_tickets['' . $row->eventid . ''] : 0; ?>
                            </td>
                            <td class="small d-none d-lg-table-cell text-center">
                                <?= isset($sold_tickets['' . $row->eventid . '']) ? $sold_tickets['' . $row->eventid . ''] : 0; ?>
                            </td>
                            <td class="small d-none d-lg-table-cell text-center">
                                <?= isset($pending_tickets['' . $row->eventid . '']) ? $pending_tickets['' . $row->eventid . ''] : 0; ?>
                            </td>
                            <td class="small d-none d-lg-table-cell text-center">
                                <?= isset($available_tickets) ? $available_tickets : 0; ?>
                            </td>
                            <td class="small d-none d-lg-table-cell text-center<?=$class_unfinished;?>">
                                <?= isset($unfinished_orders['' . $row->eventid . '']) ? $unfinished_orders['' . $row->eventid . ''] : 0; ?>
                            </td>
                        </tr>
                    <?php } ?>
                </table>

                <?= $this->pagination->getListFooter(); ?>
            </div>
        </div>
    </div>

    <input name="option" type="hidden" value="com_ticketstation"/>
    <input name="controller" type="hidden" value="events"/>
    <input name="task" type="hidden" value=""/>
    <input name="boxchecked" type="hidden" value="0"/>
    <?= HTMLHelper::_( 'form.token' ); ?>

</form>
