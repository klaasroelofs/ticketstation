<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Site\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Attempts;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Config;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Coupon;
use Ticketstation\Component\Ticketstation\Administrator\Helper\CustomerNote;
use Ticketstation\Component\Ticketstation\Administrator\Helper\EarlyAccess;
use Ticketstation\Component\Ticketstation\Administrator\Helper\SeatOrphans;
use Ticketstation\Component\Ticketstation\Administrator\Helper\SiteCaptcha;
use Ticketstation\Component\Ticketstation\Administrator\Helper\TicketstationFunctions;
use Ticketstation\Component\Ticketstation\Administrator\Helper\User;
use Ticketstation\Component\Ticketstation\Administrator\Payment\PaymentStarter;
use Ticketstation\Component\Ticketstation\Site\Model\CheckoutModel;
use Ticketstation\Component\Ticketstation\Site\Service\CartPage;
use Ticketstation\Component\Ticketstation\Administrator\Helper\TestData;

/**
 * Ticketstation Checkout Controller
 * @since  0.2.11
 */
class CheckoutController extends BaseController
{
    /** User state with what the customer typed, when the form comes back with errors */
    public const STATE_DATA = 'com_ticketstation.checkout.data';

    /** User state with the errors per field (field name => message) */
    public const STATE_ERRORS = 'com_ticketstation.checkout.errors';

    /** User state with the payment method that was chosen, when the form comes back with errors */
    public const STATE_METHOD = 'com_ticketstation.checkout.method';

    /** The fields of the details form */
    public const FORM_FIELDS = ['gender', 'name', 'address', 'address2', 'address3', 'zipcode', 'city', 'country_id', 'phonenumber', 'emailaddress'];

    private $username;
    private $password;
    private $ordercode;
    private $email;

    function __construct()
    {
        parent::__construct();

        $jinput = Factory::getApplication()->getInput();

        $this->email    = $jinput->get('emailaddress', '0', 'raw');
        $this->name     = $jinput->get('name', '0', 'string');
        $this->password = $jinput->get('password', '0', 'raw');
        $this->username = $jinput->get('username', '0', 'username');

        $this->ordercode = Factory::getApplication()->getSession()->get('ordercode');
    }

    /**
     * Check and set a coupon code. The combined checkout page asks for it in the background
     * (format=raw) and gets the refreshed cart back; the cart page asks with a plain form and goes
     * back to the cart.
     *
     * @return bool
     *
     * @since 1.0.0
     */
    function coupon()
    {
        $app        = Factory::getApplication();
        $jinput     = $app->getInput();
        $couponcode = $jinput->get('couponcode', 'NONE', 'STRING');
        $inPage     = $jinput->getCmd('format', '') === 'raw';

        // The cart's note field travels along with the coupon form: the page reloads after a
        // coupon, and a note typed before it would otherwise be lost.
        if ($jinput->post->exists('remarks'))
        {
            (new CustomerNote)->save($this->ordercode, $jinput->post->get('remarks', '', 'raw'));
        }

        if ($couponcode == '')
        {
            $app->enqueueMessage(Text::_('COM_TICKETSTATION_EMPTY_COUPON'), 'error');
            $applied = false;
        }
        elseif (Attempts::blocked())
        {
            // The same brake as the early access field: either can be used to try codes.
            $app->enqueueMessage(Text::sprintf('COM_TICKETSTATION_CODE_TOO_MANY_ATTEMPTS', Attempts::MINUTES), 'error');
            $applied = false;
        }
        else
        {
            $applied = (new CheckoutModel())->checkCoupon($app->getInput()->post->getArray());
            $found   = Coupon::find((string) $couponcode);

            if ($applied)
            {
                $app->enqueueMessage(Text::_('COM_TICKETSTATION_COUPON_APPLIED_TO_CART'));
            }
            elseif (!$found)
            {
                // Only a code that doesn't exist counts as a guess, not one that doesn't fit the basket.
                Attempts::failed();
            }

            // An early access code typed here opens up its tickets as well, as if it were entered
            // on the ticket list.
            if ($found && (int) $found->early_access === 1 && EarlyAccess::code() === '')
            {
                if (EarlyAccess::enter((string) $couponcode) === '')
                {
                    // Even when the code doesn't fit the basket, say what it did do.
                    $app->enqueueMessage(Text::_('COM_TICKETSTATION_EARLY_ACCESS_ON'), 'info');
                }
            }
        }

        if ($inPage)
        {
            CartPage::respond($applied, ['error', 'warning', 'message', 'info']);
        }

        $itemid = TicketstationFunctions::getSiteItemid();
        $this->setRedirect(Route::_('index.php?option=com_ticketstation&view=cart' . ($itemid ? '&Itemid=' . $itemid : '')));

        return $applied;
    }

    function save()
    {

        $db     = Factory::getContainer()->get('DatabaseDriver');
        $app    = Factory::getApplication();
        $jinput = Factory::getApplication()->getInput();

        // Seats that leave a single empty seat: back to the seat-picking page.
        SeatOrphans::guard();

        // The note of the combined page travels with the form. It is saved first, so it is kept
        // when the form comes back with errors (the page shows the saved note again).
        if ($jinput->post->exists('remarks') && (int) (new Config)->get(['show_remark_field'])->show_remark_field === 1)
        {
            (new CustomerNote)->save($this->ordercode, $jinput->post->get('remarks', '', 'raw'));
        }

        // Getting the configuration
        $config = (new Config)->get(['use_automatic_login','auto_username', 'show_birthday', 'show_phone', 'show_country', 'show_address', 'show_secondaddress', 'show_thirdaddress', 'show_zipcode', 'show_city', 'show_salutation']);

        // Validating the form: on errors back to the form, which shows them next to the fields
        // and keeps what the customer typed.
        $errors = $this->validateForm($config);

        // The site's default captcha, for guests only (SiteCaptcha). A wrong answer comes back
        // like any other field error, so what the customer typed stays.
        if (!SiteCaptcha::check('checkout'))
        {
            $errors[SiteCaptcha::FIELD] = Text::_('COM_TICKETSTATION_CAPTCHA_INCORRECT');
        }

        if ($errors)
        {
            $app->setUserState(self::STATE_DATA, array_map(
                fn ($field) => $jinput->get($field, '', 'string'),
                array_combine(self::FORM_FIELDS, self::FORM_FIELDS)
            ));
            $app->setUserState(self::STATE_ERRORS, $errors);
            $app->setUserState(self::STATE_METHOD, $jinput->post->getCmd('method', ''));

            $itemid = TicketstationFunctions::getSiteItemid();
            $app->redirect(Route::_('index.php?option=com_ticketstation&view=checkout' . ($itemid ? '&Itemid=' . $itemid : ''), false));

            return false;
        }

        $app->setUserState(self::STATE_DATA, null);
        $app->setUserState(self::STATE_ERRORS, null);

        // Check if mailaddress exists
        $emailaddress = $jinput->get('emailaddress', '', 'string');

        $query = $db->getQuery(true)
            ->select($db->quoteName('clientid'))
            ->from($db->quoteName('#__ticketstation_clients'))
            ->where(TestData::condition('test'))
            ->where($db->quoteName('emailaddress') . ' = ' . $db->quote($emailaddress));

        $db->setQuery($query);

        $clientid = $db->loadResult();

        $models = new CheckoutModel();

        if ($clientid == '')
        {
            // Only these fields, never the posted form: a posted clientid would overwrite another
            // customer. The other details are filled in by the update below.
            $models->store([
                'name'         => $jinput->get('name', '', 'string'),
                'emailaddress' => $emailaddress,
                'phonenumber'  => '',
                'ipaddress'    => $_SERVER['REMOTE_ADDR'],
            ]);

            $clientid = $models->getClientid();
        }

        //clientid in database vullen
        $query = $db->getQuery(true)
            ->update($db->quoteName('#__ticketstation_clients'))
            ->set($db->quoteName('name') . ' = ' . $db->quote($jinput->get('name', '', 'string')));

        if ($config->show_phone == 1)
        {
            $query->set($db->quoteName('phonenumber') . ' = ' . $db->quote($jinput->get('phonenumber', '', 'string')));
        }

        if ($config->show_salutation == 1)
        {
            $query->set($db->quoteName('gender') . ' = ' . $db->quote($jinput->get('gender', '', 'string')));
        }

        if ($config->show_address == 1)
        {
            $query->set($db->quoteName('address') . ' = ' . $db->quote($jinput->get('address', '', 'string')));
        }

        if ($config->show_secondaddress == 1)
        {
            $query->set($db->quoteName('address2') . ' = ' . $db->quote($jinput->get('address2', '', 'string')));
        }

        if ($config->show_thirdaddress == 1)
        {
            $query->set($db->quoteName('address3') . ' = ' . $db->quote($jinput->get('address3', '', 'string')));
        }

        if ($config->show_zipcode == 1)
        {
            $query->set($db->quoteName('zipcode') . ' = ' . $db->quote($jinput->get('zipcode', '', 'string')));
        }

        if ($config->show_city == 1)
        {
            $query->set($db->quoteName('city') . ' = ' . $db->quote($jinput->get('city', '', 'string')));
        }

        if ($config->show_country == 1)
        {
            $query->set($db->quoteName('country_id') . ' = ' . $db->quote($jinput->get('country_id', '1', 'int')));
        }

        $query->where($db->quoteName('clientid') . ' = ' . $db->quote($clientid));

        $db->setQuery($query);

        $result = $db->execute();

        // Remove from data from the userstate
        //$app->setUserState('com_ticketmaster.registration', null);

        // A customer with only waiting-list tickets has no order that a payment would close off.
        $query = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__ticketstation_orders'))
            ->where($db->quoteName('ordercode') . ' = ' . $db->quote($this->ordercode));
        $db->setQuery($query);
        $waitingOnly = ((int) $db->loadResult() === 0);

        // Update the order with user information
        if (!$models->itemsupdate($clientid, $this->ordercode))
        {
            return false;
        }

        if ($waitingOnly)
        {
            // The signup is complete: start a fresh cart, so the next waiting-list signup is not
            // mixed up with this one (a payment clears the ordercode the same way). The payment
            // screen finds these rows again through the remembered ordercode.
            $session = $app->getSession();
            $session->set('ticketstation.waitinglist_ordercode', (int) $this->ordercode);
            $session->clear('ordercode');
        }

        // The combined page pays in the same request: on to the payment provider, or for an order
        // of nothing straight to the result. A waiting-list-only signup has nothing to pay and
        // goes on to the confirmation below.
        if (!$waitingOnly && $jinput->post->getInt('pay', 0) === 1)
        {
            PaymentStarter::start((int) $app->getSession()->get('ordercode'), $jinput->post->getCmd('method', ''));

            return true;
        }

        // Joomla's built-in "borrow the active menu item's Itemid" fallback (System - SEF
        // plugin) is unreliable for a mid-request controller redirect like this one - see
        // TicketstationFunctions::getSiteItemid() for details. Pass the Itemid through
        // explicitly so the payment screen stays under the site's menu item instead of
        // falling back to the raw component/ticketstation/payment URL.
        $itemid = TicketstationFunctions::getSiteItemid();
        $app->redirect(Route::_('index.php?option=com_ticketstation&view=payment' . ($itemid ? '&Itemid=' . $itemid : '')));

        return true;
    }

    /**
     * Validating the form values. Every field is checked, so the form can show all problems at
     * once, each next to its own field.
     *
     * @param   object  $config  the show_* settings of the Configuration
     *
     * @return  array  field name => error message; empty when the form is fine
     */
    private function validateForm($config)
    {
        $jinput = Factory::getApplication()->getInput();
        $value  = fn ($field) => trim($jinput->get($field, '', 'string'));
        $errors = [];

        // Required text fields: field => [shown, message when empty]
        $required = [
            'name'        => [true, 'COM_TICKETSTATION_CHECKOUT_NAME_NOT_FILLED'],
            'address'     => [$config->show_address == 1, 'COM_TICKETSTATION_CHECKOUT_ADDRESS_NOT_FILLED'],
            'address2'    => [$config->show_secondaddress == 1, 'COM_TICKETSTATION_CHECKOUT_ADDRESS2_NOT_FILLED'],
            'zipcode'     => [$config->show_zipcode == 1, 'COM_TICKETSTATION_CHECKOUT_ZIPCODE_NOT_FILLED'],
            'city'        => [$config->show_city == 1, 'COM_TICKETSTATION_CHECKOUT_CITY_NOT_FILLED'],
            'phonenumber' => [$config->show_phone == 1, 'COM_TICKETSTATION_CHECKOUT_PHONE_NOT_FILLED'],
        ];

        foreach ($required as $field => [$shown, $message])
        {
            if ($shown && $value($field) === '')
            {
                $errors[$field] = Text::_($message);
            }
        }

        if ($config->show_country == 1 && $jinput->get('country_id', 0, 'int') == 0)
        {
            $errors['country_id'] = Text::_('COM_TICKETSTATION_NO_COUNTRY_ID_FILLED');
        }

        // Not trimmed: the address is saved exactly as sent.
        $email = $jinput->get('emailaddress', '', 'string');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL))
        {
            $errors['emailaddress'] = Text::_('COM_TICKETSTATION_USER_EMAIL_INCORRECT');
        }

        return $errors;
    }


    /**
     * Generating a password on request.
     *
     * @param int    $length
     * @param string $chars
     *
     * @return string
     *
     * @since 1.0.0
     */
    public function password($length = 7, $chars = '123456789')
    {
        $chars_length = (strlen($chars) - 1);

        // Start our string
        $string = $chars[rand(0, $chars_length)];

        // Generate random string
        for ($i = 1; $i < $length; $i = strlen($string))
        {
            $r = $chars[rand(0, $chars_length)];
            if ($r != $string[$i - 1]) $string .= $r;
        }

        return $string;
    }
}	