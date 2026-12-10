<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

/**
 * The unique codes of a coupon on its edit screen: counts, adding codes, export and the list
 * of codes with their use. Part of the edit form (buttons submit it with their own task).
 */

use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Ticketstation\Component\Ticketstation\Administrator\Helper\CouponCodes;

defined('_JEXEC') or die('Restricted Access');

$codes  = $this->codes;
$stats  = $codes->stats;
$limit  = (int) $this->item->code_limit;
$base   = Uri::base() . 'index.php?option=com_ticketstation&view=coupon&layout=edit&cid=' . (int) $this->item->coupon_id;
$page   = static function (int $start) use ($base, $codes) {
    return $base . ($codes->search !== '' ? '&codes_search=' . rawurlencode($codes->search) : '') . ($start > 0 ? '&codes_start=' . $start : '') . '#coupon-codes';
};
$last   = min($codes->start + $codes->perPage, $codes->total);
?>

<div class="card mt-3" id="coupon-codes">
    <div class="card-body">
        <h3 class="h5"><?= Text::_('COM_TICKETSTATION_COUPON_CODES_TITLE'); ?></h3>

        <p class="mb-3">
            <?= Text::sprintf('COM_TICKETSTATION_COUPON_CODES_STATS', $stats->total, $stats->used, $stats->available, $stats->revoked); ?>
        </p>

        <div class="d-flex flex-wrap gap-3 align-items-end mb-3">
            <?php if ($codes->canEdit) { ?>
                <div>
                    <label for="code_count_more" class="form-label"><?= Text::_('COM_TICKETSTATION_COUPON_CODES_ADD_LABEL'); ?></label>
                    <div class="input-group">
                        <input type="number" class="form-control" id="code_count_more" name="code_count_more" min="1" max="<?= CouponCodes::MAX_PER_RUN; ?>" value="50" style="max-width: 8rem;">
                        <button type="button" class="btn btn-secondary" onclick="Joomla.submitbutton('generate');">
                            <span class="icon-plus" aria-hidden="true"></span> <?= Text::_('COM_TICKETSTATION_COUPON_CODES_ADD'); ?>
                        </button>
                    </div>
                </div>

                <div>
                    <span class="form-label d-block"><?= Text::_('COM_TICKETSTATION_COUPON_CODES_EXPORT'); ?></span>
                    <div class="btn-group" role="group">
                        <button type="button" class="btn btn-outline-secondary" onclick="Joomla.submitbutton('exportxlsx');"><?= Text::_('COM_TICKETSTATION_COUPON_EXPORT_XLSX_ALL'); ?></button>
                        <button type="button" class="btn btn-outline-secondary" onclick="Joomla.submitbutton('exportxlsxunused');"><?= Text::_('COM_TICKETSTATION_COUPON_EXPORT_XLSX_UNUSED'); ?></button>
                        <button type="button" class="btn btn-outline-secondary" onclick="Joomla.submitbutton('exportcsv');"><?= Text::_('COM_TICKETSTATION_COUPON_EXPORT_CSV_ALL'); ?></button>
                        <button type="button" class="btn btn-outline-secondary" onclick="Joomla.submitbutton('exportcsvunused');"><?= Text::_('COM_TICKETSTATION_COUPON_EXPORT_CSV_UNUSED'); ?></button>
                    </div>
                </div>
            <?php } ?>

            <div class="ms-auto">
                <label for="coupon-codes-search" class="form-label"><?= Text::_('COM_TICKETSTATION_COUPON_CODES_SEARCH'); ?></label>
                <div class="input-group">
                    <input type="search" class="form-control" id="coupon-codes-search" value="<?= $this->escape($codes->search); ?>" style="max-width: 14rem;">
                    <button type="button" class="btn btn-primary" id="coupon-codes-search-go" aria-label="<?= Text::_('JSEARCH_FILTER_SUBMIT'); ?>">
                        <span class="icon-search" aria-hidden="true"></span>
                    </button>
                </div>
            </div>
        </div>

        <?php if (!$codes->rows) { ?>
            <div class="alert alert-info"><?= Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?></div>
        <?php } else { ?>
            <table class="table table-sm">
                <thead>
                    <tr>
                        <th scope="col"><?= Text::_('COM_TICKETSTATION_COUPON_CODE'); ?></th>
                        <th scope="col" class="text-center"><?= Text::_('COM_TICKETSTATION_COUPON_EXPORT_USED'); ?></th>
                        <th scope="col"><?= Text::_('COM_TICKETSTATION_COUPON_EXPORT_ORDERS'); ?></th>
                        <th scope="col"><?= Text::_('COM_TICKETSTATION_COUPON_EXPORT_STATUS'); ?></th>
                        <?php if ($codes->canState) { ?>
                            <th scope="col" class="w-1"></th>
                        <?php } ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($codes->rows as $row) {
                        $used = (int) $row->used;

                        if ((int) $row->published !== 1) {
                            $status = '<span class="badge bg-danger">' . Text::_('COM_TICKETSTATION_COUPON_STATUS_REVOKED') . '</span>';
                        } elseif ($limit > 0 && $used >= $limit) {
                            $status = '<span class="badge bg-secondary">' . Text::_('COM_TICKETSTATION_COUPON_STATUS_USED_UP') . '</span>';
                        } else {
                            $status = '<span class="badge bg-success">' . Text::_('COM_TICKETSTATION_COUPON_STATUS_AVAILABLE') . '</span>';
                        }
                        ?>
                        <tr>
                            <td><code><?= $this->escape($row->code); ?></code></td>
                            <td class="text-center"><?= $used . ($limit > 0 ? ' / ' . $limit : ''); ?></td>
                            <td class="small"><?php
                                // Each order code links to the order in the Box Office, like on the Invoices list.
                                $links = [];

                                foreach (array_filter(array_map('intval', explode(',', (string) $row->ordercodes))) as $ordercode) {
                                    $links[] = '<a href="index.php?option=com_ticketstation&amp;controller=boxoffice&amp;task=edit&amp;cid=' . $ordercode . '">' . $ordercode . '</a>';
                                }

                                echo implode(', ', $links);
                            ?></td>
                            <td><?= $status; ?></td>
                            <?php if ($codes->canState) { ?>
                                <td class="text-nowrap">
                                    <button type="button" class="btn btn-sm btn-link p-0" data-code-id="<?= (int) $row->id; ?>">
                                        <?= Text::_((int) $row->published === 1 ? 'COM_TICKETSTATION_COUPON_CODE_REVOKE' : 'COM_TICKETSTATION_COUPON_CODE_RESTORE'); ?>
                                    </button>
                                </td>
                            <?php } ?>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>

            <div class="d-flex align-items-center gap-3">
                <span class="small text-muted"><?= Text::sprintf('COM_TICKETSTATION_COUPON_CODES_SHOWING', $codes->start + 1, $last, $codes->total); ?></span>
                <?php if ($codes->start > 0) { ?>
                    <a class="btn btn-sm btn-outline-secondary" href="<?= $page(max(0, $codes->start - $codes->perPage)); ?>"><?= Text::_('JPREV'); ?></a>
                <?php } ?>
                <?php if ($last < $codes->total) { ?>
                    <a class="btn btn-sm btn-outline-secondary" href="<?= $page($codes->start + $codes->perPage); ?>"><?= Text::_('JNEXT'); ?></a>
                <?php } ?>
            </div>
        <?php } ?>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        var form   = document.getElementById('adminForm');
        var search = document.getElementById('coupon-codes-search');
        var base   = <?= json_encode($base); ?>;

        // Searching the codes opens the edit screen again with the search, from the first page.
        function go() {
            var value = search.value.trim();

            window.location.href = base + (value !== '' ? '&codes_search=' + encodeURIComponent(value) : '') + '#coupon-codes';
        }

        document.getElementById('coupon-codes-search-go').addEventListener('click', go);
        search.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                go();
            }
        });

        // Revoke or restore one code.
        form.querySelectorAll('[data-code-id]').forEach(function (button) {
            button.addEventListener('click', function () {
                form.code_id.value = button.getAttribute('data-code-id');
                Joomla.submitbutton('togglecode');
            });
        });

        // An export downloads a file and leaves this page as it was, task included: without
        // clearing it, the next button would download the file again.
        var submitbutton = Joomla.submitbutton;

        Joomla.submitbutton = function (task) {
            submitbutton.apply(this, arguments);

            if (task.indexOf('export') === 0) {
                setTimeout(function () {
                    form.task.value = '';
                }, 0);
            }
        };
    });
</script>
