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
use Ticketstation\Component\Ticketstation\Administrator\Helper\Date;
use Ticketstation\Component\Ticketstation\Administrator\Helper\ListControls;
use \Ticketstation\Component\Ticketstation\Administrator\Helper\TicketstationFunctions;
use Ticketstation\Component\Ticketstation\Administrator\Payment\ProviderRegistry;

// No direct access to this file
defined('_JEXEC') or die('Restricted Access');
$app = Factory::getApplication();
$document = $app->getDocument();
$document->setTitle(Text::_('COM_TICKETSTATION_VIEW_TRANSACTIONS_TITLE') . ' - ' . $app->get('sitename'));
$wa = $document->getWebAssetManager();
$wa->registerAndUseStyle('ticketstation', Uri::base() . 'components\com_ticketstation\assets\css\ticketstation.css');
?>

<form action="<?php echo Route::_('index.php?option=com_ticketstation&view=transactions'); ?>" method="post" name="adminForm" id="adminForm" >

    <div class="row">
        <div class="col-md-12">
            <div id="j-main-container" class="j-main-container">
                <?= \Ticketstation\Component\Ticketstation\Administrator\Helper\TestData::banner() ?>
                <?php $filtersOn = ListControls::anyOn([$this->filters['provider'], $this->filters['type'], $this->filters['datefrom'], $this->filters['dateto']]); ?>
                <?= ListControls::bar([
                    'search'            => $this->filters['search'],
                    'searchDescription' => 'COM_TICKETSTATION_TRANSACTIONS_SEARCH_DESC',
                    'filters'           => [
                        $this->lists['provider'],
                        $this->lists['type'],
                        ListControls::date('filter_datefrom', 'COM_TICKETSTATION_FILTER_DATE_FROM', $this->filters['datefrom']),
                        ListControls::date('filter_dateto', 'COM_TICKETSTATION_FILTER_DATE_TO', $this->filters['dateto']),
                    ],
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
                            <th scope="col"><?= ListControls::sort('COM_TICKETSTATION_DATE', 'date', $this->ordering, $this->direction, 'desc'); ?></th>
                            <th scope="col"><?= ListControls::sort('COM_TICKETSTATION_CLIENT', 'name', $this->ordering, $this->direction); ?></th>
                            <th scope="col" class="w-10 d-none d-md-table-cell"><?php echo Text::_( 'COM_TICKETSTATION_ORDERCODE' ); ?></th>
                            <th scope="col" class="w-10 d-none d-lg-table-cell"><?php echo Text::_( 'COM_TICKETSTATION_PAYMENT_TYPE' ); ?></th>
                            <th scope="col" class="w-10 d-none d-lg-table-cell"><?php echo Text::_( 'COM_TICKETSTATION_PAYMENT_PROVIDER' ); ?></th>
                            <th scope="col" class="w-10 d-none d-lg-table-cell"><?= ListControls::sort('COM_TICKETSTATION_TRANSACTION_AMOUNT', 'amount', $this->ordering, $this->direction, 'desc'); ?></th>
                        </tr>
                    </thead>

                    <?php

                    for ($i = 0, $n = count($this->items); $i < $n; $i++ ){

                        $row        = $this->items[$i];
                        $linkuser	= 'index.php?option=com_ticketstation&controller=clients&task=edit&cid='.$row->userid;
                        $linkorder	= 'index.php?option=com_ticketstation&controller=boxoffice&task=edit&cid='.$row->orderid;

                        ?>

                        <tr class="row<?php echo $i;?>">
                            <th scope="row">
                                <a href="<?php echo $linkorder; ?>" class="fw-bold"><span class="icon-edit me-1" aria-hidden="true"></span><?= $this->escape(Date::screen($row->date, $this->data->dateformat . ' ' . $this->data->time_format)); ?></a>
                                <div class="small text-muted fw-normal mt-1"><?= Text::_('COM_TICKETSTATION_PID'); ?> <?= (int) $row->pid; ?></div>
                            </th>
                            <td><a href="<?php echo $linkuser; ?>"><?php echo $this->escape($row->name); ?></a></td>
                            <td class="d-none d-md-table-cell"><a href="<?php echo $linkorder; ?>"><?php echo $row->orderid; ?></a></td>
                            <td class="small d-none d-lg-table-cell"><?= htmlspecialchars(ProviderRegistry::methodLabel(strtolower((string) $row->type), (string) ($row->provider ?? '')), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="small d-none d-lg-table-cell"><?= htmlspecialchars(ProviderRegistry::providerLabel((string) ($row->provider ?? '')), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="small d-none d-lg-table-cell"><?php echo TicketstationFunctions::showprice($this->data->priceformat ,$row->amount, $this->data->valuta); ?></td>
                        </tr>
                    <?php } ?>
                </table>
            </div>
        </div>
    </div>

    <table width="100%" align="center" class="adminlist">
        <tfoot>
        <tr>
            <td colspan="6"><div align="center"><?php echo $this->pagination->getListFooter(); ?></div></td>
        </tr>
        </tfoot>
    </table>

    <input name="option" type="hidden" value="com_ticketstation" />
    <input name="task" type="hidden" value="" />
    <input name ="controller" type="hidden" value="transactions"/>
    <?= HTMLHelper::_( 'form.token' ); ?>
</form>
