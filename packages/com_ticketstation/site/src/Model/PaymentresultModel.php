<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Site\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;

/**
 * Ticketstation Paymentresult Model
 * @since 0.2.10
 */
class PaymentresultModel extends BaseDatabaseModel
{
    private $ordercode;

    function __construct()
    {
        parent::__construct();

        $this->ordercode = Factory::getApplication()->getInput()->get('ordercode', '0', 'int');
    }

    function getData()
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true)
            ->select(['a.*, c.*'])
            ->from($db->quoteName('#__ticketstation_orders', 'a'))
            ->join('LEFT', $db->quoteName('#__ticketstation_clients', 'c') . ' ON ' . $db->quoteName('a.userid') . ' = ' . $db->quoteName('c.clientid'))
            ->where($db->quoteName('a.ordercode') . " = " . (int) $this->ordercode);

        $db->setQuery($query);

        return $db->loadObjectList();
    }

    function getUnpaid()
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true)
            ->select(array('COUNT(orderid) AS total'))
            ->from($db->quoteName('#__ticketstation_orders', 'a'))
            ->where($db->quoteName('a.paid') . " != 1")
            ->where($db->quoteName('a.ordercode') . " = " . (int) $this->ordercode);

        $db->setQuery($query);

        return $db->loadObject();
    }

}