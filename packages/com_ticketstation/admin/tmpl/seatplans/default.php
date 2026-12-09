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
use Ticketstation\Component\Ticketstation\Administrator\Helper\ListControls;

// No direct access to this file
defined('_JEXEC') or die('Restricted Access');
$app = Factory::getApplication();
$document = $app->getDocument();
$document->setTitle(Text::_('COM_TICKETSTATION_VIEW_SEATPLANS_TITLE') . ' - ' . $app->get('sitename'));
$wa = $document->getWebAssetManager();
$wa->registerAndUseStyle('ticketstation', Uri::base() . 'components\com_ticketstation\assets\css\ticketstation.css');

?>

<style>
    .icon-ticket-alt:before {
        content: "\f3ff";
    }
</style>

<form action="<?php echo Route::_('index.php?option=com_ticketstation&view=seatplans'); ?>" method="post" name="adminForm" id="adminForm" class="form-inline">

    <div class="row">
        <div class="col-md-12">
            <div id="j-main-container" class="j-main-container">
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
                        <th scope="col" class="w-1 text-center"><?php echo Text::_( 'COM_TICKETSTATION_PUBLISHING_STATE' ); ?></th>
                        <th scope="col"><?= ListControls::sort('COM_TICKETSTATION_TICKETNAME', 'ticketname', $this->ordering, $this->direction); ?></th>
                        <th scope="col" class="d-none d-md-table-cell"><?= ListControls::sort('COM_TICKETSTATION_VENUE', 'venue', $this->ordering, $this->direction); ?></th>
                        <th scope="col" class="text-center"><?php echo Text::_( 'COM_TICKETSTATION_SEATCHARTS' ); ?></th>
                        <th scope="col" class="w-10"></th>
                    </tr>
                    </thead>
                    <?php

                    for ($i = 0, $n = count($this->items); $i < $n; $i++ ){

                        ## Give give $row the this->item[$i]
                        $row        = $this->items[$i];
                        $published 	= HTMLHelper::_('grid.published', $row, $i );
                        $checked    = HTMLHelper::_('grid.id', $i, $row->ticketid );
                        $link_seatchart = 'index.php?option=com_ticketstation&controller=seatplans&task=displaychart&cid=' . $row->ticketid;

                        ?>
                        <tr class="row<?= $i;?>">
                            <td class="text-center"><?php echo $checked; ?></td>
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
                                <?= $row->ticketname; ?> <small>(<?= $row->ticketcode; ?>)</small>
                            </td>
                            <td class="d-none d-md-table-cell"><?= htmlspecialchars((string) $row->venuename, ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="text-center">
                                <?= (int) $row->seats; ?>
                                <?php if ($row->sold > 0) { ?><br><small class="text-muted"><?= Text::sprintf('COM_TICKETSTATION_SEATPLANS_SOLD', (int) $row->sold); ?></small><?php } ?>
                            </td>
                            <td class="text-center">
                                <?php // On a phone only the icon: the button would not fit its text ?>
                                <a href="<?= $link_seatchart; ?>" class="btn btn-primary" title="<?= $this->escape(Text::_('COM_TICKETSTATION_SEATPLAN_EDIT')); ?>">
                                    <span class="icon-edit d-md-none" aria-hidden="true"></span>
                                    <span class="d-none d-md-inline"><?= Text::_( 'COM_TICKETSTATION_SEATPLAN_EDIT' ); ?></span>
                                    <span class="visually-hidden d-md-none"><?= Text::_( 'COM_TICKETSTATION_SEATPLAN_EDIT' ); ?></span>
                                </a>
                            </td>
                        </tr>
                    <?php }  ?>
                </table>

                <?= $this->pagination->getListFooter(); ?>
            </div>
        </div>
    </div>


    <input name = "option" type="hidden" value="com_ticketstation" />
    <input name = "controller" type="hidden" value="seatplans"/>
    <input name = "task" type="hidden" value="" />
    <input name = "boxchecked" type="hidden" value="0"/>
    <?= HTMLHelper::_( 'form.token' ); ?>

</form>