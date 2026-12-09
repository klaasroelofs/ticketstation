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
$document->setTitle(Text::_('COM_TICKETSTATION_VIEW_CUSTOMER_TITLE') . ' - ' . $app->get('sitename'));
$wa = $document->getWebAssetManager();
$wa->registerAndUseStyle('ticketstation', Uri::base() . 'components\com_ticketstation\assets\css\ticketstation.css');

?>

<form action="<?php echo Route::_('index.php?option=com_ticketstation&view=clients'); ?>" method="post" name="adminForm" id="adminForm">

    <div class="row">
        <div class="col-md-12">
            <div id="j-main-container" class="j-main-container">
                <?= \Ticketstation\Component\Ticketstation\Administrator\Helper\TestData::banner() ?>

                <?php $filtersOn = ListControls::anyOn([$this->filters['state']]); ?>
                <?= ListControls::bar([
                    'search'            => $this->filters['search'],
                    'searchDescription' => 'COM_TICKETSTATION_CLIENTS_SEARCH_DESC',
                    'filters'           => [$this->lists['state']],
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
                            <th scope="col" class="w-3 d-none d-lg-table-cell text-center"><?= ListControls::sort('COM_TICKETSTATION_CLIENTID', 'clientid', $this->ordering, $this->direction); ?></th>
                            <th scope="col"><?= ListControls::sort('COM_TICKETSTATION_CUSTOMER_NAME', 'name', $this->ordering, $this->direction); ?></th>
                            <th scope="col" class="d-none d-lg-table-cell"><?php echo Text::_( 'COM_TICKETSTATION_PHONENUMBER' ); ?></th>
                            <th scope="col" class="d-none d-md-table-cell"><?= ListControls::sort('COM_TICKETSTATION_EMAILADDRESS', 'emailaddress', $this->ordering, $this->direction); ?></th>
                        </tr>
                    </thead>
                    <?php

                    for ($i = 0, $n = count($this->items); $i < $n; $i++ ) {

                        ## Give give $row the this->item[$i]
                        $row        = $this->items[$i];
                        $checked    = HTMLHelper::_('grid.id', $i, $row->clientid );
                        $link 		= 'index.php?option=com_ticketstation&controller=clients&task=edit&cid='.$row->clientid;

                        ?>
                        <tr class="row<?php echo $i;?>">
                            <td class="text-center"><?php echo $checked; ?></td>
                            <td class="text-center">
                                <?php
                                $options = [
                                    'id' => 'state-' . $row->clientid
                                ];
                                echo (new PublishedButton)->render((int) $row->published, $i, $options);
                                ?>
                            </td>
                            <td class="d-none d-lg-table-cell"><?php echo $row->clientid; ?></td>
                            <td><a href="<?php echo $link; ?>"><?php echo $this->escape($row->name); ?></a></td>
                            <td class="small d-none d-lg-table-cell"><?php echo $row->phonenumber; ?></td>
                            <td class="small d-none d-md-table-cell"><?php echo $row->emailaddress; ?></td>
                        </tr>
                    <?php } ?>
                </table>
            </div>
        </div>
    </div>

    <table width="100%" align="center" class="adminlist">
        <tfoot>
        <tr>
            <td colspan="7"><div align="center"><?php echo $this->pagination->getListFooter(); ?></div></td>
        </tr>
        </tfoot>
    </table>

    <input name = "option" type="hidden" value="com_ticketstation" />
    <input name = "controller" type="hidden" value="clients"/>
    <input name = "task" type="hidden" value="" />
    <input name = "boxchecked" type="hidden" value="0"/>
    <?= HTMLHelper::_( 'form.token' ); ?>

</form>