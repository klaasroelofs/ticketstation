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
use Ticketstation\Component\Ticketstation\Administrator\Helper\Price;
use Ticketstation\Component\Ticketstation\Administrator\Helper\EarlyAccess;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Date;
use Ticketstation\Component\Ticketstation\Administrator\Helper\ListControls;

// No direct access to this file
defined('_JEXEC') or die('Restricted Access');
$app = Factory::getApplication();
$document = $app->getDocument();
$document->setTitle(Text::_('COM_TICKETSTATION_COUPONS') . ' - ' . $app->get('sitename'));
$wa = $document->getWebAssetManager();
$wa->registerAndUseStyle('ticketstation', Uri::base() . 'components\com_ticketstation\assets\css\ticketstation.css');
?>

<form action="<?php echo Route::_('index.php?option=com_ticketstation&view=coupons'); ?>" method="post" name="adminForm" id="adminForm">

    <div class="row">
        <div class="col-md-12">
            <div id="j-main-container" class="j-main-container">
                <?php if (empty((new \Ticketstation\Component\Ticketstation\Administrator\Helper\Config)->get()->use_coupons)) { ?>
                    <div class="alert alert-warning"><?= Text::sprintf('COM_TICKETSTATION_COUPONS_SYSTEM_OFF', Route::_('index.php?option=com_ticketstation&view=configuration')); ?></div>
                <?php } ?>
                <?php $filtersOn = ListControls::anyOn([$this->filters['state'], $this->filters['validity'], $this->filters['kind']]); ?>
                <?= ListControls::bar([
                    'search'            => $this->filters['search'],
                    'searchDescription' => 'COM_TICKETSTATION_COUPONS_SEARCH_DESC',
                    'filters'           => [$this->lists['state'], $this->lists['validity'], $this->lists['kind']],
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
                            <th scope="col"><?= ListControls::sort('COM_TICKETSTATION_COUPON_NAME', 'coupon_name', $this->ordering, $this->direction); ?></th>
                            <th scope="col"><?= ListControls::sort('COM_TICKETSTATION_COUPON_CODE', 'coupon_code', $this->ordering, $this->direction); ?></th>
                            <th scope="col" class="w-10 d-none d-md-table-cell text-center"><?php echo Text::_( 'COM_TICKETSTATION_DISCOUNT' ); ?></th>
                            <th scope="col" class="w-10 d-none d-lg-table-cell text-center"><?= ListControls::sort('COM_TICKETSTATION_COUPON_ADDED', 'coupon_added', $this->ordering, $this->direction, 'desc'); ?></th>
                            <th scope="col" class="w-10 d-none d-lg-table-cell text-center"><?= ListControls::sort('COM_TICKETSTATION_COUPON_EXPIRATION', 'coupon_valid_to', $this->ordering, $this->direction, 'desc'); ?></th>
                            <th scope="col" class="w-3 d-none d-lg-table-cell text-center"><?php echo Text::_( 'COM_TICKETSTATION_COUPON_LIMITATION' ); ?></th>
                        </tr>
                    </thead>
                    <?php

                    for ($i = 0, $n = count($this->items); $i < $n; $i++ ){

                        ## Give give $row the this->item[$i]
                        $row        = $this->items[$i];
                        $published 	= HTMLHelper::_('grid.published', $row, $i );
                        $checked    = HTMLHelper::_('grid.id', $i, $row->coupon_id );
                        $link		= 'index.php?option=com_ticketstation&view=coupon&layout=edit&cid=' . $row->coupon_id;

                        ?>
                        <tr class="row<?= $i;?>">
                            <td class="text-center"><?php echo $checked; ?></td>
                            <td class="text-center">
                                <?php
                                $options = [
                                    'id' => 'state-' . $row->coupon_id
                                ];
                                echo (new PublishedButton)->render((int) $row->published, $i, $options);
                                ?>
                            </td>
                            <td>
                                <a href="<?php echo $link; ?>"><?php echo $row->coupon_name; ?></a>
                                <?php if (trim((string) ($row->coupon_events ?? '')) !== '') { ?>
                                    <div class="small text-muted"><?php echo Text::plural('COM_TICKETSTATION_COUPON_EVENTS_N', count(array_filter(explode(',', $row->coupon_events)))); ?></div>
                                <?php } ?>
                                <?php if (trim((string) ($row->coupon_tickets ?? '')) !== '') { ?>
                                    <div class="small text-muted"><?php echo Text::plural('COM_TICKETSTATION_COUPON_TICKETS_N', count(array_filter(explode(',', $row->coupon_tickets)))); ?></div>
                                <?php } ?>
                                <?php if ((int) $row->early_access === 1) { ?>
                                    <?php $earlyUsed = EarlyAccess::ticketsUsed($row); ?>
                                    <div class="small">
                                        <span class="badge bg-info"><?= Text::_('COM_TICKETSTATION_COUPONS_EARLY_ACCESS'); ?></span>
                                        <?php if (!empty($row->access_from)) { ?>
                                            <span class="text-muted"><?= Text::sprintf('COM_TICKETSTATION_COUPONS_EARLY_ACCESS_FROM', Date::display($row->access_from, $this->config->dateformat . ' H:i')); ?></span>
                                        <?php } ?>
                                    </div>
                                    <div class="small text-muted">
                                        <?= (int) $row->max_tickets_total > 0
                                            ? Text::sprintf('COM_TICKETSTATION_COUPONS_EARLY_ACCESS_TICKETS', $earlyUsed, (int) $row->max_tickets_total)
                                            : Text::sprintf('COM_TICKETSTATION_COUPONS_EARLY_ACCESS_TICKETS_NOLIMIT', $earlyUsed); ?>
                                    </div>
                                <?php } ?>
                            </td>
                            <td>
                                <?php if ((int) $row->unique_codes === 1) { ?>
                                    <?= Text::plural('COM_TICKETSTATION_COUPON_UNIQUE_CODES_N', (int) $row->code_count); ?>
                                    <?php if ($row->code_prefix !== '') { ?>
                                        <div class="small text-muted"><code><?= $this->escape($row->code_prefix); ?>&hellip;</code></div>
                                    <?php } ?>
                                <?php } else { ?>
                                    <?= $this->escape($row->coupon_code); ?>
                                <?php } ?>
                            </td>
                            <td class="small d-none d-md-table-cell text-center">
                                <?php if ($row->coupon_type == 2){
                                    echo Text::_('COM_TICKETSTATION_COUPON_TYPE_NONE');
                                }elseif ($row->coupon_type == 1){
                                    echo $row->coupon_discount.'%';
                                }else{
                                    echo Price::format($row->coupon_discount, $this->config->valuta);
                                } ?>
                            </td>
                            <td class="small d-none d-lg-table-cell text-center"><?php echo date ($this->config->dateformat, strtotime($row->coupon_added)); ?></td>
                            <td class="small d-none d-lg-table-cell text-center"><?php echo $row->coupon_valid_to ? Date::display($row->coupon_valid_to, $this->config->dateformat) : '-'; ?></td>
                            <td class="small d-none d-lg-table-cell text-center">
                                <?php echo (int) $row->coupon_used . ' / ' . ($row->coupon_limit == 0 ? Text::_( 'COM_TICKETSTATION_UNLIMITED' ) : $row->coupon_limit); ?>
                                <?php if ((int) $row->unique_codes === 1) { ?>
                                    <div class="text-muted"><?= Text::sprintf('COM_TICKETSTATION_COUPON_CODES_AVAILABLE_N', (int) $row->codes_available, (int) $row->code_count); ?></div>
                                <?php } ?>
                            </td>
                        </tr>
                    <?php }  ?>
                </table>

                <?= $this->pagination->getListFooter(); ?>
            </div>
        </div>
    </div>

    <input name = "option" type="hidden" value="com_ticketstation" />
    <input name = "controller" type="hidden" value="coupons"/>
    <input name = "task" type="hidden" value="" />
    <input name = "boxchecked" type="hidden" value="0"/>
    <?= HTMLHelper::_( 'form.token' ); ?>
</form>

<script>
    // An export downloads a file and leaves this page as it was, task included: without
    // clearing it, the next filter change would download the file again.
    document.addEventListener('DOMContentLoaded', function () {
        var submitbutton = Joomla.submitbutton;

        Joomla.submitbutton = function (task) {
            submitbutton.apply(this, arguments);

            if (task.indexOf('coupons.export') === 0) {
                setTimeout(function () {
                    document.getElementById('adminForm').task.value = '';
                }, 0);
            }
        };
    });
</script>           
