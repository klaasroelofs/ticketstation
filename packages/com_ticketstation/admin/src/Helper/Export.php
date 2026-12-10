<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Administrator\Helper;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;

/**
 * Sends a table as a download: an Excel file (.xlsx, see Xlsx) or a CSV file for spreadsheet
 * programs (UTF-8 with a byte order mark, semicolons, nothing read as a formula).
 */
class Export
{
    /**
     * Sends the file and ends the request.
     *
     * @param   string  $format  'xlsx' or 'csv'
     * @param   string  $name    file name without extension
     * @param   array   $header  column titles
     * @param   array   $lines   rows of cells; for xlsx an int or float is a number cell
     * @param   string  $title   worksheet name
     *
     * @return  bool  false when the Excel file can't be made (no zip extension); otherwise
     *                the request ends here
     */
    public static function send(string $format, string $name, array $header, array $lines, string $title): bool
    {
        $app  = Factory::getApplication();
        $name = trim(preg_replace(['/[^\w.-]+/u', '/-{2,}/'], '-', $name), '-');

        if ($format === 'xlsx')
        {
            $file = Xlsx::build($header, $lines, Factory::getDocument()->getDirection() === 'rtl', $title);

            if ($file === '')
            {
                return false;
            }

            $app->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', true);
            $app->setHeader('Content-Disposition', 'attachment; filename="' . $name . '.xlsx"', true);
            $app->setHeader('Cache-Control', 'no-store', true);
            $app->sendHeaders();

            echo $file;

            $app->close();
        }

        // A value starting with one of these would be read as a formula by a spreadsheet.
        $cell = static function ($value) {
            $value = (string) $value;

            return $value !== '' && strpbrk($value[0], "=+-@\t\r") !== false ? "'" . $value : $value;
        };

        $out = fopen('php://temp', 'r+');

        // A byte order mark, so spreadsheet programs read the file as UTF-8.
        fwrite($out, "\xEF\xBB\xBF");

        // The escape character is given explicitly (PHP 8.4 asks for it); empty means none
        fputcsv($out, $header, ';', '"', '');

        foreach ($lines as $line)
        {
            fputcsv($out, array_map($cell, $line), ';', '"', '');
        }

        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        $app->setHeader('Content-Type', 'text/csv; charset=utf-8', true);
        $app->setHeader('Content-Disposition', 'attachment; filename="' . $name . '.csv"', true);
        $app->setHeader('Cache-Control', 'no-store', true);
        $app->sendHeaders();

        echo $csv;

        $app->close();

        return true;
    }
}
