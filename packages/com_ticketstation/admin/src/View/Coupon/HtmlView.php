<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Administrator\View\Coupon;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Ticketstation\Component\Ticketstation\Administrator\Helper\AclGate;
use Ticketstation\Component\Ticketstation\Administrator\Helper\CouponCodes;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Docs;

/**
 * Ticketstation Coupon Admin View
 */
class HtmlView extends BaseHtmlView
{
    /** Codes per page in the list of unique codes. */
    public const CODES_PER_PAGE = 50;

    protected $form;
    protected $item;

    /**
     * For a saved coupon with unique codes: stats, the page of codes, its search and start.
     */
    protected $codes;

    function display($tpl = null)
    {

        $model       = $this->getModel();
        $this->form  = $model->getForm();
        $this->item  = $model->getItem();

        // One code for everyone or unique codes is chosen when the coupon is created.
        if (!empty($this->item->coupon_id)) {
            $this->form->setFieldAttribute('unique_codes', 'disabled', 'true');
        }

        if (!empty($this->item->coupon_id) && (int) $this->item->unique_codes === 1) {
            $input  = Factory::getApplication()->getInput();
            $search = trim($input->getString('codes_search', ''));
            $start  = max(0, $input->getInt('codes_start', 0));

            [$rows, $total] = CouponCodes::page((int) $this->item->coupon_id, $search, $start, self::CODES_PER_PAGE);

            $this->codes = (object) [
                'stats'     => CouponCodes::stats((int) $this->item->coupon_id, (int) $this->item->code_limit),
                'rows'      => $rows,
                'total'     => $total,
                'search'    => $search,
                'start'     => $start,
                'perPage'   => self::CODES_PER_PAGE,
                'canEdit'   => AclGate::can('core.edit'),
                'canState'  => AclGate::can('core.edit.state'),
            ];
        }

        // Setup the toolbars.
        $add_edit = empty($this->item->coupon_id) ? Text::_( 'COM_TICKETSTATION_ADD' ) : Text::_( 'COM_TICKETSTATION_EDIT' );
        ToolBarHelper::title( $add_edit.' '.Text::_( 'COM_TICKETSTATION_COUPON' ), 'fa fa-percent');
        ToolBarHelper::apply();
        ToolBarHelper::save();
        if (empty($this->item->coupon_id)) {
            ToolbarHelper::cancel();
        }
        else {
            ToolbarHelper::cancel('cancel', 'JTOOLBAR_CLOSE');
        }

        Docs::toolbarButton('coupons-setup');
        parent::display($tpl);

    }
}
