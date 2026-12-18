<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Administrator\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Uri\Uri;
use Ticketstation\Component\Ticketstation\Administrator\Helper\AclGate;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Amount;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Availability;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Config;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Coupon;
use Ticketstation\Component\Ticketstation\Administrator\Helper\EarlyAccess;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Order;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Ordercode;
use Ticketstation\Component\Ticketstation\Administrator\Helper\OrderTotals;
use Ticketstation\Component\Ticketstation\Administrator\Helper\PaymentAPI;
use Ticketstation\Component\Ticketstation\Administrator\Helper\SeatplanSettings;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Shop;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Ticket;
use Ticketstation\Component\Ticketstation\Administrator\Helper\TicketstationFunctions;

/**
 * Admin "new reservation" wizard: event/ticket -> quantity or seat selection -> customer ->
 * complete (paid/not yet paid). Mirrors the frontend cart/checkout flow but runs entirely
 * against the admin session, so it never touches the site session.
 *
 * @since 1.8.0
 */
class ReservationController extends BaseController
{
    private const SESSION_KEY = 'ticketstation.reservation';

    /**
     * Starts a brand new reservation: clears any previous wizard state and generates a fresh
     * temporary ordercode, then shows step 1 (event/ticket selection). When called with an
     * eventid (see complete()'s "start a new reservation immediately" redirect), that event is
     * preselected on step 1 instead of the picker starting empty. With a ticketid as well, step 1
     * is skipped while that ticket can still be booked; otherwise step 1 shows its event.
     */
    public function start()
    {
        $app      = Factory::getApplication();
        $eventid  = $app->getInput()->getInt('eventid', 0);
        $ticketid = $app->getInput()->getInt('ticketid', 0);

        $this->setState([]);

        $ordercode = (new Ordercode)->getTemporaryOrdercode();
        (new Ordercode)->setOrdercode($ordercode);

        if ($eventid && $ticketid)
        {
            // The same check step 1 makes: a ticket of this event that hasn't ended and has
            // tickets or seats left.
            foreach ($this->getModel('Reservation')->getTicketsForEvent($eventid) as $ticket)
            {
                if ((int) $ticket->ticketid === $ticketid && $ticket->available > 0)
                {
                    $this->setState(['ticketid' => $ticketid, 'eventid' => $eventid]);

                    $layout = $ticket->show_seatplans == 1 ? 'seatplan' : 'quantity';

                    $this->setRedirect(Uri::base() . 'index.php?option=com_ticketstation&view=reservation&layout=' . $layout);

                    return;
                }
            }

            $app->enqueueMessage(Text::_('COM_TICKETSTATION_RESERVATION_TICKET_UNAVAILABLE'), 'warning');
        }

        $redirect = 'index.php?option=com_ticketstation&view=reservation';

        if ($eventid)
        {
            $redirect .= '&eventid=' . $eventid;
        }

        $this->setRedirect(Uri::base() . $redirect);
    }

    /**
     * Cancels the reservation in progress: removes any order rows already written for this
     * ordercode, frees any booked seats, and clears the wizard state.
     */
    public function cancel()
    {
        // Reached via a plain GET link in every reservation wizard step's
        // template - check the token as a query param, not just POST.

        $ordercode = $this->getOrdercode();

        if ($ordercode)
        {
            $this->getModel('Reservation')->removeOrderRowsForOrdercode($ordercode);
        }

        $this->setState([]);
        Factory::getApplication()->getSession()->clear('ordercode');

        $this->setRedirect(Uri::base() . 'index.php?option=com_ticketstation&view=controlpanel');
    }

    /**
     * Step 1 -> step 2: stores the chosen ticket and routes to the quantity step or the seat
     * selection step, depending on whether the ticket has a seatplan.
     */
    public function selectTicket()
    {

        $app    = Factory::getApplication();
        $jinput = $app->getInput();

        $ticketid = $jinput->getInt('ticketid', 0);

        if (! $ticketid || ! $this->getOrdercode())
        {
            $app->enqueueMessage(Text::_('COM_TICKETSTATION_RESERVATION_NO_TICKET_SELECTED'), 'error');
            $this->setRedirect(Uri::base() . 'index.php?option=com_ticketstation&view=reservation');

            return;
        }

        $ticket = (new Ticket)->getTicketDetailsById($ticketid);

        // A child of a seated ticket is sold through its parent's seat chart.
        if ($ticket && $ticket->parent > 0)
        {
            $parent = (new Ticket)->getTicketDetailsById((int) $ticket->parent);

            if ($parent && $parent->show_seatplans == 1)
            {
                $ticket   = $parent;
                $ticketid = (int) $parent->ticketid;
            }
        }

        if (! $ticket)
        {
            $app->enqueueMessage(Text::_('COM_TICKETSTATION_RESERVATION_NO_TICKET_SELECTED'), 'error');
            $this->setRedirect(Uri::base() . 'index.php?option=com_ticketstation&view=reservation');

            return;
        }

        $state             = $this->getState();
        $state['ticketid'] = $ticketid;
        $state['eventid']  = $ticket->eventid;
        $this->setState($state);

        $layout = $ticket->show_seatplans == 1 ? 'seatplan' : 'quantity';

        $this->setRedirect(Uri::base() . 'index.php?option=com_ticketstation&view=reservation&layout=' . $layout);
    }

    /**
     * Step 2a: adds the requested number of non-seatplan order rows, mirroring
     * site/src/Controller/OrderController.php::buyticket() but for the admin session.
     */
    public function addQuantity()
    {

        $app    = Factory::getApplication();
        $jinput = $app->getInput();
        $model  = $this->getModel('Reservation');

        $ordercode = $this->getOrdercode();
        $state     = $this->getState();
        $ticketid  = (int) ($state['ticketid'] ?? 0);
        $amount    = $jinput->getInt('amount', 0);

        if (! $ordercode || ! $ticketid || $amount < 1)
        {
            $app->enqueueMessage(Text::_('COM_TICKETSTATION_RESERVATION_INVALID_QUANTITY'), 'error');
            $this->setRedirect(Uri::base() . 'index.php?option=com_ticketstation&view=reservation&layout=quantity');

            return;
        }

        $ticket  = (new Ticket)->getTicketDetailsById($ticketid);
        $pricing = (new Amount)->calculateVatFromPrice($ticket->ticketprice, $ticket->vat_percentage);

        if ($amount > Availability::forPurchase($ticketid))
        {
            $app->enqueueMessage(Text::_('COM_TICKETSTATION_EVENT_SOLD_OUT'), 'error');
            $this->setRedirect(Uri::base() . 'index.php?option=com_ticketstation&view=reservation&layout=quantity');

            return;
        }

        // All rows or none, while the capacity still allows it (see Availability::reserve()).
        $saved = Availability::reserve($ticketid, $amount, fn () => (bool) $model->insertOrderRow([
            'ordercode'           => $ordercode,
            'ticketid'            => $ticketid,
            'eventid'             => $ticket->eventid,
            'price'               => $ticket->ticketprice,
            'vat'                 => $pricing['vat_amount'],
            'price_excluding_vat' => $pricing['price_excluding_vat'],
            'vat_percentage'      => $pricing['vat_percentage'],
            'requires_seat'       => 0,
            'orderdate'           => date('Y-m-d H:i:s'),
            // Left empty: the request comes from the admin, not from the customer.
            'ipaddress'           => '',
        ]));

        if (! $saved)
        {
            $app->enqueueMessage(Text::_('COM_TICKETSTATION_RESERVATION_SAVE_FAILED'), 'error');
            $this->setRedirect(Uri::base() . 'index.php?option=com_ticketstation&view=reservation&layout=quantity');

            return;
        }

        $this->setRedirect(Uri::base() . 'index.php?option=com_ticketstation&view=reservation&layout=customer');
    }

    /**
     * Step 2b (AJAX): reserves a single seat, mirroring the non-multiseat branch of
     * site/src/Controller/OrderseatedController.php::makeReservation() for the admin session.
     */
    public function makeReservation()
    {

        $app    = Factory::getApplication();
        $jinput = $app->getInput();
        $model  = $this->getModel('Reservation');

        $coordId   = $jinput->getInt('id', 0);
        $ordercode = $this->getOrdercode();

        if (! $ordercode)
        {
            echo json_encode(['error' => '1', 'msg' => Text::_('COM_TICKETSTATION_NO_DATABASE_SESSION'), 'id' => 0]);
            $app->close();
        }

        $seat = $model->getSeatWithSettings($coordId);

        // Taken: sold, or held by someone picking it right now. A blocked seat without an
        // order can be booked here (the page asks for confirmation first).
        if (! $seat || $seat->orderid > 0 || ($seat->booked == 1 && $seat->blocked != 1))
        {
            echo json_encode(['error' => '1', 'msg' => Text::_('COM_TICKETSTATION_THIS_SEAT_IS_TAKEN'), 'id' => $coordId]);
            $app->close();
        }

        // A section seat sells its child ticket; a free seat the price category picked above
        // the chart (or the most expensive one), as in the storefront.
        $categoryId = (int) $seat->parent === 0 ? $jinput->getInt('categoryid', 0) : 0;
        $ticketid   = SeatplanSettings::ticketForSeat($seat, $categoryId);
        $ticket     = $ticketid ? (new Ticket)->getTicketDetailsById($ticketid) : null;

        if (! $ticket)
        {
            echo json_encode(['error' => '1', 'msg' => Text::_('COM_TICKETSTATION_RESERVATION_SAVE_FAILED'), 'id' => $coordId]);
            $app->close();
        }

        // Mirrors addQuantity() above - without this, seated orders never get a vat/vat_percentage/
        // price_excluding_vat value at all (they default to NULL), so invoices for seated
        // tickets always show 0% VAT regardless of what's configured on the ticket.
        $pricing = (new Amount)->calculateVatFromPrice($ticket->ticketprice, $ticket->vat_percentage);

        $orderid = $model->insertOrderRow([
            'ordercode'           => $ordercode,
            'ticketid'            => $ticketid,
            'eventid'             => $ticket->eventid,
            'price'               => $ticket->ticketprice,
            'vat'                 => $pricing['vat_amount'],
            'price_excluding_vat' => $pricing['price_excluding_vat'],
            'vat_percentage'      => $pricing['vat_percentage'],
            'requires_seat'       => 1,
            'seat_sector'         => $coordId,
            'orderdate'           => date('Y-m-d H:i:s'),
            // Left empty: the request comes from the admin, not from the customer.
            'ipaddress'           => '',
        ]);

        if (! $orderid)
        {
            echo json_encode(['error' => '1', 'msg' => Text::_('COM_TICKETSTATION_RESERVATION_SAVE_FAILED'), 'id' => $coordId]);
            $app->close();
        }

        if (! $model->updateSeatCoords($orderid, $coordId))
        {
            $model->deleteOrderRow((int) $orderid);

            echo json_encode(['error' => '1', 'msg' => Text::_('COM_TICKETSTATION_THIS_SEAT_IS_TAKEN'), 'id' => $coordId]);
            $app->close();
        }

        // Seats picked earlier on this page get the same, fresh orderdate.
        $model->touchOrderRows((string) $ordercode);

        $state             = $this->getState();
        $state['eventid']  = $ticket->eventid;
        $state['ticketid'] = SeatplanSettings::owner($seat);
        $this->setState($state);

        echo json_encode([
            'error'  => '0',
            'msg'    => Text::_('COM_TICKETSTATION_SEAT_HAS_BEEN_ORDERED'),
            'id'     => $coordId,
            'seatid' => $seat->row_name !== '' ? $seat->row_name . $seat->seatid : $seat->seatid,
        ]);
        $app->close();
    }

    /**
     * Step 2b (AJAX): releases a previously reserved seat, mirroring
     * site/src/Controller/OrderseatedController.php::removeseat().
     */
    public function removeSeat()
    {

        $app    = Factory::getApplication();
        $jinput = $app->getInput();
        $model  = $this->getModel('Reservation');

        $coordId   = $jinput->getInt('id', 0);
        $ordercode = $this->getOrdercode();

        $order = $model->getOrderBySeat((string) $ordercode, $coordId);

        if (! $order || ! $order->orderid)
        {
            echo json_encode(['error' => '1', 'msg' => Text::_('COM_TICKETSTATION_THIS_IS_NOT_YOUR_ORDER'), 'id' => $coordId]);
            $app->close();
        }

        $model->deleteOrderRow((int) $order->orderid);
        $model->freeSeatCoords($coordId);

        echo json_encode(['error' => '0', 'msg' => Text::_('COM_TICKETSTATION_THIS_SEAT_IS_REMOVED'), 'id' => $coordId]);
        $app->close();
    }

    /**
     * Step 2b (AJAX): releases every seat of the open seat chart in one go, as removeSeat() does
     * for one. Seats of another chart in the same reservation and tickets without a seat stay.
     */
    public function removeSeats()
    {
        $app       = Factory::getApplication();
        $model     = $this->getModel('Reservation');
        $ordercode = (string) $this->getOrdercode();
        $chart     = (int) ($this->getState()['ticketid'] ?? 0);
        $removed   = [];

        if ($ordercode !== '' && $chart)
        {
            foreach ($model->getReservationLines($ordercode) as $line)
            {
                if (! $line->seated || $line->owner !== $chart)
                {
                    continue;
                }

                foreach ($line->seats as $seat)
                {
                    $model->deleteOrderRow($seat->orderid);
                    $model->freeSeatCoords($seat->sector);

                    $removed[] = $seat->sector;
                }
            }
        }

        echo json_encode(['error' => '0', 'msg' => Text::_('COM_TICKETSTATION_THIS_SEAT_IS_REMOVED'), 'removed' => $removed]);
        $app->close();
    }

    /**
     * Removes a line of the reservation from any step (link with token): a seat by its
     * orderid, or the rows without a seat of one ticket type by its ticketid. Then back to the
     * step the admin was on.
     */
    public function removeRow()
    {
        $app       = Factory::getApplication();
        $jinput    = $app->getInput();
        $model     = $this->getModel('Reservation');
        $ordercode = (string) $this->getOrdercode();
        $orderid   = $jinput->getInt('orderid', 0);
        $ticketid  = $jinput->getInt('ticketid', 0);

        if ($orderid)
        {
            $order = $model->getOrderRow($ordercode, $orderid);

            if ($order)
            {
                $model->deleteOrderRow((int) $order->orderid);

                if ($order->seat_sector)
                {
                    $model->freeSeatCoords((int) $order->seat_sector);
                }
            }
        }
        elseif ($ticketid)
        {
            $model->deleteTicketRows($ordercode, $ticketid);
        }

        // Steps 3 and 4 need tickets: with none left, back to step 1 (not the "expired" notice).
        $layout = $jinput->getCmd('return', 'default');

        if (! in_array($layout, ['quantity', 'seatplan', 'customer', 'confirm'], true)
            || (in_array($layout, ['customer', 'confirm'], true) && ! $model->getOrderSummary($ordercode)))
        {
            $layout = 'default';
        }

        $this->setRedirect(Uri::base() . 'index.php?option=com_ticketstation&view=reservation' . ($layout === 'default' ? '' : '&layout=' . $layout));
    }

    /**
     * Step 2b (AJAX): sells a free seat of this reservation in another price category, as
     * site/src/Controller/OrderseatedController.php::updateSeat() does for the storefront.
     */
    public function updateSeat()
    {
        $app    = Factory::getApplication();
        $jinput = $app->getInput();
        $model  = $this->getModel('Reservation');

        $order = $model->getOrderRow((string) $this->getOrdercode(), $jinput->getInt('orderid', 0));
        $seat  = ($order && $order->seat_sector) ? SeatplanSettings::forSeat((int) $order->seat_sector) : null;

        // Only a price category of the seat's chart is valid, and only for a free seat.
        $categoryId = $jinput->getInt('categoryid', 0);
        $ticket     = null;

        if ($seat && (int) $seat->parent === 0 && $categoryId && SeatplanSettings::ticketForSeat($seat, $categoryId) === $categoryId)
        {
            $ticket = (new Ticket)->getTicketDetailsById($categoryId);
        }

        if (! $ticket)
        {
            echo json_encode(['error' => '1', 'msg' => Text::_('COM_TICKETSTATION_RESERVATION_SAVE_FAILED')]);
            $app->close();
        }

        $pricing = (new Amount)->calculateVatFromPrice($ticket->ticketprice, $ticket->vat_percentage);

        $saved = $model->changeOrderTicket((int) $order->orderid, [
            'ticketid'            => $ticket->ticketid,
            'price'               => $ticket->ticketprice,
            'vat'                 => $pricing['vat_amount'],
            'price_excluding_vat' => $pricing['price_excluding_vat'],
            'vat_percentage'      => $pricing['vat_percentage'],
        ]);

        echo json_encode($saved
            ? ['error' => '0', 'msg' => Text::_('COM_TICKETSTATION_RESERVATION_SEAT_CHANGED')]
            : ['error' => '1', 'msg' => Text::_('COM_TICKETSTATION_RESERVATION_SAVE_FAILED')]);
        $app->close();
    }

    /**
     * AJAX: the reservation so far as grouped lines (layouts/lines.php), for the seat chart to
     * show after each change.
     */
    public function lines()
    {
        $app   = Factory::getApplication();
        $chart = (int) ($this->getState()['ticketid'] ?? 0);

        echo LayoutHelper::render('lines', [
            'lines'      => $this->getModel('Reservation')->getReservationLines((string) $this->getOrdercode()),
            'config'     => (new Config)->get(['priceformat', 'valuta']),
            'chart'      => $chart,
            'categories' => $chart ? SeatplanSettings::priceCategories($chart) : [],
            'return'     => 'seatplan',
        ], JPATH_ADMINISTRATOR . '/components/com_ticketstation/tmpl/reservation/layouts');

        $app->close();
    }

    /**
     * AJAX ping from every wizard step (assets/js/reservation.js) while the page is open: keeps
     * the reservation's tickets out of the automatic cleanup of unfinished orders, see
     * ReservationModel::touchOrderRows().
     */
    public function touch()
    {
        $app       = Factory::getApplication();
        $ordercode = $this->getOrdercode();
        $rows      = $ordercode ? $this->getModel('Reservation')->touchOrderRows((string) $ordercode) : 0;

        echo json_encode(['rows' => $rows]);
        $app->close();
    }

    /**
     * Step 2b -> step 3: the admin is done picking seats.
     */
    public function finishSeats()
    {
        $app       = Factory::getApplication();
        $ordercode = $this->getOrdercode();

        if (! $ordercode || count($this->getModel('Reservation')->getOrderSummary($ordercode)) < 1)
        {
            $app->enqueueMessage(Text::_('COM_TICKETSTATION_RESERVATION_NO_SEATS_SELECTED'), 'error');
            $this->setRedirect(Uri::base() . 'index.php?option=com_ticketstation&view=reservation&layout=seatplan');

            return;
        }

        $this->setRedirect(Uri::base() . 'index.php?option=com_ticketstation&view=reservation&layout=customer');
    }

    /**
     * Step 3 -> step 4: finds or creates the client and remembers them for the complete() step.
     */
    public function saveCustomer()
    {

        $app    = Factory::getApplication();
        $jinput = $app->getInput();
        $model  = $this->getModel('Reservation');

        $ordercode = $this->getOrdercode();

        $name         = $jinput->getString('name', '');
        $emailaddress = $jinput->getString('emailaddress', '');
        $phonenumber  = $jinput->getString('phonenumber', '');
        // Optional; the same 35 characters as the field on the Box Office order screen.
        $reference    = mb_substr(trim($jinput->getString('orderreference', '')), 0, 35);

        $data = [
            'name'         => $name,
            'emailaddress' => $emailaddress,
            'phonenumber'  => $phonenumber,
        ];

        if (! $ordercode || $data['name'] === '' || $data['emailaddress'] === '')
        {
            $app->enqueueMessage(Text::_('COM_TICKETSTATION_RESERVATION_CUSTOMER_REQUIRED'), 'error');
            $this->setRedirect(Uri::base() . 'index.php?option=com_ticketstation&view=reservation&layout=customer');

            return;
        }

        if ($this->restartIfExpired($ordercode))
        {
            return;
        }

        $clientid = $model->findOrCreateClient($data);

        if (! $clientid)
        {
            $app->enqueueMessage(Text::_('COM_TICKETSTATION_RESERVATION_SAVE_FAILED'), 'error');
            $this->setRedirect(Uri::base() . 'index.php?option=com_ticketstation&view=reservation&layout=customer');

            return;
        }

        $state             = $this->getState();
        $state['clientid'] = $clientid;
        // Kept alongside clientid (rather than re-derived from the clients table) so that
        // navigating Back to this step re-shows exactly what was typed, and step 4 can display
        // it for review, even though findOrCreateClient() may have matched an existing client
        // whose stored name/phone could differ slightly.
        $state['customer'] = [
            'name'           => $name,
            'emailaddress'   => $emailaddress,
            'phonenumber'    => $phonenumber,
            // Stored when the reservation is completed: the order only gets its final ordercode,
            // which the reference hangs on, in Order::update().
            'orderreference' => $reference,
        ];
        $this->setState($state);

        $this->setRedirect(Uri::base() . 'index.php?option=com_ticketstation&view=reservation&layout=confirm');
    }

    /**
     * Step 4: puts a coupon code on the reservation, with the same checks as the code field of
     * the cart (Coupon::check(): validity, expiry, start of access, the tickets it counts for,
     * its limits, discount once per code). A code without discount (early access only) is
     * refused: staff can book every ticket anyway.
     */
    public function applyCoupon()
    {
        $app       = Factory::getApplication();
        $ordercode = $this->getOrdercode();
        $code      = trim($app->getInput()->getString('couponcode', ''));
        $back      = Uri::base() . 'index.php?option=com_ticketstation&view=reservation&layout=confirm';

        if (! $ordercode)
        {
            $this->setRedirect(Uri::base() . 'index.php?option=com_ticketstation&view=reservation');

            return;
        }

        if ($this->restartIfExpired($ordercode))
        {
            return;
        }

        // Coupon::check() reports in the customer's words, which live in the site language file.
        $app->getLanguage()->load('com_ticketstation', JPATH_SITE);

        $coupon = $code === '' ? null : Coupon::find($code);

        if ($coupon && (int) $coupon->coupon_type === EarlyAccess::TYPE_NONE)
        {
            $app->enqueueMessage(Text::_('COM_TICKETSTATION_RESERVATION_COUPON_NO_DISCOUNT'), 'error');
        }
        elseif ((new Coupon)->check($code, true))
        {
            $totals = OrderTotals::get($ordercode);

            if ($totals->discount > 0)
            {
                $config = (new Config)->get(['priceformat', 'valuta']);
                $app->enqueueMessage(Text::sprintf('COM_TICKETSTATION_RESERVATION_COUPON_APPLIED', Coupon::normalise($code), TicketstationFunctions::showprice($config->priceformat, $totals->discount, $config->valuta)));
            }
        }

        $this->setRedirect($back);
    }

    /**
     * Step 4: takes the coupon off the reservation again, e.g. after a typing error.
     */
    public function removeCoupon()
    {
        $ordercode = $this->getOrdercode();

        if ($ordercode && ! $this->restartIfExpired($ordercode))
        {
            Coupon::remove((int) $ordercode);
            Factory::getApplication()->enqueueMessage(Text::_('COM_TICKETSTATION_RESERVATION_COUPON_REMOVED'));
            $this->setRedirect(Uri::base() . 'index.php?option=com_ticketstation&view=reservation&layout=confirm');
        }
    }

    /**
     * Step 4: finalizes the ordercode via the same Order::update() the frontend checkout uses,
     * and - when "already paid" was chosen - marks it paid and immediately creates + sends the
     * tickets via the same PaymentAPI methods the Boxoffice screen already uses. When "not yet
     * paid" is chosen, the order is left unpaid for later processing via Boxoffice, or - with
     * "Send payment link" - the customer is mailed a payment link right away.
     */
    public function complete()
    {

        $app    = Factory::getApplication();
        $jinput = $app->getInput();

        $ordercode = $this->getOrdercode();
        $state     = $this->getState();
        $clientid  = (int) ($state['clientid'] ?? 0);
        $paid      = $jinput->getInt('paid', 1);
        // Only for an order that isn't paid; off unless asked for.
        $sendLink  = $paid != 1 && $jinput->getBool('send_link', false);
        $startNew  = $jinput->getBool('start_new', true);
        // "For the same event" and "For the same ticket" only count when the switch above them is on.
        $sameEvent  = $startNew && $jinput->getBool('same_event', true);
        $sameTicket = $sameEvent && $jinput->getBool('same_ticket', true);

        if (! $ordercode || ! $clientid)
        {
            $app->enqueueMessage(Text::_('COM_TICKETSTATION_RESERVATION_SAVE_FAILED'), 'error');
            $this->setRedirect(Uri::base() . 'index.php?option=com_ticketstation&view=reservation');

            return;
        }

        // Without this, Order::update() below happily "completes" an order with no rows: it
        // takes a final ordercode, logs the order as created and, when paid, sends the customer
        // a ticket email without tickets.
        if ($this->restartIfExpired($ordercode))
        {
            return;
        }

        // Saving as paid sends the tickets, which needs the right to register payments.
        if ($paid == 1 && ! AclGate::can('ticketstation.payment'))
        {
            $app->enqueueMessage(Text::_('COM_TICKETSTATION_RESERVATION_PAID_NOT_ALLOWED'), 'error');
            $this->setRedirect(Uri::base() . 'index.php?option=com_ticketstation&view=reservation&layout=confirm');

            return;
        }

        if (! (new Order)->update($clientid, $ordercode))
        {
            $app->enqueueMessage(Text::_('COM_TICKETSTATION_RESERVATION_SAVE_FAILED'), 'error');
            $this->setRedirect(Uri::base() . 'index.php?option=com_ticketstation&view=reservation&layout=confirm');

            return;
        }

        // Order::update() rewrites the ordercode to its final value and stores that in the
        // session - read it back so the rest of this method (and the redirect) use it.
        $finalOrdercode = Factory::getApplication()->getSession()->get('ordercode');

        // A reservation never has transaction costs, also when it is paid later through a
        // payment link.
        OrderTotals::capture($finalOrdercode, false);

        // Before the tickets are created below, as the ticket design can print the reference.
        $reference = (string) ($state['customer']['orderreference'] ?? '');

        if ($reference !== '')
        {
            $this->getModel('Boxoffice')->saveOrderReference((int) $finalOrdercode, $reference);
        }

        $linkSent = false;

        if ($paid == 1)
        {
            $payment = new PaymentAPI((int) $finalOrdercode);
            $payment->updateOrder();
            $payment->createTickets();
            $payment->sendTickets();
        }
        // Not paid: on request the customer gets a payment link straight away, exactly as
        // "Send payment request" in the Box Office sends it (order becomes Pending, cleanup period
        // starts now). A payment link can't be paid while online payments are off.
        elseif ($sendLink && Shop::paymentsOn())
        {
            $linkSent = $this->getModel('Boxoffice')->paymentResender([(int) $finalOrdercode]);
        }

        $lastEventId  = (int) ($state['eventid'] ?? 0);
        $lastTicketId = (int) ($state['ticketid'] ?? 0);

        $this->setState([]);
        Factory::getApplication()->getSession()->clear('ordercode');

        $app->enqueueMessage(Text::_('COM_TICKETSTATION_RESERVATION_COMPLETED'));

        if ($linkSent)
        {
            $app->enqueueMessage(Text::_('COM_TICKETSTATION_RESERVATION_LINK_SENT'));
        }

        if ($startNew)
        {
            $redirect = 'index.php?option=com_ticketstation&controller=reservation&task=start';

            if ($sameEvent && $lastEventId)
            {
                $redirect .= '&eventid=' . $lastEventId;

                if ($sameTicket && $lastTicketId)
                {
                    $redirect .= '&ticketid=' . $lastTicketId;
                }
            }

            $this->setRedirect(Uri::base() . $redirect);

            return;
        }

        $this->setRedirect(
            Uri::base() . 'index.php?option=com_ticketstation&controller=boxoffice&task=edit&cid=' . $finalOrdercode
        );
    }

    /**
     * Steps 3 and 4 are only reached with tickets in the reservation, so no rows left means the
     * automatic cleanup of unfinished orders removed them (the page was closed or the computer
     * slept longer than removal_hours). Then the wizard starts again with the same event.
     *
     * @return  boolean  true when the reservation was restarted and the caller must stop
     */
    private function restartIfExpired($ordercode): bool
    {
        if (count($this->getModel('Reservation')->getOrderSummary((string) $ordercode)) > 0)
        {
            return false;
        }

        // start() clears the wizard state and takes a fresh ordercode.
        $eventid = (int) ($this->getState()['eventid'] ?? 0);

        Factory::getApplication()->enqueueMessage(Text::_('COM_TICKETSTATION_RESERVATION_EXPIRED'), 'warning');
        $this->setRedirect(
            Uri::base() . 'index.php?option=com_ticketstation&controller=reservation&task=start' . ($eventid ? '&eventid=' . $eventid : '')
        );

        return true;
    }

    private function getOrdercode()
    {
        return Factory::getApplication()->getSession()->get('ordercode');
    }

    private function getState(): array
    {
        return Factory::getApplication()->getSession()->get(self::SESSION_KEY, []);
    }

    private function setState(array $state): void
    {
        Factory::getApplication()->getSession()->set(self::SESSION_KEY, $state);
    }
}
