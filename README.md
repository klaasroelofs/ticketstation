# Ticketstation for Joomla

Ticket sales for Joomla 6: events, seated and unseated tickets, a shopping basket, Mollie and Stripe payments, PDF tickets and invoices, a box office and ticket scanning. Everything runs on your own site, with no fee per ticket sold.

Ticketstation is listed in the Joomla Extensions Directory: [Ticketstation on the JED](https://extensions.joomla.org/extension/calendars-a-events/ticketstation/). Reviews there are very welcome.

## Features

- **Events and tickets**: events with venues, seated events with a seat map editor, unseated events with ticket types and capacities, price categories and sections per ticket (such as Adult and Child, or Stalls and Balcony, with optional early bird prices), and a waiting list for sold-out unseated events.
- **Ordering**: a shopping basket and checkout on your own site, in steps or on one page, with a basket module for any template position.
- **Coupons**: discount coupons, unique codes in bulk with an export to Excel or CSV, early access codes for a pre-sale to members or sponsors, and codes redeemed at the desk in a booking.
- **Payments**: Mollie (payment methods chosen by the customer at checkout, refunds from the box office) and Stripe Checkout out of the box, and other payment providers as plugins: see [developer/payment-plugins.md](developer/payment-plugins.md).
- **Tickets and invoices**: PDF tickets with a QR code on a design you set up yourself, invoices, a reminder mail before the event, and Apple Wallet and Google Wallet passes with live updates.
- **Box office**: orders, payments, refunds, bookings, resending tickets, and a lost-tickets page for customers.
- **Customer portal**: an optional "My orders" page where customers see their orders, download their tickets and invoices, and send some or all of their tickets on by mail, with or without a Joomla account.
- **At the door**: ticket scanning in the browser, with a scan overview per event.
- **Test mode**: one shop-wide Live | Test switch; test orders, payments and customers stay apart from the live data and can be deleted in one go.
- **Example data**: eight example events in one click, each showing a different ticket setup, with seat charts, test orders and coupons; removed again in one click.
- **Backend**: a control panel, widgets for Joomla's own dashboard, lists that all search, filter and sort the same way, built-in documentation, and Dutch and English translations.

Ticketstation ships as one Joomla package, `pkg_ticketstation`, which contains:

| Extension | Folder |
|---|---|
| `com_ticketstation` (component) | [`packages/com_ticketstation`](packages/com_ticketstation) |
| `mod_ticketstation_basket` (basket module): shows the visitor's cart as a compact icon or a full cart | [`packages/mod_ticketstation_basket`](packages/mod_ticketstation_basket) |
| `mod_ticketstation_dashboard` (administrator module): puts Ticketstation on Joomla's dashboard, as widgets for what needs attention, the sales figures, the upcoming events, quick links, how far the entrance is on the day of an event and the latest orders | [`packages/mod_ticketstation_dashboard`](packages/mod_ticketstation_dashboard) |
| `mod_ticketstation_testmode` (administrator module): a bar at the top of the backend while the shop is in test mode | [`packages/mod_ticketstation_testmode`](packages/mod_ticketstation_testmode) |
| `plg_task_ticketstation` (task plugin): scheduled tasks for the reminder mail and the wallet updates | [`packages/plg_task_ticketstation`](packages/plg_task_ticketstation) |
| `plg_system_ticketstation` (system plugin): answers the Apple Wallet web service for live updates, and removes the addresses linked to a customer portal account when that account is deleted | [`packages/plg_system_ticketstation`](packages/plg_system_ticketstation) |
| `plg_ticketstationpayment_mollie` (payment plugin): takes payments, refunds and chargebacks through Mollie | [`packages/plg_ticketstationpayment_mollie`](packages/plg_ticketstationpayment_mollie) |
| `plg_ticketstationpayment_stripe` (payment plugin): takes payments, refunds and disputes through Stripe Checkout | [`packages/plg_ticketstationpayment_stripe`](packages/plg_ticketstationpayment_stripe) |

The package installs all eight together. Keep the system plugin enabled when you use live updates for Apple Wallet or Joomla accounts in the customer portal. For the reminder mail and the wallet updates, create the Ticketstation tasks under System → Scheduled Tasks (reminders hourly, wallet updates every 15 minutes).

Requirements: Joomla 6, PHP 8.3 or newer with the GD extension.

## Installing and updating

Download `pkg_ticketstation_<version>.zip` from the [latest release](https://github.com/klaasroelofs/ticketstation/releases/latest) and install it through System → Install → Extensions. After that, Joomla reports new releases under System → Update → Extensions and shows the release notes after each update.

## Building

The build script is PowerShell, so it runs on Windows (or anywhere PowerShell is installed).

```
cd packages/com_ticketstation/site
composer install --no-dev
cd ../../plg_ticketstationpayment_mollie
composer install --no-dev
cd ../..
powershell -ExecutionPolicy Bypass -File build/build.ps1
```

This writes `dist/pkg_ticketstation_<version>.zip` and the update feed `dist/pkg_ticketstation_update.xml`.

For publishing a release, see [RELEASING.md](RELEASING.md). Bundled third-party libraries are listed in [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md).

## License

GNU General Public License v3.
