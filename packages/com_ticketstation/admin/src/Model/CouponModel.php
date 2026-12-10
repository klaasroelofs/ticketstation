<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Form\Form;
use Joomla\CMS\MVC\Model\AdminModel;
use Ticketstation\Component\Ticketstation\Administrator\Helper\CouponCodes;

/**
 * Ticketstation Coupon Model
 * @since 0.0.1
 */
class CouponModel extends AdminModel
{
    /**
     * @var int|\Joomla\Database\DatabaseInterface|mixed
     */
    private $couponid;

    /**
     * Method to get the record form.
     *
     * @param   array    $data      Data for the form. [optional]
     * @param   boolean  $loadData  True if the form is to load its own data (default case), false if not. [optional]
     *
     * @return  Form|boolean  A Form object on success, false on failure
     *
     */
    public function getForm($data = array(), $loadData = true)
    {
        // Get the form.
        $form = $this->loadForm('com_ticketstation.coupon', 'coupon', array('control' => 'jform', 'load_data' => $loadData));

        if (empty($form))
        {
            return false;
        }

        return $form;
    }

    /**
     * Method to get the data that should be injected in the form.
     *
     * @return  mixed  The data for the form.
     *
     * @since   1.0
     */
    protected function loadFormData()
    {
        // Check the session for previously entered form data.
        $app  = Factory::getApplication();
        $data = $app->getUserState('com_ticketstation.edit.coupon.data', array());

        if (empty($data))
        {
            $session = $app->getSession();
            $session_postdata = $session->get('postdata');
            if (!empty($session_postdata)) {
                $data = (object) $session_postdata;
                $session->clear('postdata');
            } else {
                $input      	= $app->getInput()->get('cid', array(0), 'array');
                $this->couponid	= (int)$input[0];
                $data 			= $this->getItem($this->couponid);
            }
        }

        // The multiple select wants the tickets as a list, the table keeps them as "1,2,3".
        foreach (['coupon_tickets', 'coupon_events'] as $name)
        {
            if (is_object($data) && isset($data->$name) && is_string($data->$name))
            {
                $data->$name = array_filter(explode(',', $data->$name));
            }
            elseif (is_array($data) && isset($data[$name]) && is_string($data[$name]))
            {
                $data[$name] = array_filter(explode(',', $data[$name]));
            }
        }

        $this->preprocessData('com_ticketstation.coupon', $data);

        return $data;
    }

    function getItem($pk = null)
    {

        $app  			= Factory::getApplication();
        $input      	= $app->getInput()->get('cid', array(0), 'array');
        $this->couponid	= (int)$input[0];

        return parent::getItem($this->couponid);

    }

    /**
     * The coupon as it is stored, or null.
     */
    public function getStored(int $id): ?object
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__ticketstation_coupons'))
            ->where($db->quoteName('coupon_id') . ' = ' . $id);

        $db->setQuery($query);

        return $db->loadObject() ?: null;
    }

    /**
     * Whether a code is free for this coupon: not the code of another coupon, nor one of the
     * unique codes of any coupon.
     */
    function checkCouponcode($couponcode, $cid)
    {
        if (CouponCodes::exists((string) $couponcode)) {
            return false;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true);

        $query->select('coupon_id');
        $query->from($db->quoteName('#__ticketstation_coupons'));
        $query->where($db->quoteName('coupon_code') . ' = '. $db->quote($couponcode));

        $db->setQuery($query);
        $result = $db->loadResult();

        if (!empty($result)) {
            if ($result <> $cid){
                return false;
            } else {
                return true;
            }
        } else {
            return true;
        }

    }

    public function store($data)
    {
        $table = $this->getTable();

        // Bind the data.
        if (!$table->bind($data)) {
            Factory::getApplication()->enqueueMessage(Text::_('COM_TICKETSTATION_ERROR_BIND_FAILED'), 'error');
            //$this->setError($table->getError());
            return false;
        }

        // Check the data.
        if (!$table->check()) {
            Factory::getApplication()->enqueueMessage(Text::_('COM_TICKETSTATION_ERROR_CHECK_FAILED'), 'error');
            //$this->setError($table->getError());
            return false;
        }

        // Store the data.
        if (!$table->store()) {
            Factory::getApplication()->enqueueMessage(Text::_('COM_TICKETSTATION_ERROR_STORE_FAILED') . ' ' . $table->getError(), 'error');
            //$this->setError($table->getError());
            return false;
        }

        if ($data['coupon_id'] != 0) {
            $this->coupon_id = $data['coupon_id'];
        } else {
            $this->coupon_id = $this->_db->insertid();
        }

        // Table::store() leaves out empty values, so a date that was emptied would keep its old
        // value: write those as NULL here.
        $nulls = array_filter(['coupon_valid_to', 'access_from'], fn ($field) => array_key_exists($field, $data) && $data[$field] === null);

        if ($nulls && $this->coupon_id) {
            $query = $this->_db->getQuery(true)
                ->update($this->_db->quoteName('#__ticketstation_coupons'))
                ->where($this->_db->quoteName('coupon_id') . ' = ' . (int) $this->coupon_id);

            foreach ($nulls as $field) {
                $query->set($this->_db->quoteName($field) . ' = NULL');
            }

            $this->_db->setQuery($query)->execute();
        }

        return true;

    }

    function getCouponID()
    {
        return $this->coupon_id;
    }

}