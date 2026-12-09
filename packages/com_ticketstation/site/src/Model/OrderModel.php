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
 * Ticketstation Order Model
 * @since 0.2.10
 */
class OrderModel extends BaseDatabaseModel
{

    private $id;
    private $ordercode;

    function __construct()
    {
        parent::__construct();
        //$array    = Factory::getApplication()->getInput('cid', array(0), '', 'array');
        //$this->id = (int)$array[0];

        ## Getting the global DB session
        $session = Factory::getApplication()->getSession();
        $this->ordercode = $session->get('ordercode');
    }

    /**
     * Saving data to the specified table.
     *
     * @param $data
     * @param $table
     *
     * @return bool
     *
     * @since 1.0.0
     */
    public function store($data)
    {
        $table = $this->getTable();

        // validation_token is NOT NULL + UNIQUE on #__ticketstation_orders (see
        // admin/sql/updates/mysql/2.0.14.sql) and is used to authorise the guest
        // "pay later"/confirmation links in ValidateController - every insert path
        // (checkout, seated-event reservations) goes through this store(), so it's
        // generated here once rather than in every caller.
        if (empty($data['validation_token'])) {
            $data['validation_token'] = bin2hex(random_bytes(32));
        }

        // Always a new row: with an orderid the table would update an existing order instead.
        unset($data['orderid']);

        // Bind the data.
        if (!$table->bind($data)) {
            Factory::getApplication()->enqueueMessage('Bind failed', 'error');
            //$this->setError($table->getError());
            return false;
        }

        // Check the data.
        if (!$table->check()) {
            Factory::getApplication()->enqueueMessage('Check failed', 'error');
            //$this->setError($table->getError());
            return false;
        }

        // Store the data.
        if (!$table->store()) {
            Factory::getApplication()->enqueueMessage('Store failed ' . $table->getError(), 'error');
            //$this->setError($table->getError());
            return false;
        }

        $this->orderid = $this->_db->insertid();

        return true;

    }

    function getOrderid(){
        return $this->orderid;
    }

    function updateCoords($orderid, $id) {

        $query = 'UPDATE #__ticketstation_seatplancoords'
            . ' SET booked = 1, orderid = '.(int)$orderid
            . ' WHERE id = '.(int)$id.'';

        ## Do the query now
        $this->_db->setQuery( $query );

        ## When query goes wrong.. Show message with error.
        if (!$this->_db->execute()) {
            //$this->setError($this->_db->getErrorMsg());
            return false;
        }

        return true;
    }

}