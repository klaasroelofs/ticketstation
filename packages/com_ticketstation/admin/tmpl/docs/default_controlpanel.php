<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

/**
 * Control panel topic on the central documentation page: the Getting started checklist, the sales
 * figures and chart, the availability table and the Needs attention list (ControlpanelModel).
 */

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Ticketstation\Component\Ticketstation\Administrator\Helper\AclGate;
use Ticketstation\Component\Ticketstation\Administrator\Helper\DemoData;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Shop;

// No direct access to this file
defined('_JEXEC') or die('Restricted Access');

$bullets = function (string $prefix, int $count) {
    echo '<ul class="mb-0">';
    for ($i = 1; $i <= $count; $i++) {
        echo '<li class="mb-1">' . Text::_($prefix . $i) . '</li>';
    }
    echo '</ul>';
};

?>

<div class="card">
    <div class="card-body">
        <h2 class="h4"><span class="fa fa-home me-2" aria-hidden="true"></span><?= Text::_('COM_TICKETSTATION_CONTROLPANEL_DOCS_TITLE') ?></h2>
        <p><?= Text::_('COM_TICKETSTATION_CONTROLPANEL_DOCS_INTRO') ?></p>

        <details id="docs-controlpanel-testmode" class="mb-3 border rounded p-3">
            <summary class="h5 mb-0"><span class="fa fa-flask me-2" aria-hidden="true"></span><?= Text::_('COM_TICKETSTATION_CONTROLPANEL_DOCS_TESTMODE_TITLE') ?></summary>
            <div class="mt-3">
                <?php $bullets('COM_TICKETSTATION_CONTROLPANEL_DOCS_TESTMODE_', 3); ?>
            </div>
        </details>

        <details id="docs-controlpanel-demo" class="mb-3 border rounded p-3">
            <summary class="h5 mb-0"><span class="fa fa-magic me-2" aria-hidden="true"></span><?= Text::_('COM_TICKETSTATION_CONTROLPANEL_DOCS_DEMO_TITLE') ?></summary>
            <div class="mt-3">
                <?php $bullets('COM_TICKETSTATION_CONTROLPANEL_DOCS_DEMO_', 3); ?>
                <?php // Also for a shop with events of its own, where the control panel doesn't offer it. ?>
                <?php if (AclGate::can('core.admin')) { ?>
                    <?php if (DemoData::present()) { ?>
                        <p class="mt-3 mb-0"><a href="<?= Route::_('index.php?option=com_ticketstation&view=controlpanel') ?>"><?= Text::_('COM_TICKETSTATION_DEMO_DOCS_LOADED') ?></a></p>
                    <?php } else { ?>
                        <?php
                        Factory::getApplication()->getDocument()->getWebAssetManager()->useScript('joomla.dialog');
                        Text::script('WARNING');
                        Text::script('JYES');
                        Text::script('JNO');
                        $confirm = Text::_(Shop::inTestMode() ? 'COM_TICKETSTATION_DEMO_LOAD_CONFIRM' : 'COM_TICKETSTATION_DEMO_LOAD_CONFIRM_LIVE');
                        ?>
                        <?php
                        // This page is one big form already (adminForm), and a form inside it would be
                        // dropped by the browser, so the button builds its own form when confirmed.
                        $post = ['option' => 'com_ticketstation', 'controller' => 'controlpanel', 'task' => 'loadDemo', Session::getFormToken() => '1'];
                        if (!Shop::inTestMode()) {
                            $post['testmode'] = '1';
                        }
                        $js = json_encode(['url' => Route::_('index.php?option=com_ticketstation&view=controlpanel', false), 'post' => $post, 'confirm' => $confirm], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
                        ?>
                        <p class="mt-3 mb-0">
                            <button type="button" class="btn btn-primary" data-ts-demo-load="<?= $this->escape($js) ?>"
                                onclick="var d = JSON.parse(this.dataset.tsDemoLoad); import('joomla.dialog').then(function (m) { return m.default.confirm(d.confirm, Joomla.Text._('WARNING', 'Warning')); }).catch(function () { return window.confirm(d.confirm); }).then(function (ok) { if (!ok) { return; } var f = document.createElement('form'); f.method = 'post'; f.action = d.url; Object.keys(d.post).forEach(function (k) { var i = document.createElement('input'); i.type = 'hidden'; i.name = k; i.value = d.post[k]; f.appendChild(i); }); document.body.appendChild(f); f.submit(); });"><span class="fa fa-magic me-1" aria-hidden="true"></span><?= Text::_('COM_TICKETSTATION_DEMO_LOAD') ?></button>
                        </p>
                    <?php } ?>
                <?php } ?>
            </div>
        </details>

        <details id="docs-controlpanel-start" class="mb-3 border rounded p-3">
            <summary class="h5 mb-0"><span class="fa fa-rocket me-2" aria-hidden="true"></span><?= Text::_('COM_TICKETSTATION_CONTROLPANEL_DOCS_START_TITLE') ?></summary>
            <div class="mt-3">
                <p class="mb-0"><?= Text::_('COM_TICKETSTATION_CONTROLPANEL_DOCS_START') ?></p>
            </div>
        </details>

        <details id="docs-controlpanel-figures" class="mb-3 border rounded p-3">
            <summary class="h5 mb-0"><span class="fa fa-chart-line me-2" aria-hidden="true"></span><?= Text::_('COM_TICKETSTATION_CONTROLPANEL_DOCS_FIGURES_TITLE') ?></summary>
            <div class="mt-3">
                <?php $bullets('COM_TICKETSTATION_CONTROLPANEL_DOCS_FIGURES_', 5); ?>
            </div>
        </details>

        <details id="docs-controlpanel-availability" class="mb-3 border rounded p-3">
            <summary class="h5 mb-0"><span class="fa fa-chart-bar me-2" aria-hidden="true"></span><?= Text::_('COM_TICKETSTATION_CONTROLPANEL_DOCS_AVAILABILITY_TITLE') ?></summary>
            <div class="mt-3">
                <p class="mb-0"><?= Text::_('COM_TICKETSTATION_CONTROLPANEL_DOCS_AVAILABILITY') ?></p>
            </div>
        </details>

        <details id="docs-controlpanel-attention" class="mb-3 border rounded p-3">
            <summary class="h5 mb-0"><span class="fa fa-bell me-2" aria-hidden="true"></span><?= Text::_('COM_TICKETSTATION_CONTROLPANEL_DOCS_ATTENTION_TITLE') ?></summary>
            <div class="mt-3">
                <p><?= Text::_('COM_TICKETSTATION_CONTROLPANEL_DOCS_ATTENTION_INTRO') ?></p>
                <?php $bullets('COM_TICKETSTATION_CONTROLPANEL_DOCS_ATTENTION_', 8); ?>
            </div>
        </details>

        <details id="docs-controlpanel-dashboard" class="mb-3 border rounded p-3">
            <summary class="h5 mb-0"><span class="fa fa-th-large me-2" aria-hidden="true"></span><?= Text::_('COM_TICKETSTATION_CONTROLPANEL_DOCS_DASHBOARD_TITLE') ?></summary>
            <div class="mt-3">
                <?php $bullets('COM_TICKETSTATION_CONTROLPANEL_DOCS_DASHBOARD_', 5); ?>
            </div>
        </details>

        <details id="docs-controlpanel-version" class="border rounded p-3">
            <summary class="h5 mb-0"><span class="fa fa-sync-alt me-2" aria-hidden="true"></span><?= Text::_('COM_TICKETSTATION_CONTROLPANEL_DOCS_VERSION_TITLE') ?></summary>
            <div class="mt-3">
                <p class="mb-0"><?= Text::_('COM_TICKETSTATION_CONTROLPANEL_DOCS_VERSION') ?></p>
            </div>
        </details>
    </div>
</div>
