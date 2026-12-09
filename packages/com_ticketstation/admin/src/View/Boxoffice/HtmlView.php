<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Administrator\View\Boxoffice;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Ticketstation\Component\Ticketstation\Administrator\Helper\AclGate;
use Ticketstation\Component\Ticketstation\Administrator\Model\BoxofficeModel;
use Ticketstation\Component\Ticketstation\Administrator\Helper\CustomerNote;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Invoice;
use Ticketstation\Component\Ticketstation\Administrator\Helper\PaymentCurrencies;
use Ticketstation\Component\Ticketstation\Administrator\Payment\PaymentDetails;
use Ticketstation\Component\Ticketstation\Administrator\Payment\ProviderRegistry;
use Ticketstation\Component\Ticketstation\Administrator\Helper\OrderActions;
use Ticketstation\Component\Ticketstation\Administrator\Helper\OrderTotals;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Refund;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Tickets;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Date;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Shop;
use Ticketstation\Component\Ticketstation\Administrator\Helper\ticketcreator;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Docs;
use Ticketstation\Component\Ticketstation\Administrator\Helper\ListControls;

/**
 * Ticketstation Boxoffice Admin View
 */
class HtmlView extends BaseHtmlView
{

	/**
     * Display the Ticketstation Events view
     *
     * @param string $tpl The name of the template file to parse; automatically searches through the template paths.
     * @return  void
     */

    function display($tpl = null)
    {

        if($this->getLayout() == 'form')
        {
            $this->_displayForm($tpl);
            return;
        }

        if ($this->getLayout() == 'refund')
        {
            $this->displayRefund($tpl);
            return;
        }

        $model  = $this->getModel();
        $config = $this->get('config');

        $this->addListToolbar();

        $filters = [
            'search'    => (string) $model->getState('filter.search'),
            'paid'      => (int) $model->getState('filter.paid'),
            'event'     => (int) $model->getState('filter.event'),
            'ticket'    => (int) $model->getState('filter.ticket'),
            'sent'      => (int) $model->getState('filter.sent'),
            'scanned'   => (int) $model->getState('filter.scanned'),
            'method'    => (string) $model->getState('filter.method'),
            'discount'  => (int) $model->getState('filter.discount'),
            'blocked'   => (int) $model->getState('filter.blocked'),
            'keep'      => (int) $model->getState('filter.keep'),
            'datefrom'  => (string) $model->getState('filter.datefrom'),
            'dateto'    => (string) $model->getState('filter.dateto'),
        ];

        // The filter selects post filter_ordering_<name> (see BoxofficeModel).
        $select = static function (string $name, string $label, array $choices, $selected): string {
            return ListControls::filter('filter_ordering_' . $name, $label, $choices, $selected);
        };

        // The events, the most recent first, with their date so events with the same name
        // (a series) can be told apart. Event dates are stored in local time, as entered.
        $events = [];

        foreach ($model->getEventOptions() as $event)
        {
            $date                    = $event->eventdate ? Date::display($event->eventdate, $config->dateformat) : '';
            $events[$event->eventid] = $event->eventname . ($date !== '' ? ' (' . $date . ')' : '');
        }

        $lists['events'] = $select('event', 'COM_TICKETSTATION_SELECTLIST_EVENT', $events, $filters['event']);

        // The tickets, a child ticket with the name of its parent. Without an event filter the
        // event comes first, as ticket names repeat from event to event.
        $tickets = [];

        foreach ($model->getTicketOptions() as $ticket)
        {
            $name = $ticket->parentname !== null ? $ticket->parentname . ' – ' . $ticket->ticketname : $ticket->ticketname;

            $tickets[$ticket->ticketid] = $filters['event'] ? $name : ($events[$ticket->eventid] ?? '') . ': ' . $name;
        }

        $lists['tickets'] = $select('ticket', 'COM_TICKETSTATION_SELECTLIST_TICKET', $tickets, $filters['ticket']);

        $lists['paid'] = $select('paid', 'COM_TICKETSTATION_SELECTLIST_PAYMENT_STATUS', [
            1 => Text::_('COM_TICKETSTATION_PAID'),
            2 => Text::_('COM_TICKETSTATION_UNPAID_OVERVIEW'),
            3 => Text::_('COM_TICKETSTATION_REFUNDED'),
            4 => Text::_('COM_TICKETSTATION_PENDING'),
            6 => Text::_('COM_TICKETSTATION_BOXOFFICE_FILTER_OPEN'),
            5 => Text::_('COM_TICKETSTATION_REFUND_FILTER_ATTENTION'),
        ], $filters['paid']);

        // The payment methods used, with the provider they went through, and the orders without an online payment (box office sales).
        $methods = [];

        foreach ($model->getMethodOptions() as $method)
        {
            $provider = ProviderRegistry::providerLabel((string) $method->provider);
            $label    = ProviderRegistry::methodLabel(strtolower((string) $method->type), (string) $method->provider);

            $methods[BoxofficeModel::methodValue((string) $method->provider, (string) $method->type)] = $label . ($provider !== '' ? ' (' . $provider . ')' : '');
        }

        $methods['none'] = Text::_('COM_TICKETSTATION_BOXOFFICE_FILTER_METHOD_NONE');

        $lists['method'] = $select('method', 'COM_TICKETSTATION_BOXOFFICE_FILTER_METHOD', $methods, $filters['method']);

        $lists['sent'] = $select('sent', 'COM_TICKETSTATION_BOXOFFICE_SELECTLIST_SENT', [
            1 => Text::_('COM_TICKETSTATION_SENT_TICKETS'),
            2 => Text::_('COM_TICKETSTATION_UNSENT_TICKETS'),
        ], $filters['sent']);

        $lists['scanned'] = $select('scanned', 'COM_TICKETSTATION_BOXOFFICE_FILTER_SCANNED', [
            1 => Text::_('COM_TICKETSTATION_BOXOFFICE_FILTER_SCANNED_NONE'),
            2 => Text::_('COM_TICKETSTATION_BOXOFFICE_FILTER_SCANNED_PARTLY'),
            3 => Text::_('COM_TICKETSTATION_BOXOFFICE_FILTER_SCANNED_ALL'),
        ], $filters['scanned']);

        $lists['discount'] = $select('discount', 'COM_TICKETSTATION_BOXOFFICE_FILTER_DISCOUNT', [
            1 => Text::_('COM_TICKETSTATION_BOXOFFICE_FILTER_DISCOUNT_WITH'),
            2 => Text::_('COM_TICKETSTATION_BOXOFFICE_FILTER_DISCOUNT_WITHOUT'),
        ], $filters['discount']);

        $lists['blocked'] = $select('blocked', 'COM_TICKETSTATION_BOXOFFICE_FILTER_BLOCKED', [
            1 => Text::_('COM_TICKETSTATION_BOXOFFICE_FILTER_BLOCKED_WITH'),
            2 => Text::_('COM_TICKETSTATION_BOXOFFICE_FILTER_BLOCKED_WITHOUT'),
        ], $filters['blocked']);

        $lists['keep'] = $select('keep', 'COM_TICKETSTATION_BOXOFFICE_FILTER_KEEP', [
            1 => Text::_('COM_TICKETSTATION_BOXOFFICE_FILTER_KEEP_YES'),
            2 => Text::_('COM_TICKETSTATION_BOXOFFICE_FILTER_KEEP_NO'),
        ], $filters['keep']);

        $this->ordering  = (string) $model->getState('list.ordering');
        $this->direction = (string) $model->getState('list.direction');

        $lists['ordering'] = ListControls::ordering([
            'orderdate' => 'COM_TICKETSTATION_ORDERDATE',
            'ordercode' => 'COM_TICKETSTATION_ORDERCODE',
        ], $this->ordering, $this->direction);

        $lists['limit'] = ListControls::limit((int) $model->getState('limit'));

        // Refunds a colleague made in the Mollie Dashboard, before the webhook reports them.
        Refund::pollProviders();

        $this->items      = $this->get('list');
        $this->pagination = $this->get('Pagination');
        $this->summary    = $model->getSummary();
        $this->config     = $config;
        $this->filters    = $filters;
        $this->lists      = $lists;
        $this->focusEvent = $model->getFilteredEventId();

        parent::display($tpl);

    }

    /**
     * The toolbar of the order list. The actions on the ticked orders are grouped: the
     * payment, the tickets, and deleting.
     */
    private function addListToolbar()
    {
        ToolBarHelper::title(Text::_('COM_TICKETSTATION_VIEW_BOXOFFICE_TITLE'), 'fa fa-money-bill-alt');

        $toolbar = Toolbar::getInstance('toolbar');

        if (AclGate::can('ticketstation.reserve'))
        {
            $toolbar->linkButton('reservation', 'COM_TICKETSTATION_VIEW_RESERVATION_TITLE')
                ->url('index.php?option=com_ticketstation&view=reservation')
                ->icon('icon-new')
                ->buttonClass('btn btn-success');
        }

        $dropdown = $toolbar->dropdownButton('status-group')
            ->text('JTOOLBAR_CHANGE_STATUS')
            ->toggleSplit(false)
            ->icon('icon-ellipsis-h')
            ->buttonClass('btn btn-action')
            ->listCheck(true);

        /** @var Toolbar $childBar */
        $childBar = $dropdown->getChildToolbar();

        // Payment, in the order it usually goes: ask for the money, or register money received
        // outside the website. A payment request can't be paid while online payments are off.
        $payment = AclGate::can('ticketstation.payment');
        $request = Shop::paymentsOn();

        if ($payment || $request)
        {
            $childBar->divider(Text::_('COM_TICKETSTATION_BOXOFFICE_PAYMENT'));
        }

        if ($request)
        {
            $childBar->standardButton('resendpayment', 'COM_TICKETSTATION_RESEND_PAYMENT', 'boxoffice.resendpayment')
                ->icon('fa fa-share')
                ->listCheck(true);
        }

        if ($payment)
        {
            $childBar->standardButton('full_process', 'COM_TICKETSTATION_TOOLBAR_FULL_PROCESS', 'boxoffice.full_process')
                ->icon('fa fa-cube')
                ->listCheck(true);

            $childBar->standardButton('allpayments', 'COM_TICKETSTATION_BOXOFFICE_MARK_PAID', 'boxoffice.allpayments')
                ->icon('fa fa-thumbs-up')
                ->listCheck(true);
        }

        $childBar->divider(Text::_('COM_TICKETSTATION_BOXOFFICE_TICKETS'));

        $childBar->standardButton('sendingticket', 'COM_TICKETSTATION_BOXOFFICE_SEND_TICKETS', 'boxoffice.sendingticket')
            ->icon('fa fa-envelope')
            ->listCheck(true);

        // The order itself: whether the automatic cleanup may remove it, and deleting it.
        $childBar->divider(Text::_('COM_TICKETSTATION_BOXOFFICE_ORDER_GROUP'));

        $childBar->standardButton('keep', 'COM_TICKETSTATION_BOXOFFICE_KEEP', 'boxoffice.keep')
            ->icon('fa fa-thumbtack')
            ->listCheck(true);

        $childBar->standardButton('allowremoval', 'COM_TICKETSTATION_BOXOFFICE_ALLOW_REMOVAL', 'boxoffice.allowremoval')
            ->icon('fa fa-broom')
            ->listCheck(true);

        if (AclGate::can('ticketstation.order.delete'))
        {
            $childBar->delete('boxoffice.remove')
                ->message('JGLOBAL_CONFIRM_DELETE')
                ->listCheck(true);
        }

        $toolbar->standardButton('export', 'COM_TICKETSTATION_BOXOFFICE_EXPORT', 'boxoffice.export')
            ->icon('fa fa-file-csv')
            ->listCheck(false);

        $toolbar->standardButton('exportxlsx', 'COM_TICKETSTATION_BOXOFFICE_EXPORT_XLSX', 'boxoffice.exportxlsx')
            ->icon('fa fa-file-excel')
            ->listCheck(false);

        ToolbarHelper::custom('','spacer');
        ToolbarHelper::custom('controlpanel', 'icon-home', '', 'COM_TICKETSTATION_VIEW_CPANEL_TITLE_SHORT', false);
        Docs::toolbarButton('boxoffice');
    }

    function _displayForm($tpl = null)
    {
        $model = $this->getModel();

        // The order was auto-removed by the ticketcleaner: the row itself is really gone
        // (so front-end availability/reports are unaffected), only a History snapshot
        // remains. Show a read-only summary instead of the normal, interactive order form -
        // none of its actions (resend, mark paid, scan, ...) apply to a deleted order.
        if ($model->isGhostOrder())
        {
            ToolBarHelper::title(Text::_('COM_TICKETSTATION_BOXOFFICE_VIEW_ORDER_DETAILS'), 'fa fa-money-bill-alt');
            ToolBarHelper::cancel('cancel', 'JTOOLBAR_CLOSE');
            Docs::toolbarButton('boxoffice-order');

            $this->config  = $this->get('config');
            $this->history = $this->get('history');
            $this->ghost   = $model->getGhostOverview();

            $this->setLayout('ghost');
            parent::display($tpl);

            return;
        }

        $config      = $this->get('config');
        $items       = $this->get('client');
        $ordercode   = (int) ($items->ordercode ?? 0);
        $refunds     = $model->getRefunds();

        // Mollie doesn't call the webhook when a refund is cancelled, so a refund whose tickets
        // wait for it is looked up at Mollie when the order is opened. The tickets change here
        // when Mollie has processed it in the meantime.
        $waiting = array_filter($refunds, static fn ($refund) => Refund::isWaiting($refund) && $refund->provider_refund_id);

        if ($waiting)
        {
            try
            {
                Refund::sync($ordercode);
                $refunds = $model->getRefunds();
            }
            catch (\Throwable $e)
            {
                // Mollie can't be reached: the order shows what is known.
            }
        }

        $data        = $this->get('data');
        $transaction = $model->getTransaction();
        $paidAmount  = Refund::paidAmount($ordercode);
        $refunded    = Refund::refundedAmount($ordercode);

        // What the tickets of the order have been through, for the toolbar and the Overview.
        $status = (object) [
            'ordercode'  => $ordercode,
            'refundable' => $refunded < $paidAmount - 0.004,
            'paid'     => (int) ($items->paid ?? 0),
            // Kept only means something while the order is Not Paid or Pending.
            'keep'     => (int) ($items->keep ?? 0) === 1 && in_array((int) ($items->paid ?? 0), [0, 3], true) ? 1 : 0,
            'tickets'  => count($data),
            'created'  => count(array_filter($data, static fn ($row) => (int) $row->pdfcreated === 1)),
            'sent'     => count(array_filter($data, static fn ($row) => (int) $row->pdfsent === 1)),
            'scanned'  => count(array_filter($data, static fn ($row) => (int) $row->scanned === 1)),
            'blocked'  => count(array_filter($data, static fn ($row) => (int) $row->blacklisted === 1)),
            'download' => (int) max(array_merge([0], array_map(static fn ($row) => (int) $row->downloaded, $data))),
            'pdf'      => $this->ticketFileExists($items->ordercode ?? 0, array_values(array_filter($data, static fn ($row) => (int) $row->refund_state < Refund::TICKET_INVALID))),
            // Which payment and ticket actions apply, by the same rules as the list.
            'actions'  => OrderActions::states([$ordercode])[$ordercode] ?? (object) ['open' => false, 'paid' => false, 'valid' => 0, 'created' => 0, 'sent' => 0],
        ];

        $this->addFormToolbar($status);

        // The order date is when the order was started: its first row (the list shows the same).
        if ($data)
        {
            $items->orderdate = min(array_map(static fn ($row) => (string) $row->orderdate, $data));
        }

        ## GENERATE QR CODES IF NEEDED
        foreach ($data as $row)
        {
            $qrcode = JPATH_ADMINISTRATOR . '/components/com_ticketstation/tickets/qrcodes/' . $row->barcode . '.png';

            //checken of QR-code al bestaat, zo niet aanmaken
            if ((!file_exists($qrcode)) && ($row->barcode != '0'))
            {
                (new ticketcreator($row->orderid))->get_qr_image_with_logo($row->barcode, '250', $qrcode);
            }
        }

        // The tickets per event, in the order the events take place (see getData()).
        $events = [];

        foreach ($data as $row)
        {
            $eventid = (int) $row->eventid;

            if (!isset($events[$eventid]))
            {
                $events[$eventid] = (object) [
                    'eventname' => $row->eventname,
                    'eventdate' => $row->eventdate,
                    'tickets'   => [],
                ];
            }

            $events[$eventid]->tickets[] = $row;
        }

        ## Orderprice: what was paid, or else what the customer pays (tickets after the discount,
        ## plus the service fee).
        $this->totals = OrderTotals::get($items->ordercode ?? 0);

        if ($transaction && (float) $transaction->amount > 0)
        {
            $orderprice = (float) $transaction->amount;
        }
        else
        {
            $orderprice = $this->totals->total;
        }

        $invoice = $model->getInvoice();

        $this->data          = $data;
        $this->events        = $events;
        $this->status        = $status;
        $this->orderReference = $this->get('OrderReference');
        $this->customerNote  = (new CustomerNote)->get($items->ordercode ?? 0);
        $this->items         = $items;
        $this->config        = $config;
        $this->orderprice    = $orderprice;
        $this->transaction   = $transaction;
        $this->paymentMethod = $transaction && $transaction->type !== '' ? ProviderRegistry::methodLabel(strtolower($transaction->type), (string) ($transaction->provider ?? '')) : '';
        $this->paymentProvider = $transaction ? ProviderRegistry::providerLabel((string) ($transaction->provider ?? '')) : '';

        // What the provider sent with the payment can hold the payer's name and account number:
        // only for those who may see transactions.
        $this->providerData = $transaction && AclGate::can('ticketstation.finance') ? PaymentDetails::rows($model->getTransactionDetails()) : [];
        $this->providerMode = PaymentDetails::mode($this->providerData);

        $this->invoice       = $invoice;
        $this->invoiceNumber = $invoice ? (new Invoice)->getInvoiceNumber($invoice, $config->invoice_prefix) : '';
        $this->invoiceFile   = $invoice ? (new Invoice)->getPdfFilename($invoice) : '';
        $this->history       = $this->get('history');
        $this->refunds       = $refunds;

        // orderid => the treatment that waits until Mollie has processed its refund.
        $this->waitingTreatments = [];

        foreach ($refunds as $refund)
        {
            if (Refund::isWaiting($refund))
            {
                $this->waitingTreatments = array_replace($this->waitingTreatments, array_map('intval', (array) json_decode($refund->treatments, true)));
            }
        }
        $this->refunded      = $refunded;
        $this->paidAmount    = $paidAmount;
        $this->providerPayment = Refund::paymentId($ordercode);

        parent::display($tpl);

    }

    /**
     * The refund screen: a new refund of the order, or the decision about the tickets for a
     * refund or chargeback Mollie reported (&refund=<id>, only while it waits for one).
     */
    private function displayRefund($tpl = null)
    {
        $model = $this->getModel();
        $input = Factory::getApplication()->getInput();

        $items     = $this->get('client');
        $ordercode = (int) ($items->ordercode ?? 0);
        $refund    = Refund::get($input->getInt('refund', 0));

        if ($refund && ((int) $refund->ordercode !== $ordercode || (int) $refund->attention !== Refund::ATTENTION_DECISION))
        {
            $refund = null;
        }

        $data       = $this->get('data');
        $totals     = OrderTotals::get($ordercode);
        $paidAmount = Refund::paidAmount($ordercode);
        $refunded   = Refund::refundedAmount($ordercode);

        // In a decision, the tickets that together match the refunded amount are proposed.
        $proposal = $refund ? Refund::propose($data, (float) $refund->amount, (float) $totals->fees, round($paidAmount - $refunded + (float) $refund->amount, 2)) : [];

        ToolBarHelper::title(Text::_($refund ? 'COM_TICKETSTATION_REFUND_DECIDE_TITLE' : 'COM_TICKETSTATION_REFUND_TITLE'), 'fa fa-reply');

        $toolbar = Toolbar::getInstance('toolbar');
        $toolbar->standardButton('saverefund', $refund ? 'COM_TICKETSTATION_REFUND_SAVE_DECISION' : 'COM_TICKETSTATION_REFUND_SAVE', 'saverefund')
            ->icon($refund ? 'icon-save' : 'fa fa-reply')
            ->buttonClass('btn btn-success');
        $toolbar->linkButton('back', 'JTOOLBAR_CANCEL')
            ->url('index.php?option=com_ticketstation&controller=boxoffice&task=edit&cid=' . $ordercode)
            ->icon('icon-times')
            ->buttonClass('btn btn-danger');
        Docs::toolbarButton('boxoffice-refund');

        $this->items         = $items;
        $this->data          = $data;
        $this->config        = $this->get('config');
        $this->totals        = $totals;
        $this->refund        = $refund;
        $this->proposal      = $proposal;
        $this->paidAmount    = $paidAmount;
        $this->refunded      = $refunded;
        $this->remaining     = max(0.0, round($paidAmount - $refunded, PaymentCurrencies::decimals()));
        $this->providerPayment = Refund::paymentId($ordercode);
        $this->waitingTreatments = [];

        foreach (Refund::forOrder($ordercode) as $other)
        {
            if (Refund::isWaiting($other))
            {
                $this->waitingTreatments = array_replace($this->waitingTreatments, array_map('intval', (array) json_decode($other->treatments, true)));
            }
        }

        parent::display($tpl);
    }

    /**
     * The toolbar of an order. Only the actions that apply to the order's current state are
     * offered (see OrderActions): a paid order can't be marked as paid again, tickets can only
     * be downloaded once they exist, sent as after payment until they all were, and resent
     * once they were.
     *
     * @param   object  $status  See _displayForm().
     */
    private function addFormToolbar($status)
    {
        ToolBarHelper::title(Text::_('COM_TICKETSTATION_BOXOFFICE_VIEW_ORDER_DETAILS'), 'fa fa-money-bill-alt');

        $toolbar = Toolbar::getInstance('toolbar');

        // Payment. Without the right to register payments a payment request remains (only for
        // an order that isn't paid and while online payments are on), and the invoice.
        $payment = AclGate::can('ticketstation.payment');
        $request = OrderActions::canRequestPayment($status->actions) && Shop::paymentsOn();

        $dropdown = $toolbar->dropdownButton('payment-group')
            ->text('COM_TICKETSTATION_BOXOFFICE_PAYMENT')
            ->toggleSplit(false)
            ->icon('fa fa-credit-card')
            ->buttonClass('btn btn-action');

        $childBar = $dropdown->getChildToolbar();

        // As in the list: ask for the money first, then register money received yourself.
        if ($request)
        {
            $childBar->standardButton('sendpaymentrequest', 'COM_TICKETSTATION_RESEND_PAYMENT', 'sendpaymentrequest')
                ->icon('fa fa-share');
        }

        // Complete Order also finishes a paid order whose tickets weren't all created or sent.
        if ($payment && OrderActions::canComplete($status->actions))
        {
            $childBar->standardButton('completeorder', 'COM_TICKETSTATION_TOOLBAR_FULL_PROCESS', 'completeorder')
                ->icon('fa fa-cube');
        }

        if ($payment && OrderActions::canMarkPaid($status->actions))
        {
            $childBar->standardButton('payment', 'COM_TICKETSTATION_BOXOFFICE_MARK_PAID', 'payment')
                ->icon('fa fa-thumbs-up');
        }

        if ($payment && $status->paid !== 0)
        {
            $childBar->standardButton('nopayment', 'COM_TICKETSTATION_BOXOFFICE_MARK_UNPAID', 'nopayment')
                ->icon('fa fa-thumbs-down');
        }

        if ($payment && $status->paid === 1 && $status->refundable)
        {
            $childBar->divider();
            $childBar->linkButton('refundform', 'COM_TICKETSTATION_REFUND_BUTTON')
                ->url('index.php?option=com_ticketstation&controller=boxoffice&task=refundform&cid=' . (int) $status->ordercode)
                ->icon('fa fa-reply');
        }

        // The invoice: creates it when the order has none yet, and emails it.
        if ($request || $payment)
        {
            $childBar->divider();
        }

        $childBar->standardButton('sendinvoice', 'COM_TICKETSTATION_TOOLBAR_SEND_INVOICE', 'sendinvoice')
            ->icon('fa fa-file-alt');

        // Tickets: only for a paid order, as the scanner only accepts tickets of paid orders.
        // What is used most first; making the files again is the exception.
        if ($status->paid === 1)
        {
            $dropdown = $toolbar->dropdownButton('tickets-group')
                ->text('COM_TICKETSTATION_BOXOFFICE_TICKETS')
                ->toggleSplit(false)
                ->icon('fa fa-ticket-alt')
                ->buttonClass('btn btn-action');

            $childBar = $dropdown->getChildToolbar();

            if ($status->pdf)
            {
                // Two mails: the one sent after payment (with the invoice when that is on), as
                // long as not all tickets got it, or the separate "resending" mail once they
                // were sent.
                if (OrderActions::canSendTickets($status->actions))
                {
                    $childBar->standardButton('sendingticket', 'COM_TICKETSTATION_BOXOFFICE_SEND_TICKETS', 'sendingticket')
                        ->icon('fa fa-envelope');
                }

                if ($status->actions->sent > 0)
                {
                    $childBar->standardButton('sendticketcopy', 'COM_TICKETSTATION_TOOLBAR_RESEND_TICKETS', 'sendticketcopy')
                        ->icon('fa fa-paper-plane');
                }

                $childBar->standardButton('downloadtickets', 'COM_TICKETSTATION_TOOLBAR_DOWNLOAD_TICKETS', 'downloadtickets')
                    ->icon('fa fa-download');
                $childBar->divider();
            }

            // The tickets keep their QR codes, so this is safe for tickets already sent.
            $childBar->standardButton('processticket', 'COM_TICKETSTATION_TOOLBAR_CREATE_TICKETS', 'processticket')
                ->icon('fa fa-file-pdf');
        }

        // The order itself: only useful while it is unpaid or pending, the orders the cleanup removes.
        if ($status->keep === 1)
        {
            $toolbar->standardButton('allowremoval', 'COM_TICKETSTATION_BOXOFFICE_ALLOW_REMOVAL', 'allowremoval')
                ->icon('fa fa-broom');
        }
        elseif (in_array($status->paid, [0, 3], true))
        {
            $toolbar->standardButton('keep', 'COM_TICKETSTATION_BOXOFFICE_KEEP', 'keep')
                ->icon('fa fa-thumbtack');
        }

        ToolBarHelper::cancel('cancel', 'JTOOLBAR_CLOSE');
        Docs::toolbarButton('boxoffice-order');
    }

    /**
     * Whether the order's ticket file exists, as downloadtickets and sendticketcopy use it:
     * the combined file of the order, or the file of its single ticket.
     */
    private function ticketFileExists($ordercode, array $data)
    {
        if (file_exists(Tickets::combinedPath($ordercode)))
        {
            return true;
        }

        return isset($data[0]) && file_exists(Tickets::singlePath($ordercode));
    }

}
