<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Administrator\Helper;

use Joomla\CMS\Factory;
use Joomla\Filesystem\File;
use Joomla\Database\QueryInterface;

defined('_JEXEC') or die;


## no direct access
defined('_JEXEC') or die('Restricted access');

class Tickets
{
    /** Where the ticket PDFs are kept. */
    private const FOLDER = JPATH_ADMINISTRATOR . '/components/com_ticketstation/tickets/';

    /**
     * Sorts the tickets of one order: per event, per parent ticket (a child ticket goes with its
     * parent; the parent with the earliest ticket date first), and within that tickets without
     * a seat first, then the seats by row and seat number, and otherwise in the order they were
     * added. The number printed on a ticket ("3/33") and the page order of the combined PDF both
     * use it, so they always match. Without the order id at the end, tickets without a seat came
     * out in an arbitrary order.
     *
     * @param   QueryInterface  $query       query on #__ticketstation_orders; gets two joins
     *                                       (pdf_t, pdf_p) and its order
     * @param   string          $orderAlias  alias of #__ticketstation_orders in the query
     * @param   string          $seatAlias   alias of the joined #__ticketstation_seatplancoords
     */
    public static function orderForPdf(QueryInterface $query, string $orderAlias = 'a', string $seatAlias = 'ext'): void
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $query->join('LEFT', $db->quoteName('#__ticketstation_tickets', 'pdf_t') . ' ON ' . $db->quoteName('pdf_t.ticketid') . ' = ' . $db->quoteName($orderAlias . '.ticketid'))
            ->join('LEFT', $db->quoteName('#__ticketstation_tickets', 'pdf_p') . ' ON ' . $db->quoteName('pdf_p.ticketid') . ' = ' . $db->quoteName('pdf_t.parent') . ' AND ' . $db->quoteName('pdf_t.parent') . ' > 0')
            ->order([
                $db->quoteName($orderAlias . '.eventid') . ' ASC',
                'IFNULL(' . $db->quoteName('pdf_p.startdate') . ', ' . $db->quoteName('pdf_t.startdate') . ') ASC',
                'IFNULL(' . $db->quoteName('pdf_p.ticketid') . ', ' . $db->quoteName('pdf_t.ticketid') . ') ASC',
                $db->quoteName($seatAlias . '.row_name') . ' ASC',
                'CAST(' . $db->quoteName($seatAlias . '.seatid') . ' AS UNSIGNED) ASC',
                $db->quoteName($seatAlias . '.seatid') . ' ASC',
                $db->quoteName($orderAlias . '.orderid') . ' ASC',
            ]);
    }

    /**
     * The file name the customer sees for the PDF of an order with a single (valid) ticket;
     * singlePath() is where it is kept, under a name with a key (see fileKey()).
     */
    public static function singleName($ordercode): string
    {
        return 'Ticket-' . (int) $ordercode . '.pdf';
    }

    public static function singlePath($ordercode): string
    {
        return self::FOLDER . 'Ticket-' . (int) $ordercode . '-' . self::fileKey($ordercode) . '.pdf';
    }

    /**
     * The file name of the PDF with all tickets of an order. The customer sees it as the name of
     * the attachment and of the download.
     */
    public static function combinedName($ordercode): string
    {
        return 'Tickets-' . (int) $ordercode . '.pdf';
    }

    /**
     * Where the PDF with all tickets of an order is kept.
     */
    public static function combinedPath($ordercode): string
    {
        return self::FOLDER . 'Tickets-' . (int) $ordercode . '-' . self::fileKey($ordercode) . '.pdf';
    }

    /**
     * The part of a stored file name that can't be guessed. The folder refuses web access through
     * its .htaccess, but nginx and IIS don't read that file, and order numbers run one after the
     * other: with the order number alone anyone could fetch the tickets there. Derived from the
     * site's secret, so it needs no storage; the installer script renames older files to it
     * (keep the two in step). When the secret changes, the files are made again when needed.
     */
    private static function fileKey($ordercode): string
    {
        $secret = (string) Factory::getApplication()->get('secret');

        return substr(hash_hmac('sha256', 'ticketstation-ticket-file:' . (int) $ordercode, $secret), 0, 16);
    }

    /**
     * The name the customer sees for a stored ticket file (as attachment or download): the
     * stored name without its key, e.g. Tickets-26001.pdf.
     */
    public static function displayName(string $path): string
    {
        return (string) preg_replace('/-[0-9a-f]{16}(?=\.pdf$)/', '', basename($path));
    }

    /**
     * @param $ordercode
     *
     * @since 1.0.0
     */
    public function removeCombinedTicketFromServer($ordercode)
    {
        ## Path to a combined ticket is as below:
        $file = self::combinedPath($ordercode);

        if (file_exists( $file ))
        {
            $this->removeFileFromServer($file);
        }

        return;
    }

    /**
     * @param $ordercode
     *
     * @since 1.0.0
     */
    public function removeTicketFromServer($ordercode, $barcode)
    {
        ## Path to a single ticket is as below:
        $file = self::singlePath($ordercode);

        if (file_exists( $file ))
        {
            $this->removeFileFromServer($file);
        }

        ## Bijbehorende QR-code uit de folder qrcodes verwijderen:

        $file_qr = JPATH_SITE . '/administrator/components/com_ticketstation/tickets/qrcodes/' . $barcode . '.png';

        if (file_exists( $file_qr ))
        {
            $this->removeFileFromServer($file_qr);
        }

        return;
    }

    /**
     * @param $ordercode
     *
     * @since 1.0.0
     */
    public function removeMultiTicketFromServer($ordercode)
    {
        $file = JPATH_SITE . '/administrator/components/com_ticketstation/tickets/multi-' . $ordercode.'.pdf';

        if (file_exists( $file ))
        {
            $this->removeFileFromServer($file);
        }

        return;
    }

    /**
     * @param $path
     * @since 1.0.0
     */
    private function removeFileFromServer($path=null)
    {

        if (file_exists($path))
        {
            File::delete($path);
            return true;
        }

        return false;

    }

    /**
     * @param $orderid
     *
     * @since 1.0.0
     */
    public function resetSeatSate($orderid=null)
    {
        if(!$orderid)
        {
            return false;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true);

        $fields = array(
            // A blocked seat goes back to blocked, any other seat to free.
            $db->quoteName('booked') . ' = ' . $db->quoteName('blocked'),
            $db->quoteName('orderid') . ' = 0'
        );

        $conditions = array(
            $db->quoteName('orderid') . ' = '.$orderid
        );

        $query->update($db->quoteName('#__ticketstation_seatplancoords'))->set($fields)->where($conditions);

        $db->setQuery($query);

        $result = $db->execute();

        if (!$result) {
            return false;
        }
    }
}