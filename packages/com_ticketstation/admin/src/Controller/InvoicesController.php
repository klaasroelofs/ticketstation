<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Administrator\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Uri\Uri;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Invoice;

/**
 * Ticketstation Invoices Controller
 */
class InvoicesController extends BaseController
{
    protected $default_view = 'Invoices';

    function display($cachable = false, $urlparams = array())
    {
        $jinput = Factory::getApplication()->getInput();
        $jinput->set('layout', 'default');
        $jinput->set('view', 'invoices');
        parent::display();
    }

    public function controlpanel($cachable = false, $urlparams = [])
    {
        $this->setRedirect(Uri::base() . 'index.php?option=com_ticketstation&view=controlpanel');
    }

    /**
     * The PDF of an invoice. The invoices folder can't be reached from the web (the numbers in
     * the filenames are easy to guess), so the backend shows them through this task.
     */
    public function download()
    {
        $app     = Factory::getApplication();
        $invoice = $this->input->getInt('id', 0);
        $helper  = new Invoice;
        $name    = $invoice > 0 ? $helper->getPdfFilename($invoice) : '';
        $path    = $name !== '' ? $helper->getPdfPath($invoice) : '';

        if ($path === '' || !is_file($path))
        {
            $app->enqueueMessage(Text::_('COM_TICKETSTATION_INVOICE_FILE_MISSING'), 'error');
            $app->redirect(Uri::base() . 'index.php?option=com_ticketstation&view=invoices');
        }

        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . basename($name) . '"');
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        readfile($path);

        $app->close();
    }
}
