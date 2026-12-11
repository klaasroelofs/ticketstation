<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Administrator\View\Controlpanel;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Ticketstation\Component\Ticketstation\Administrator\Helper\AclGate;
use Ticketstation\Component\Ticketstation\Administrator\Helper\DemoData;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Docs;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Refund;
use Ticketstation\Component\Ticketstation\Administrator\Helper\ReleaseNotes;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Shop;
use Ticketstation\Component\Ticketstation\Administrator\Helper\TestData;
use Ticketstation\Component\Ticketstation\Administrator\Payment\ProviderRegistry;

/**
 * Ticketstation Controlpanel Admin View
 */
class HtmlView extends BaseHtmlView {

    /**
     * Display the main Ticketstation view
     *
     * @param   string  $tpl  The name of the template file to parse; automatically searches through the template paths.
     * @return  void
     */

    public $data = [];

    public $stats = [];

    public $availability = [];

    public $attention = [];

    public $dailySales = [];

    public $setupSteps = [];

    public $update = null;

    /** @var bool  Whether the shop is in test mode. */
    public $testMode = false;

    /** @var bool  Whether test mode stops paid orders: the payment provider has no test environment. */
    public $testBlocked = false;

    /** @var bool  Whether this user may switch test mode. */
    public $canSwitchMode = false;

    /**
     * What there is of test data (orders, customers, waiting list), see TestData::summary().
     *
     * @var object
     */
    public $testData;

    /** @var bool  Whether this user may load and remove example data. */
    public $canDemo = false;

    /** @var object[]  The example events that are loaded, see DemoData::events(). */
    public $demoEvents = [];

    /** @var string[]  The codes of the example coupons. */
    public $demoCoupons = [];

    /** @var int  The number of events that aren't example data. */
    public $ownEvents = 0;

    /** @var string  The name of the payment provider that takes payments, '' when online payments are off. */
    public $providerTitle = '';

    /** @var string|null  The version the last update came from, while its message is not dismissed. */
    public $updatedFrom = null;

    /** @var object[]  The release notes since that version, newest first, see ReleaseNotes::since(). */
    public $whatsNew = [];

    function display($tpl = null) {

        ToolbarHelper::title(Text::_('COM_TICKETSTATION_VIEW_CPANEL_TITLE'), 'icon-home');
        if (AclGate::can('core.admin')) {
            ToolbarHelper::preferences('com_ticketstation', 500, 900, 'COM_TICKETSTATION_TOOLBAR_PERMISSIONS');
        }

        Docs::toolbarButton('controlpanel');

        $model = $this->getModel('Controlpanel', 'Administrator');
        $this->data 	= $model->getData();
        $this->update   = $model->getAvailableUpdate();
		$this->paymentsOn = Shop::paymentsOn();
        $this->config   = $model->getConfig();

        $this->stats        = $model->getStats();
        $this->availability = $model->getAvailability();

        // Refunds a colleague made in the Mollie Dashboard, before the webhook reports them.
        Refund::pollProviders();

        // Test mode is one switch for the whole shop; the banner at the top says what it means for the payment provider.
        $this->testMode      = Shop::inTestMode();
        $this->testBlocked   = Shop::testPaymentsBlocked();
        $this->canSwitchMode = AclGate::can('core.options');
        $this->testData      = TestData::summary();
        $provider            = ProviderRegistry::active();
        $this->providerTitle = $provider !== null ? $provider->getTitle() : '';

        // Example data: offered while the shop has no event of its own, listed once loaded.
        $this->canDemo    = AclGate::can('core.admin');
        $this->demoEvents = DemoData::events();
        $this->demoCoupons = $this->demoEvents ? DemoData::couponCodes() : [];
        $this->ownEvents  = DemoData::ownEventCount();

        // What's new since the version the last update came from, until someone dismisses it.
        $this->updatedFrom = ReleaseNotes::updatedFrom();
        $this->whatsNew    = $this->updatedFrom !== null ? ReleaseNotes::since($this->updatedFrom, (string) ($this->data['version'] ?? '')) : [];

        $this->attention    = $model->getAttention($this->config);
        $this->dailySales   = $model->getDailySales();
        $this->setupSteps   = $model->getSetupSteps($this->config);


        parent::display($tpl);
    }


}