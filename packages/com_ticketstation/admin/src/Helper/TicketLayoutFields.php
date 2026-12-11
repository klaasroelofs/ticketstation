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

use Endroid\QrCode\Bacon\MatrixFactory;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;

/**
 * What the layout editor on the "Ticket Layout" tab (assets/js/ticketlayouteditor.js) needs to
 * know about the printed fields, so it can place them exactly where ticketcreator::doPDF() and
 * TicketPreviewCreator print them.
 *
 * The editor mirrors FPDF's text placement: Write() starts the text 1 mm (the cell margin) right
 * of X, with the baseline at Y + 0.3 x the font size, and TextWithDirection('U') starts at X/Y on
 * the baseline and runs upwards (Pdf keeps that placement). Text widths come from the same font
 * files the PDF uses.
 */
class TicketLayoutFields
{
    /**
     * The printed fields in the order the editor lists them.
     *
     * bold:      printed in bold (the index is bold only with its prepend text)
     * kind:      text, rotated (upwards) or qr
     * condition: when the field is left out of a real ticket, shown as a hint in the editor
     */
    const FIELDS = [
        'eventname'        => ['label' => 'COM_TICKETSTATION_EVENTNAME', 'bold' => true, 'kind' => 'text'],
        'ticketname'       => ['label' => 'COM_TICKETSTATION_TICKETNAME', 'bold' => true, 'kind' => 'text'],
        'category'         => ['label' => 'COM_TICKETSTATION_LAYOUT_CATEGORY', 'bold' => true, 'kind' => 'text', 'condition' => 'COM_TICKETSTATION_TLE_ONLY_CATEGORIES'],
        'freetext_1'       => ['label' => 'COM_TICKETSTATION_FREETEXT_1', 'bold' => true, 'kind' => 'text'],
        'ticketdate'       => ['label' => 'COM_TICKETSTATION_TICKETDATE', 'bold' => true, 'kind' => 'text'],
        'doors_open'       => ['label' => 'COM_TICKETSTATION_DOORS_OPEN', 'bold' => true, 'kind' => 'text', 'condition' => 'COM_TICKETSTATION_TLE_ONLY_DOORS_OPEN'],
        'venue'            => ['label' => 'COM_TICKETSTATION_VENUE', 'bold' => true, 'kind' => 'text'],
        'ticketprice'      => ['label' => 'COM_TICKETSTATION_TICKETPRICE', 'bold' => true, 'kind' => 'text'],
        'orderdate'        => ['label' => 'COM_TICKETSTATION_ORDERDATE', 'bold' => true, 'kind' => 'text'],
        'client'           => ['label' => 'COM_TICKETSTATION_CLIENT', 'bold' => true, 'kind' => 'text'],
        'seatnumber'       => ['label' => 'COM_TICKETSTATION_SEATNUMBER', 'bold' => true, 'kind' => 'text', 'condition' => 'COM_TICKETSTATION_TLE_ONLY_SEATED'],
        'orderreference'   => ['label' => 'COM_TICKETSTATION_ORDERREFERENCE', 'bold' => true, 'kind' => 'text', 'condition' => 'COM_TICKETSTATION_TLE_ONLY_REFERENCE'],
        'orderticketindex' => ['label' => 'COM_TICKETSTATION_ORDERTICKETINDEX', 'bold' => true, 'kind' => 'text', 'condition' => 'COM_TICKETSTATION_TLE_ONLY_MULTIPLE'],
        'ordernumber'      => ['label' => 'COM_TICKETSTATION_ORDERNUMBER', 'bold' => false, 'kind' => 'rotated'],
        'qrcode'           => ['label' => 'COM_TICKETSTATION_QRCODE', 'bold' => false, 'kind' => 'qr'],
    ];

    /**
     * The font definition files per family (see TicketFont and Pdf::fontFile()): regular and bold.
     */
    const FONT_FILES = [
        'raleway'   => ['raleway', 'ralewayb'],
        'opensans'  => ['opensans', 'opensansb'],
        'helvetica' => ['helvetica', 'helveticab'],
        'times'     => ['times', 'timesb'],
        'courier'   => ['courier', 'courierb'],
    ];

    /**
     * The character widths (1/1000 of the font size, indexed by the Windows-1252 byte) of every
     * family, as [family => [regular widths, bold widths]].
     */
    public static function metrics(): array
    {
        $metrics = [];

        foreach (self::FONT_FILES as $family => $files) {
            foreach ($files as $style => $file) {
                $metrics[$family][$style] = self::widths(Pdf::fontFile($file));
            }
        }

        return $metrics;
    }

    /**
     * The width of the texts the editor shows that the PDF prints in DejaVu Sans, because they have a
     * character outside Windows-1252 (Arabic, Persian, Cyrillic, Greek, a Polish or Turkish letter).
     * The editor has the tables of the ticket fonts, but not of DejaVu Sans, and the width of
     * shaped Arabic can only be had from the PDF library itself.
     *
     * The lines the editor makes of the texts are measured as a whole, so this knows how they are
     * put together: the client's two lines on A5 and the one line on A4, and the ticket index with
     * its prepend text.
     *
     * @param   array   $texts    The texts of TicketPreviewCreator::sampleTexts().
     * @param   string  $prepend  The prepend text of the ticket index, as in the form.
     *
     * @return  array  text => [width regular, width bold] in mm at a font size of 1000 pt
     */
    public static function measure(array $texts, string $prepend = ''): array
    {
        $candidates = array_values(array_filter($texts, 'is_string'));
        $orderedby  = (string) ($texts['client_orderedby'] ?? '');
        $name       = (string) ($texts['client_name'] ?? '');
        $index      = (string) ($texts['orderticketindex'] ?? '');

        $candidates[] = $orderedby . ' ' . $name;
        $candidates[] = mb_substr($name, 0, 35);
        $candidates[] = $prepend . ' ' . $index;

        $widths = [];
        $pdf    = null;

        foreach (array_unique($candidates) as $text)
        {
            ## The same test as Pdf::covers() makes for the standard fonts
            $plain = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u', '', $text) ?? $text;

            if ($plain === '' || mb_convert_encoding(mb_convert_encoding($plain, 'Windows-1252', 'UTF-8'), 'UTF-8', 'Windows-1252') === $plain)
            {
                continue;
            }

            $pdf ??= new Pdf();

            $pair = [];

            foreach (['', 'B'] as $style)
            {
                $pdf->SetFont(Pdf::FALLBACK_FONT, $style, 1000);
                $pair[] = round($pdf->GetStringWidth(PdfEncoding::text($text)), 3);
            }

            $widths[$text] = $pair;
        }

        return $widths;
    }

    /**
     * The modules of a QR code like the one on a real ticket, as one string of 0/1 per row.
     *
     * A ticket's code is 32 random hex characters (ticketcreator::doPDF()), encoded like
     * get_qr_image_with_logo() does (UTF-8, error correction Low), which always gives the same
     * number of modules. A fixed sample of that length keeps the editor's picture stable.
     */
    public static function sampleQr(): array
    {
        require_once JPATH_SITE . '/components/com_ticketstation/vendor/autoload.php';

        $qrCode = new QrCode(
            data: md5('Ticketstation'),
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::Low
        );

        $matrix = (new MatrixFactory())->create($qrCode);
        $count  = $matrix->getBlockCount();
        $rows   = [];

        for ($row = 0; $row < $count; $row++) {
            $line = '';

            for ($column = 0; $column < $count; $column++) {
                $line .= $matrix->getBlockValue($row, $column) ? '1' : '0';
            }

            $rows[] = $line;
        }

        return $rows;
    }

    private static function widths(string $path): array
    {
        $widths = array_fill(0, 256, 500);

        if (!is_file($path)) {
            return $widths;
        }

        $font = self::definition($path);
        $cw   = $font['cw'] ?? [];

        if (($font['type'] ?? '') === 'core') {
            ## The standard fonts: cw holds the width of every byte, 0 to 255.
            foreach ($cw as $byte => $width) {
                $widths[(int) $byte] = (int) $width;
            }

            return $widths;
        }

        ## A TrueType font: cw holds the width of every Unicode character the font has. The editor
        ## works with Windows-1252 bytes, so each byte is looked up as the character it stands for.
        for ($byte = 32; $byte < 256; $byte++) {
            $character = mb_ord(mb_convert_encoding(chr($byte), 'UTF-8', 'Windows-1252'), 'UTF-8');

            if (isset($cw[$character])) {
                $widths[$byte] = (int) $cw[$character];
            }
        }

        return $widths;
    }

    /**
     * The variables of a TCPDF font definition file ($type, $name, $cw, ...).
     */
    private static function definition(string $path): array
    {
        include $path;

        return get_defined_vars();
    }
}
