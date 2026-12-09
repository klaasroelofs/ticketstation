<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

/**
 * The bar above a backend list, in the markup of Joomla's own searchtools (see ListControls::bar()).
 *
 * @var  array  $displayData
 */
$search  = $displayData['search'];
$filters = $displayData['filters'];
?>
<div class="js-stools" role="search">
    <div class="js-stools-container-bar">
        <div class="btn-toolbar">

            <?php if ($search !== null) { ?>
                <div class="filter-search-bar btn-group">
                    <div class="input-group">
                        <input type="text" name="searchbox" id="searchbox" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>" class="form-control"<?= $displayData['searchDescription'] !== '' ? ' aria-describedby="filter_search-desc"' : ''; ?> placeholder="<?= Text::_($displayData['placeholder']); ?>" inputmode="search" autocomplete="off" onfocus="this.select();">
                        <?php if ($displayData['searchDescription'] !== '') { ?>
                            <div role="tooltip" id="filter_search-desc" class="filter-search-bar__description">
                                <?= Text::_($displayData['searchDescription']); ?>
                            </div>
                        <?php } ?>
                        <span class="filter-search-bar__label visually-hidden">
                            <label id="filter_search-lbl" for="searchbox"><?= Text::_('JSEARCH_FILTER'); ?></label>
                        </span>
                        <button type="submit" class="filter-search-bar__button btn btn-primary" aria-label="<?= Text::_('JSEARCH_FILTER_SUBMIT'); ?>">
                            <span class="filter-search-bar__button-icon icon-search" aria-hidden="true"></span>
                        </button>
                    </div>
                </div>
            <?php } ?>

            <?php if ($search !== null || $filters) { ?>
                <div class="filter-search-actions btn-group">
                    <?php if ($filters) { ?>
                        <button type="button" class="filter-search-actions__button btn btn-primary js-stools-btn-filter">
                            <?= Text::_('JFILTER_OPTIONS'); ?>
                            <span class="icon-angle-down" aria-hidden="true"></span>
                        </button>
                    <?php } ?>
                    <button type="button" class="filter-search-actions__button btn btn-primary js-stools-btn-clear">
                        <?= Text::_('JSEARCH_FILTER_CLEAR'); ?>
                    </button>
                </div>
            <?php } ?>

            <div class="ordering-select">
                <?php if ($displayData['ordering'] !== '') { ?>
                    <div class="js-stools-field-list"><?= $displayData['ordering']; ?></div>
                <?php } ?>
                <?php if ($displayData['limit'] !== '') { ?>
                    <div class="js-stools-field-list"><?= $displayData['limit']; ?></div>
                <?php } ?>
            </div>

        </div>
    </div>

    <?php if ($filters) { ?>
        <!-- The filters, behind the Filter Options button; open while one of them is on. -->
        <div class="js-stools-container-filters clearfix<?= $displayData['active'] ? ' js-stools-container-filters-visible' : ''; ?>">
            <?php foreach ($filters as $filter) { ?>
                <div class="js-stools-field-filter"><?= $filter; ?></div>
            <?php } ?>
        </div>
    <?php } ?>
</div>
