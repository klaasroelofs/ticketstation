<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Date;
use Ticketstation\Component\Ticketstation\Administrator\Helper\ListControls;

// No direct access to this file
defined('_JEXEC') or die('Restricted Access');
$app = Factory::getApplication();
$document = $app->getDocument();
$document->setTitle(Text::_('COM_TICKETSTATION_WAITINGLIST') . ' - ' . $app->get('sitename'));
$wa = $document->getWebAssetManager();
$wa->registerAndUseStyle('ticketstation', Uri::base() . 'components\com_ticketstation\assets\css\ticketstation.css');
?>

<form action="<?php echo Route::_('index.php?option=com_ticketstation&view=waitinglist'); ?>" method="post" name="adminForm" id="adminForm">

    <div class="row">
        <div class="col-md-12">
            <div id="j-main-container" class="j-main-container">
                <?= \Ticketstation\Component\Ticketstation\Administrator\Helper\TestData::banner() ?>
                <?php if (empty((new \Ticketstation\Component\Ticketstation\Administrator\Helper\Config)->get()->show_waitinglist)) { ?>
                    <div class="alert alert-warning"><?= Text::sprintf('COM_TICKETSTATION_WAITINGLIST_SYSTEM_OFF', Route::_('index.php?option=com_ticketstation&view=configuration')); ?></div>
                <?php } ?>
                <?php $filtersOn = ListControls::anyOn([$this->filters['event'], $this->filters['ticket'], $this->filters['confirmed']]); ?>
                <?= ListControls::bar([
                    'search'            => $this->filters['search'],
                    'searchDescription' => 'COM_TICKETSTATION_WAITINGLIST_SEARCH_DESC',
                    'filters'           => [$this->lists['event'], $this->lists['ticket'], $this->lists['confirmed']],
                    'active'            => $filtersOn,
                    'ordering'          => $this->lists['ordering'],
                    'limit'             => $this->lists['limit'],
                ]); ?>

                <table class="table itemList">
                    <thead>
                        <tr>
                            <td class="w-1 text-center">
                                <input class="form-check-input" type="checkbox" name="checkall-toggle" value="" title="<?= Text::_('JGLOBAL_CHECK_ALL'); ?>" onclick="Joomla.checkAll(this)">
                            </td>
                            <th scope="col" class="w-10"><?= ListControls::sort('COM_TICKETSTATION_EVENT', 'eventname', $this->ordering, $this->direction); ?></th>
                            <th scope="col" class="w-10"><?php echo Text::_( 'COM_TICKETSTATION_TICKET' ); ?></th>
                            <th scope="col" class="w-10"><?= ListControls::sort('COM_TICKETSTATION_CLIENT', 'name', $this->ordering, $this->direction); ?></th>
                            <th scope="col" class="w-5 d-none d-lg-table-cell text-center"><?php echo Text::_( 'COM_TICKETSTATION_WAITINGLIST_ORDER' ); ?></th>
                            <th scope="col" class="w-3 text-center"><?php echo Text::_( 'COM_TICKETSTATION_CONFIRMED' ); ?></th>
                            <th scope="col" class="w-6 d-none d-lg-table-cell text-center"><?= ListControls::sort('COM_TICKETSTATION_COUPON_ADDED', 'date_added', $this->ordering, $this->direction); ?></th>
                        </tr>
                    </thead>
                    <?php if (count($this->items) == 0) { ?>
                        <tr>
                            <td colspan="7" class="text-center"><?= Text::_($this->filters['search'] !== '' || $filtersOn ? 'JGLOBAL_NO_MATCHING_RESULTS' : 'COM_TICKETSTATION_NO_ITEMS_FOUND'); ?></td>
                        </tr>
                    <?php } ?>
                    <?php

                    for ($i = 0, $n = count($this->items); $i < $n; $i++ ){

                        $row     = $this->items[$i];
                        $checked = HTMLHelper::_('grid.id', $i, $row->id);

                        if ($row->client_name != '') {
                            $client = trim($row->client_name);
                        } else {
                            $client = Text::_( 'COM_TICKETSTATION_WAITINGLIST_NO_CLIENT_YET' ) . ' - ' . $row->ip_address;
                        }

                        ?>
                        <tr class="row<?= $i;?>">
                            <td class="text-center"><?php echo $checked; ?></td>
                            <td><?php echo htmlspecialchars($row->eventname, ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars($row->ticketname, ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars($client, ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="d-none d-lg-table-cell text-center"><?php echo (int) $row->ordercode; ?></td>
                            <td class="text-center">
                                <?php if ($row->confirmed == 1) { ?>
                                    <span class="badge bg-success"><?php echo Text::_( 'JYES' ); ?></span>
                                <?php } else { ?>
                                    <span class="badge bg-warning"><?php echo Text::_( 'JNO' ); ?></span>
                                <?php } ?>
                            </td>
                            <td class="small d-none d-lg-table-cell text-center"><?php echo Date::screen($row->date_added, $this->config->dateformat . ' H:i'); ?></td>
                        </tr>
                    <?php }  ?>
                </table>

                <?= $this->pagination->getListFooter(); ?>
            </div>
        </div>
    </div>

    <input name = "option" type="hidden" value="com_ticketstation" />
    <input name = "controller" type="hidden" value="waitinglist"/>
    <input name = "task" type="hidden" value="" />
    <input name = "boxchecked" type="hidden" value="0"/>
    <?= HTMLHelper::_( 'form.token' ); ?>
</form>
