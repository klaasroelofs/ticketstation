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
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Ticketstation\Component\Ticketstation\Administrator\Helper\EarlyAccess;
use Ticketstation\Component\Ticketstation\Administrator\Helper\TicketstationFunctions;

/**
 * Entering and removing an early access code (see EarlyAccess). Both are posted with the form
 * token, which the central gate checks.
 */
class EarlyaccessController extends BaseController
{
    /**
     * Keeps the posted code in the session when it gives early access.
     */
    public function enter()
    {
        $reason = EarlyAccess::attempt((string) $this->input->post->getString('code', ''));

        $this->setRedirect($this->back(), $reason === '' ? Text::_('COM_TICKETSTATION_EARLY_ACCESS_ON') : $reason, $reason === '' ? 'message' : 'error');
    }

    /**
     * Takes the code out of the session.
     */
    public function forget()
    {
        EarlyAccess::forget();

        $this->setRedirect($this->back(), Text::_('COM_TICKETSTATION_EARLY_ACCESS_OFF'));
    }

    /**
     * The page the form was on, when it is a page of this site; the ticket list otherwise.
     */
    private function back(): string
    {
        $return = base64_decode((string) $this->input->post->getBase64('return', ''), true);

        if ($return && Uri::isInternal($return)) {
            return $return;
        }

        $itemid = TicketstationFunctions::getSiteItemid();

        return Route::_('index.php?option=com_ticketstation&view=upcoming' . ($itemid ? '&Itemid=' . $itemid : ''), false);
    }
}
