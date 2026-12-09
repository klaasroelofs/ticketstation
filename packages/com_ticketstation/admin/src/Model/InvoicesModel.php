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
use Joomla\Database\ParameterType;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Date;
use Ticketstation\Component\Ticketstation\Administrator\Helper\TestData;

/**
 * Ticketstation Invoices Model
 * @since 2.0.11
 */
class InvoicesModel extends BaseDatabaseModel
{
    use ListState;

    function __construct()
    {
        parent::__construct();

        $this->populateListState('invoices', [
            'search'   => ['searchbox', '', 'string'],
            'sent'     => ['filter_sent', '', 'string'],
            'datefrom' => ['filter_datefrom', '', 'string'],
            'dateto'   => ['filter_dateto', '', 'string'],
        ], [
            'invoicedate' => 'i.invoicedate, i.invoiceid',
            'number'      => self::NUMBER_SQL,
            'amount'      => 'i.netto + i.fees',
            'name'        => 'c.name',
            'default'     => 'invoicedate DESC',
        ]);
    }

    /**
     * The invoice number without its prefix: the number of the invoice series, or for older
     * invoices their id (see Invoice::getInvoiceNumber()). Written without commas, as a sort
     * column (see ListState).
     */
    private const NUMBER_SQL = 'CASE WHEN i.invoice_no > 0 THEN i.invoice_no ELSE i.invoiceid END';

    function getPagination()
    {
        if (empty($this->_pagination))
        {
            $this->_pagination = new Pagination($this->getTotal(), $this->getState('limitstart'), $this->getState('limit'));
        }

        return $this->_pagination;
    }

    private function getBaseQuery($db)
    {
        $query = $db->getQuery(true)
            ->from($db->quoteName('#__ticketstation_invoices', 'i'))
            ->where(TestData::condition('i.test'))
            ->join('LEFT', $db->quoteName('#__ticketstation_clients', 'c') . ' ON ' . $db->quoteName('c.clientid') . ' = ' . $db->quoteName('i.userid'));

        $search = (string) $this->getState('filter.search');
        $sent   = (string) $this->getState('filter.sent');

        // The order number, the customer's name or email address, or the invoice number with
        // or without its prefix (the digits at its end).
        if ($search !== '')
        {
            $like       = '%' . $search . '%';
            $conditions = [
                $db->quoteName('i.ordercode') . ' LIKE :order',
                $db->quoteName('c.name') . ' LIKE :name',
                $db->quoteName('c.emailaddress') . ' LIKE :email',
            ];

            $query->bind(':order', $like)
                ->bind(':name', $like)
                ->bind(':email', $like);

            if (preg_match('/(\d+)$/', $search, $digits))
            {
                $number       = (int) $digits[1];
                $conditions[] = '(' . self::NUMBER_SQL . ') = :number';
                $query->bind(':number', $number, ParameterType::INTEGER);
            }

            $query->where('(' . implode(' OR ', $conditions) . ')');
        }

        if ($sent === '0' || $sent === '1')
        {
            $query->where($db->quoteName('i.sent') . ' = ' . (int) $sent);
        }

        // The invoice dates are stored in UTC; the days are those of the screen (see Date).
        [$from, $until] = Date::screenDayBounds((string) $this->getState('filter.datefrom'), (string) $this->getState('filter.dateto'));

        if ($from !== null)
        {
            $query->where($db->quoteName('i.invoicedate') . ' >= :from')->bind(':from', $from);
        }

        if ($until !== null)
        {
            $query->where($db->quoteName('i.invoicedate') . ' < :until')->bind(':until', $until);
        }

        return $query;
    }

    function getTotal()
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery($this->getBaseQuery($db)->select('COUNT(*)'));

        $this->_total = (int) $db->loadResult();

        return $this->_total;
    }

    function getList()
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $this->getBaseQuery($db)
            ->select(['i.*', 'c.name AS client_name', 'c.emailaddress AS client_email'])
            ->order($this->getSortClause())
            ->order($db->quoteName('i.invoiceid') . ' DESC');

        $db->setQuery($query, $this->getState('limitstart'), $this->getState('limit'));

        return $db->loadObjectList();
    }

    function getConfig()
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__ticketstation_config'))
            ->where($db->quoteName('configid') . ' = ' . $db->quote(1));

        $db->setQuery($query);

        return $db->loadObject();
    }
}
