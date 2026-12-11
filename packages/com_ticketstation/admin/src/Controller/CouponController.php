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
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\Uri\Uri;
use Ticketstation\Component\Ticketstation\Administrator\Controller\Mixin\RegisterControllerTasks;
use Ticketstation\Component\Ticketstation\Administrator\Helper\CouponCodes;
use Ticketstation\Component\Ticketstation\Administrator\Helper\CouponExport;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Input\Input;


class CouponController extends FormController
{

    use RegisterControllerTasks;

    /**
     * The default view for the display method.
     *
     * @var string
     */
    protected $default_view = 'Coupon';

    function __construct($config = array(), ?MVCFactoryInterface $factory = null, ?CMSApplication $app = null, ?Input $input = null)
    {
        parent::__construct($config, $factory, $app, $input);

        //$this->registerTask( 'add' , 'edit' );
        //$this->registerTask('unpublish','publish');
        $this->registerTask('apply','apply' );

        foreach (['exportxlsx', 'exportxlsxunused', 'exportcsv', 'exportcsvunused'] as $task) {
            $this->registerTask($task, 'export');
        }
    }

    function display($cachable = false, $urlparams = array())
    {
        $jinput = Factory::getApplication()->getInput();
        $jinput->set('layout', 'edit');
        $jinput->set('view', 'coupon');
        parent::display();
    }

    function apply()
    {

        $app 	    = Factory::getApplication();
        $model	    = $this->getModel('coupon');
        $data       = $this->input->post->get('jform', array(), 'array');
        $coupon_id  = (int) ($data['coupon_id'] ?? 0);
        $stored     = $coupon_id ? $model->getStored($coupon_id) : null;

        // One code for everyone, or unique codes: chosen when the coupon is created, fixed after.
        $unique               = (int) ($stored ? $stored->unique_codes : ($data['unique_codes'] ?? 0)) === 1;
        $data['unique_codes'] = $unique ? 1 : 0;
        $count                = (int) ($data['code_count'] ?? 0);
        unset($data['code_count']);

        if ($unique) {
            // A coupon with unique codes has no code of its own.
            $data['coupon_code'] = '';
            $data['code_prefix'] = CouponCodes::normalisePrefix($data['code_prefix'] ?? '');
            $data['code_length'] = CouponCodes::normaliseLength($data['code_length'] ?? 0, $data['code_prefix']);
            $data['code_limit']  = max(0, (int) ($data['code_limit'] ?? 1));
        } else {
            unset($data['code_prefix'], $data['code_length'], $data['code_limit']);

            // Customers' input is compared in capitals (Coupon::check()), so store the code that way.
            $data['coupon_code'] = strtoupper(trim((string) ($data['coupon_code'] ?? '')));
        }

        // The tickets the coupon is limited to, as a list of ids; none selected = the whole order.
        $data['coupon_tickets'] = implode(',', array_unique(array_filter(array_map('intval', (array) ($data['coupon_tickets'] ?? [])))));

        // The events the coupon is limited to (all their tickets), same format.
        $data['coupon_events'] = implode(',', array_unique(array_filter(array_map('intval', (array) ($data['coupon_events'] ?? [])))));

        if (!empty($data['coupon_valid_to'])) {
            $data['coupon_valid_to'] = date('Y-m-d', strtotime($data['coupon_valid_to']));
        } else {
            $data['coupon_valid_to'] = null;
        }

        // Early access: from when (empty = right away) and how many tickets; tickets per code only
        // means something with unique codes (a shared code is the coupon as a whole).
        $data['early_access']      = (int) ($data['early_access'] ?? 0) === 1 ? 1 : 0;
        $data['access_from']       = $data['early_access'] && !empty($data['access_from']) ? date('Y-m-d H:i:s', strtotime($data['access_from'])) : null;
        $data['max_tickets_code']  = $data['early_access'] && $unique ? max(0, (int) ($data['max_tickets_code'] ?? 0)) : 0;
        $data['max_tickets_total'] = $data['early_access'] ? max(0, (int) ($data['max_tickets_total'] ?? 0)) : 0;
        $data['coupon_type']       = in_array((int) ($data['coupon_type'] ?? 1), [0, 1, 2], true) ? (int) $data['coupon_type'] : 1;

        // "No discount" is only for an access code; without early access the coupon would do nothing.
        if ((int) $data['coupon_type'] === 2) {
            $data['coupon_discount'] = 0;
        }

        // Discount once per code: only for unique codes with a discount (a shared code would give
        // its discount to the first customer only).
        $data['discount_once'] = $unique && (int) $data['coupon_type'] !== 2 && (int) ($data['discount_once'] ?? 0) === 1 ? 1 : 0;

        $error = '';

        if (trim((string) ($data['coupon_name'] ?? '')) === '') {
            $error = 'COM_TICKETSTATION_COUPON_NAME_EMPTY';
        } elseif (!$unique && $data['coupon_code'] !== '' && !$model->checkCouponcode($data['coupon_code'], $coupon_id)) {
            $error = 'COM_TICKETSTATION_COUPON_CODE_EXISTS';
        } elseif ($unique && !$stored && ($count < 1 || $count > CouponCodes::MAX_PER_RUN)) {
            $error = 'COM_TICKETSTATION_COUPON_CODE_COUNT_INVALID';
        } elseif ($data['early_access'] && $data['coupon_tickets'] === '' && $data['coupon_events'] === '') {
            $error = 'COM_TICKETSTATION_COUPON_EARLY_ACCESS_NO_TICKETS';
        } elseif (!$data['early_access'] && (int) $data['coupon_type'] === 2) {
            $error = 'COM_TICKETSTATION_COUPON_TYPE_NONE_NEEDS_ACCESS';
        }

        if ($error !== '') {
            $app->enqueueMessage(Text::sprintf($error, CouponCodes::MAX_PER_RUN), 'error');

            // Save the data in the session, the number of codes included.
            $data['code_count'] = $count;
            $app->getSession()->set('postdata', $data);

            // Back to the edit screen: the coupon's own, so an existing one keeps its codes and
            // title, or the empty one for a new coupon. The form takes the data from the session.
            if ($coupon_id) {
                $this->setRedirect(Uri::base() . 'index.php?option=com_ticketstation&view=coupon&layout=edit&cid=' . $coupon_id);
            } else {
                $this->display();
            }

            return false;
        }

        if ($model->store($data)) {
            $message = Text::_('COM_TICKETSTATION_COUPON_SAVED');

            // A shared early access code can be guessed when it is short (the brake on attempts
            // helps, but MEMBERS is the first thing anyone tries).
            if ($data['early_access'] && !$unique && strlen((string) $data['coupon_code']) < 8) {
                $app->enqueueMessage(Text::_('COM_TICKETSTATION_COUPON_EARLY_ACCESS_SHORT_CODE'), 'warning');
            }

            // A new coupon with unique codes gets its codes right away.
            if ($unique && !$stored) {
                $made = CouponCodes::generate((int) $model->getCouponID(), $count);
                $app->enqueueMessage(Text::plural('COM_TICKETSTATION_COUPON_CODES_MADE', $made), $made > 0 ? 'message' : 'error');
            }

            $this->setRedirect(Uri::base() . 'index.php?option=com_ticketstation&view=coupon&layout=edit&cid=' . $model->getCouponID(), $message);

            return true;
        }

        // Stay on the edit screen, also for Save & Close.
        $this->setRedirect(Uri::base() . 'index.php?option=com_ticketstation&view=coupon&layout=edit&cid=' . $model->getCouponID(), Text::_('COM_TICKETSTATION_COUPON_SAVED_FAILED'), 'error');

        return false;

    }

    public function save($cachable = false, $urlparams = [])
    {
        if ($this->apply()) {
            $this->setRedirect(Uri::base() . 'index.php?option=com_ticketstation&view=Coupons', $this->message);
        }
    }

    /**
     * Adds codes to a coupon with unique codes, with its prefix and length. Other changes in the
     * form are not saved.
     */
    public function generate()
    {
        $id    = $this->couponId();
        $count = $this->input->post->getInt('code_count_more', 0);
        $link  = $this->editLink($id);

        if ($count < 1 || $count > CouponCodes::MAX_PER_RUN) {
            $this->setRedirect($link, Text::sprintf('COM_TICKETSTATION_COUPON_CODE_COUNT_INVALID', CouponCodes::MAX_PER_RUN), 'error');

            return;
        }

        $made = CouponCodes::generate($id, $count);

        $this->setRedirect($link, Text::plural('COM_TICKETSTATION_COUPON_CODES_MADE', $made), $made > 0 ? 'message' : 'error');
    }

    /**
     * Revokes one unique code, or brings a revoked one back.
     */
    public function togglecode()
    {
        $id    = $this->couponId();
        $state = CouponCodes::toggle($id, $this->input->post->getInt('code_id', 0));

        if ($state === null) {
            $this->setRedirect($this->editLink($id), Text::_('COM_TICKETSTATION_SELECT_ITEM'), 'error');

            return;
        }

        $this->setRedirect($this->editLink($id), Text::_($state === 1 ? 'COM_TICKETSTATION_COUPON_CODE_RESTORED' : 'COM_TICKETSTATION_COUPON_CODE_REVOKED'));
    }

    /**
     * Downloads the codes of this coupon as Excel or CSV (see CouponExport).
     */
    public function export()
    {
        $id   = $this->couponId();
        $task = $this->getTask();

        if (!CouponExport::send([$id], str_starts_with($task, 'exportcsv') ? 'csv' : 'xlsx', str_ends_with($task, 'unused'))) {
            $this->setRedirect($this->editLink($id));
        }
    }

    public function cancel($cachable = false, $urlparams = [])
    {
        $this->setRedirect(Uri::base() . 'index.php?option=com_ticketstation&view=Coupons');
    }

    public function controlpanel($cachable = false, $urlparams = [])
    {
        $this->setRedirect(Uri::base() . 'index.php?option=com_ticketstation');
    }

    /**
     * The coupon of the edit screen the request came from.
     */
    private function couponId(): int
    {
        return (int) ($this->input->post->get('jform', [], 'array')['coupon_id'] ?? 0);
    }

    /**
     * Back to the edit screen, on the page of codes it was on.
     */
    private function editLink(int $id): string
    {
        $link   = Uri::base() . 'index.php?option=com_ticketstation&view=coupon&layout=edit&cid=' . $id;
        $search = trim($this->input->post->getString('codes_search', ''));
        $start  = $this->input->post->getInt('codes_start', 0);

        if ($search !== '') {
            $link .= '&codes_search=' . rawurlencode($search);
        }

        if ($start > 0) {
            $link .= '&codes_start=' . $start;
        }

        return $link . '#coupon-codes';
    }

}
