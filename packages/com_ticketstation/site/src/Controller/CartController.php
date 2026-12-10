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
use Ticketstation\Component\Ticketstation\Administrator\Helper\CustomerNote;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Order;
use Ticketstation\Component\Ticketstation\Site\Service\CartPage;

/**
 * Ticketstation Cart Controller
 * @since  0.2.11
 */
class CartController extends BaseController
{
    private $ordercode;

    /** The note the customer typed (saveRemark()) */
    private $remark;

    function __construct()
    {
        parent::__construct();

        $jinput = Factory::getApplication()->getInput();

        $this->ordercode = $jinput->get('ordercode', '0', 'int');
        $this->remark    = $jinput->get('content', '', 'raw');
    }

    /**
     * The cart lines and the payment block as they are now, for the combined checkout page to
     * swap in after a change in the background. Read-only.
     *
     * @since 2.26.0
     */
    function refresh()
    {
        // The notes of the change that was just made ("ticket removed") are not worth showing;
        // a problem is.
        CartPage::respond(true, ['error', 'warning']);
    }

    /**
     * Saving the remark to the database.
     *
     * @since 1.0.0
     */
    function saveRemark()
    {

        $post      = Factory::getApplication()->getInput()->post->getArray();
        $ordercode = Factory::getApplication()->getSession()->get('ordercode');

        if ($ordercode != $this->ordercode)
        {
            $msg = '<span class="ts-text-danger">' . Text::_('COM_TICKETSTATION_SAVING_CONTENT_FAILED') . '</span>';

            $arr = [
                'status' => '666',
                'msg'    => $msg,
            ];

            exit(json_encode($arr));
        }

        // Stored as a customer note: only shown in the Box Office, never printed on the
        // tickets (that is the Box Office "Order Reference", see CustomerNote).
        if ( ! (new CustomerNote)->save($ordercode, $this->remark))
        {
            $msg = '<span class="ts-text-danger">' . Text::_('COM_TICKETSTATION_SAVING_CONTENT_FAILED') . '</span>';

            $arr = [
                'status' => '666',
                'msg'    => $msg,
            ];

            echo json_encode($arr);
        }
        else
        {
            $arr = [
                'status' => '200',
                'msg'    => Text::_('COM_TICKETSTATION_CONTENT_SAVED'),
            ];

            echo json_encode($arr);
        }
    }
}	