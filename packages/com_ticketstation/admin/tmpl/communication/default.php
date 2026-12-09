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
use Ticketstation\Component\Ticketstation\Administrator\Helper\TestData;
use Ticketstation\Component\Ticketstation\Administrator\Model\CommunicationModel;

// No direct access to this file
defined('_JEXEC') or die('Restricted Access');

$app      = Factory::getApplication();
$document = $app->getDocument();
$document->setTitle(Text::_('COM_TICKETSTATION_COMMUNICATION') . ' - ' . $app->get('sitename'));
$document->getWebAssetManager()->registerAndUseStyle('ticketstation', Uri::base() . 'components/com_ticketstation/assets/css/ticketstation.css');

$dateFormat = $this->config->dateformat;
$dateTime   = $this->config->dateformat . ' ' . $this->config->time_format;
$reminderOn = (int) ($this->config->reminder_on ?? 0) === 1;
$hours      = max(1, (int) ($this->config->reminder_hours ?? 24) ?: 24);
$configLink = Route::_('index.php?option=com_ticketstation&view=configuration');
$columns    = $this->walletOn ? 7 : 6;

// Joomla's script for Clear and the rows-per-page select (see ListControls).
HTMLHelper::_('searchtools.form', '#adminForm', ['searchFieldSelector' => '#searchbox']);

$periods = [
    CommunicationModel::PERIOD_UPCOMING => 'COM_TICKETSTATION_COMMUNICATION_PERIOD_UPCOMING',
    CommunicationModel::PERIOD_PAST     => 'COM_TICKETSTATION_COMMUNICATION_PERIOD_PAST',
    CommunicationModel::PERIOD_ALL      => 'COM_TICKETSTATION_COMMUNICATION_PERIOD_ALL',
];

// "12 orders" with the date of the last one below it, or a muted dash.
$sent = static function (int $count, ?string $last, string $key) use ($dateTime): string {
    if ($count === 0) {
        return '<span class="text-muted">&ndash;</span>';
    }

    return Text::plural($key, $count) . '<br><small class="text-muted">' . Date::display($last, $dateTime) . '</small>';
};
?>

<form action="<?php echo Route::_('index.php?option=com_ticketstation&view=communication'); ?>" method="post" name="adminForm" id="adminForm">

    <div class="row">
        <div class="col-md-12">
            <div id="j-main-container" class="j-main-container">
                <?= TestData::banner() ?>

                <p><?= Text::_('COM_TICKETSTATION_COMMUNICATION_OVERVIEW_INTRO'); ?></p>

                <ul class="list-unstyled small mb-3">
                    <li class="mb-1">
                        <span class="fa fa-bell fa-fw me-1 <?= $reminderOn ? 'text-success' : 'text-muted'; ?>" aria-hidden="true"></span>
                        <?= $reminderOn
                            ? Text::plural('COM_TICKETSTATION_COMMUNICATION_REMINDER_ON', $hours, $configLink)
                            : Text::sprintf('COM_TICKETSTATION_COMMUNICATION_REMINDER_OFF', $configLink); ?>
                    </li>
                    <li>
                        <span class="fa fa-wallet fa-fw me-1 <?= $this->walletOn ? 'text-success' : 'text-muted'; ?>" aria-hidden="true"></span>
                        <?= $this->walletOn
                            ? Text::_('COM_TICKETSTATION_COMMUNICATION_WALLETS_ON')
                            : Text::sprintf('COM_TICKETSTATION_COMMUNICATION_WALLETS_OFF_HINT', $configLink); ?>
                    </li>
                </ul>

                <div class="js-stools" role="search">
                    <div class="js-stools-container-bar">
                        <div class="btn-toolbar gap-2">
                            <div class="filter-search-bar btn-group">
                                <div class="input-group">
                                    <input type="text" name="searchbox" id="searchbox" value="<?= $this->escape($this->filters['search']); ?>" class="form-control" placeholder="<?= Text::_('JSEARCH_FILTER'); ?>" inputmode="search">
                                    <span class="filter-search-bar__label visually-hidden">
                                        <label for="searchbox"><?= Text::_('JSEARCH_FILTER'); ?></label>
                                    </span>
                                    <button type="submit" class="filter-search-bar__button btn btn-primary" aria-label="<?= Text::_('JSEARCH_FILTER_SUBMIT'); ?>">
                                        <span class="filter-search-bar__button-icon icon-search" aria-hidden="true"></span>
                                    </button>
                                </div>
                            </div>
                            <div class="filter-search-actions btn-group">
                                <button type="button" class="filter-search-actions__button btn btn-primary js-stools-btn-clear">
                                    <?= Text::_('JSEARCH_FILTER_CLEAR'); ?>
                                </button>
                            </div>
                            <div class="btn-group">
                                <label for="filter_period" class="visually-hidden"><?= Text::_('COM_TICKETSTATION_COMMUNICATION_PERIOD'); ?></label>
                                <select name="filter_period" id="filter_period" class="form-select" onchange="this.form.submit();">
                                    <?php foreach ($periods as $value => $key) { ?>
                                        <option value="<?= $value; ?>"<?= $this->filters['period'] === $value ? ' selected' : ''; ?>><?= Text::_($key); ?></option>
                                    <?php } ?>
                                </select>
                            </div>
                            <div class="ordering-select">
                                <div class="js-stools-field-list"><?= ListControls::limit((int) $this->pagination->limit); ?></div>
                            </div>
                        </div>
                    </div>
                </div>

                <table class="table itemList">
                    <thead>
                        <tr>
                            <th scope="col"><?= Text::_('COM_TICKETSTATION_EVENTNAME'); ?></th>
                            <th scope="col" class="w-10"><?= Text::_('COM_TICKETSTATION_EVENTDATE'); ?></th>
                            <th scope="col" class="w-8 text-center"><?= Text::_('COM_TICKETSTATION_COMMUNICATION_COL_BUYERS'); ?></th>
                            <th scope="col" class="w-12 d-none d-md-table-cell"><?= Text::_('COM_TICKETSTATION_COMMUNICATION_COL_MESSAGES'); ?></th>
                            <th scope="col" class="w-12 d-none d-md-table-cell"><?= Text::_('COM_TICKETSTATION_COMMUNICATION_COL_REMINDERS'); ?></th>
                            <?php if ($this->walletOn) { ?>
                                <th scope="col" class="w-12 d-none d-lg-table-cell"><?= Text::_('COM_TICKETSTATION_COMMUNICATION_COL_WALLETS'); ?></th>
                            <?php } ?>
                            <th scope="col" class="w-8 text-end"><span class="visually-hidden"><?= Text::_('COM_TICKETSTATION_COMMUNICATION_OPEN'); ?></span></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!$this->items) { ?>
                        <tr>
                            <td colspan="<?= $columns; ?>" class="text-center text-muted">
                                <?= Text::_($this->filters['period'] === CommunicationModel::PERIOD_UPCOMING && $this->filters['search'] === ''
                                    ? 'COM_TICKETSTATION_COMMUNICATION_NO_UPCOMING'
                                    : 'COM_TICKETSTATION_NO_ITEMS_FOUND'); ?>
                            </td>
                        </tr>
                    <?php } ?>
                    <?php foreach ($this->items as $i => $row) {
                        $link    = Route::_('index.php?option=com_ticketstation&controller=eventmail&task=display&from=communication&eventid=' . (int) $row->eventid);
                        $summary = $row->summary;
                        ?>
                        <tr class="row<?= $i % 2; ?>">
                            <td>
                                <a href="<?= $link; ?>"><?= $this->escape($row->eventname); ?></a>
                                <?php if ((int) $row->published !== 1) { ?>
                                    <span class="badge bg-secondary ms-1"><?= Text::_('JUNPUBLISHED'); ?></span>
                                <?php } ?>
                            </td>
                            <td class="small"><?= Date::display($row->eventdate, $dateFormat); ?></td>
                            <td class="text-center">
                                <?php if ($row->buyers > 0) { ?>
                                    <?= (int) $row->buyers; ?>
                                <?php } else { ?>
                                    <span class="text-muted" title="<?= $this->escape(Text::_('COM_TICKETSTATION_EVENTMAIL_NO_BUYERS')); ?>">0</span>
                                <?php } ?>
                            </td>
                            <td class="small d-none d-md-table-cell">
                                <?= $sent($summary['messages'], $summary['lastMessage'], 'COM_TICKETSTATION_COMMUNICATION_N_ORDERS'); ?>
                                <?php if ($row->walletMessages > 0) { ?>
                                    <div class="mt-1"><span class="fa fa-wallet me-1 text-muted" aria-hidden="true"></span><?= Text::plural('COM_TICKETSTATION_COMMUNICATION_N_WALLET_MESSAGES', $row->walletMessages); ?></div>
                                <?php } ?>
                            </td>
                            <td class="small d-none d-md-table-cell">
                                <?= $sent($summary['reminders'], $summary['lastReminder'], 'COM_TICKETSTATION_COMMUNICATION_N_ORDERS'); ?>
                            </td>
                            <?php if ($this->walletOn) { ?>
                                <td class="small d-none d-lg-table-cell">
                                    <?php if ($row->wallet['passes'] === 0) { ?>
                                        <span class="text-muted">&ndash;</span>
                                    <?php } else { ?>
                                        <?= Text::plural('COM_TICKETSTATION_COMMUNICATION_N_PASSES', $row->wallet['passes']); ?>
                                        <?php if ($row->wallet['failed'] > 0) { ?>
                                            <br><span class="badge bg-danger"><?= Text::plural('COM_TICKETSTATION_COMMUNICATION_N_FAILED', $row->wallet['failed']); ?></span>
                                        <?php } elseif ($row->wallet['pending'] > 0) { ?>
                                            <br><span class="badge bg-warning text-dark"><?= Text::plural('COM_TICKETSTATION_COMMUNICATION_N_WAITING', $row->wallet['pending']); ?></span>
                                        <?php } ?>
                                    <?php } ?>
                                </td>
                            <?php } ?>
                            <td class="text-end">
                                <a class="btn btn-sm <?= $row->buyers > 0 ? 'btn-primary' : 'btn-outline-secondary'; ?>" href="<?= $link; ?>">
                                    <span class="fa fa-envelope me-1" aria-hidden="true"></span><?= Text::_('COM_TICKETSTATION_COMMUNICATION_OPEN'); ?>
                                </a>
                            </td>
                        </tr>
                    <?php } ?>
                    </tbody>
                </table>

                <?= $this->pagination->getListFooter(); ?>
            </div>
        </div>
    </div>

    <input name="option" type="hidden" value="com_ticketstation" />
    <input name="controller" type="hidden" value="communication" />
    <input name="task" type="hidden" value="" />
    <?= HTMLHelper::_('form.token'); ?>
</form>
