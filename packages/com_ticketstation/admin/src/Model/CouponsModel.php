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
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Pagination\Pagination;
use Ticketstation\Component\Ticketstation\Administrator\Model\Mixin\ListState;
use Joomla\Utilities\ArrayHelper;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Coupon;
use Ticketstation\Component\Ticketstation\Administrator\Helper\CouponCodes;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Date;

/**
 * Ticketstation Coupons Model
 * @since 0.0.1
 */
class CouponsModel extends BaseDatabaseModel
{
    use ListState;

    function __construct()
    {
        parent::__construct();

        $app    	= Factory::getApplication();

        $this->populateListState('coupons', [
            'search'   => ['searchbox', '', 'string'],
            'state'    => ['filter_state', '', 'string'],
            'validity' => ['filter_validity', '', 'cmd'],
            'kind'     => ['filter_kind', '', 'cmd'],
        ], [
            'coupon_id'       => 'c.coupon_id',
            'coupon_name'     => 'c.coupon_name',
            'coupon_code'     => 'c.coupon_code',
            'coupon_added'    => 'c.coupon_added',
            'coupon_valid_to' => 'c.coupon_valid_to',
            'default'         => 'coupon_id ASC',
        ]);

        $array = $app->getInput()->get('cid', array(0), 'array');
        $this->id = (int)$array[0];
    }

    /**
     * The coupons matching the search and filters, without columns or order.
     *
     * A coupon is usable while it has not expired (the end date is the last valid day, in site
     * time) and has not reached its maximum number of uses (see Coupon).
     *
     * @return  \Joomla\Database\DatabaseQuery
     */
    private function getFilteredQuery()
    {
        $db       = Factory::getContainer()->get('DatabaseDriver');
        $query    = $db->getQuery(true)->from($db->quoteName('#__ticketstation_coupons', 'c'));
        $search   = (string) $this->getState('filter.search');
        $state    = (string) $this->getState('filter.state');
        $validity = (string) $this->getState('filter.validity');
        $kind     = (string) $this->getState('filter.kind');

        if ($search !== '')
        {
            $like = '%' . $search . '%';
            // A unique code finds the coupon it belongs to.
            $query->where('(' . $db->quoteName('c.coupon_name') . ' LIKE :name OR ' . $db->quoteName('c.coupon_code') . ' LIKE :code'
                    . ' OR EXISTS (SELECT 1 FROM ' . $db->quoteName('#__ticketstation_coupon_codes', 'scc')
                    . ' WHERE ' . $db->quoteName('scc.coupon_id') . ' = ' . $db->quoteName('c.coupon_id') . ' AND ' . $db->quoteName('scc.code') . ' LIKE :ucode))')
                ->bind(':name', $like)
                ->bind(':code', $like)
                ->bind(':ucode', $like);
        }

        if ($state === '0' || $state === '1')
        {
            $query->where($db->quoteName('c.published') . ' = ' . (int) $state);
        }

        if ($validity === 'valid' || $validity === 'expired')
        {
            $today  = Date::localNow('Y-m-d');
            $usable = Coupon::usableSql('c');

            $query->where($validity === 'valid' ? $usable : 'NOT ' . $usable)
                ->bind(':today', $today);
        }

        // Early access coupons, or the plain discount coupons
        if ($kind === 'early' || $kind === 'discount')
        {
            $query->where($db->quoteName('c.early_access') . ($kind === 'early' ? ' = 1' : ' = 0'));
        }

        return $query;
    }

    function getPagination()
    {
        if (empty($this->_pagination))
        {
            $this->_pagination = new Pagination( $this->getTotal(), $this->getState('limitstart'), $this->getState('limit') );
        }

        return $this->_pagination;
    }

    function getTotal()
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery($this->getFilteredQuery()->select('COUNT(*)'));

        $this->_total = (int) $db->loadResult();

        return $this->_total;
    }

    function getList()
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        // coupon_used is the number of orders that carry the code, or one of its unique codes
        // (see Coupon::couponUsage()); the stored column is no longer kept up to date.
        $query = $this->getFilteredQuery()
            ->select(['c.*', Coupon::couponUsageSql('c') . ' AS coupon_used',
                Coupon::codeCountSql('c') . ' AS code_count', Coupon::availableCodesSql('c') . ' AS codes_available'])
            ->order($this->getSortClause())
            ->order($db->quoteName('c.coupon_id') . ' ASC');

        $db->setQuery($query, $this->getState('limitstart'), $this->getState('limit' ));
        $this->data = $db->loadObjectList();

        return $this->data;
    }

    function getData()
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true);

        $query->select('*');
        $query->from($db->quoteName('#__ticketstation_coupons'));
        $query->where($db->quoteName('coupon_id') . ' = '. $db->quote((int)$this->id));

        $db->setQuery($query);
        $this->data = $db->loadObject();

        return $this->data;
    }

    function getConfig()
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true);

        $query->select('*');
        $query->from($db->quoteName('#__ticketstation_config'));
        $query->where($db->quoteName('configid') . ' = '. $db->quote(1));

        $db->setQuery($query);
        $data = $db->loadObject();

        return $data;
    }

    function publish($cid = array(), $publish = 1)
    {
        ## Count the cids
        if (count( $cid ))
        {
            ## Make cids safe, against SQL injections
            ArrayHelper::toInteger($cid);
            ## Implode cids for more actions (when more selected)
            $cids = implode( ',', $cid );

            $db = Factory::getContainer()->get('DatabaseDriver');

            $query = $db->getQuery(true);

            $fields = array(
                $db->quoteName('published') . ' = ' . $db->quote((int) $publish)
            );

            $conditions = array(
                $db->quoteName('coupon_id') . ' IN ('.$cids.')'
            );

            $query->update($db->quoteName('#__ticketstation_coupons'))->set($fields)->where($conditions);

            $db->setQuery($query);

            $result = $db->execute();

            if (!$result) {
                return false;
            }

        }

        return true;
    }

    function checkCouponcode($couponcode, $cid)
    {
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

    function remove($cid)
    {
        if (count( $cid )) {

            ## Make cids safe, against SQL injections
            ArrayHelper::toInteger($cid);

            ## Implode cids for more actions (when more selected)
            $cids = implode( ',', $cid );

            $db = Factory::getContainer()->get('DatabaseDriver');

            $query = $db->getQuery(true);

            $conditions = array(
                $db->quoteName('coupon_id') . ' IN ( '.$cids.' )',
            );

            $query->delete($db->quoteName('#__ticketstation_coupons'));
            $query->where($conditions);

            $db->setQuery($query);

            $result = $db->execute();

            if (!$result) {
                return false;
            }

            // The unique codes go with their coupon.
            return CouponCodes::deleteFor($cid);

        }

    }

}