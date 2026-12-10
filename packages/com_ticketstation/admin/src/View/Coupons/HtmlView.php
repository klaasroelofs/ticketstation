<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Administrator\View\Coupons;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Ticketstation\Component\Ticketstation\Administrator\Helper\AclGate;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Docs;
use Ticketstation\Component\Ticketstation\Administrator\Helper\ListControls;

/**
 * Ticketstation Coupons Admin View
 */
class HtmlView extends BaseHtmlView
{

    /**
     * Display the Ticketstation coupons view
     *
     * @param string $tpl The name of the template file to parse; automatically searches through the template paths.
     * @return  void
     */

    function display($tpl = null)
    {
        // Setup the toolbars.
        ToolBarHelper::title(Text::_('COM_TICKETSTATION_COUPONS'), 'fa fa-percent');
        if (AclGate::can('core.create')) {
            ToolBarHelper::addNew();
        }

        $toolbar = Toolbar::getInstance('toolbar');
        $dropdown = $toolbar->dropdownButton('status-group')
            ->text('JTOOLBAR_CHANGE_STATUS')
            ->toggleSplit(false)
            ->icon('icon-ellipsis-h')
            ->buttonClass('btn btn-action')
            ->listCheck(true);

        /** @var Toolbar $childBar */
        $childBar = $dropdown->getChildToolbar();

        if (AclGate::can('core.edit.state')) {
            $childBar->publish('coupons.publish')
                ->icon('fa fa-check-circle')
                ->text('JTOOLBAR_PUBLISH')
                ->listCheck(true);
        }

        if (AclGate::can('core.edit.state')) {
            $childBar->unpublish('coupons.unpublish')
                ->icon('fa fa-times-circle')
                ->text('JTOOLBAR_UNPUBLISH')
                ->listCheck(true);
        }

        if (AclGate::can('core.delete')) {
            $childBar->delete('coupons.remove')
                ->message('JGLOBAL_CONFIRM_DELETE')
                ->listCheck(true);
        }

        // Export the codes of the selected coupons: all of them, or only the ones still to hand out.
        if (AclGate::can('core.edit')) {
            $export = $toolbar->dropdownButton('export-group')
                ->text('COM_TICKETSTATION_COUPON_CODES_EXPORT')
                ->toggleSplit(false)
                ->icon('icon-download')
                ->buttonClass('btn btn-action')
                ->listCheck(true);

            $exportBar = $export->getChildToolbar();

            foreach ([
                'exportxlsx'       => 'COM_TICKETSTATION_COUPON_EXPORT_XLSX_ALL',
                'exportxlsxunused' => 'COM_TICKETSTATION_COUPON_EXPORT_XLSX_UNUSED',
                'exportcsv'        => 'COM_TICKETSTATION_COUPON_EXPORT_CSV_ALL',
                'exportcsvunused'  => 'COM_TICKETSTATION_COUPON_EXPORT_CSV_UNUSED',
            ] as $task => $label) {
                $exportBar->standardButton($task, $label, 'coupons.' . $task)
                    ->icon(str_contains($task, 'xlsx') ? 'fa fa-file-excel' : 'fa fa-file-csv')
                    ->listCheck(true);
            }
        }

        ToolbarHelper::custom('','spacer');
        ToolbarHelper::custom('controlpanel', 'icon-home', '', 'COM_TICKETSTATION_VIEW_CPANEL_TITLE_SHORT', false);
        Docs::toolbarButton('coupons');

        $items = $this->get('list');
        $config = $this->get('config');
        $pagination = $this->get('Pagination');

        $model = $this->getModel();

        $this->filters = [
            'search'   => (string) $model->getState('filter.search'),
            'state'    => (string) $model->getState('filter.state'),
            'validity' => (string) $model->getState('filter.validity'),
            'kind'     => (string) $model->getState('filter.kind'),
        ];

        $this->ordering  = (string) $model->getState('list.ordering');
        $this->direction = (string) $model->getState('list.direction');

        $this->lists = [
            'state'    => ListControls::filter('filter_state', 'COM_TICKETSTATION_SELECTLIST_PUBLISHING_STATE', [
                1 => Text::_('COM_TICKETSTATION_PUBLISHED'),
                0 => Text::_('COM_TICKETSTATION_UNPUBLSIHED'),
            ], $this->filters['state']),
            'validity' => ListControls::filter('filter_validity', 'COM_TICKETSTATION_COUPONS_FILTER_VALIDITY', [
                'valid'   => Text::_('COM_TICKETSTATION_COUPONS_FILTER_VALID'),
                'expired' => Text::_('COM_TICKETSTATION_COUPONS_FILTER_EXPIRED'),
            ], $this->filters['validity']),
            'kind'     => ListControls::filter('filter_kind', 'COM_TICKETSTATION_COUPONS_FILTER_KIND', [
                'early'    => Text::_('COM_TICKETSTATION_COUPONS_FILTER_EARLY'),
                'discount' => Text::_('COM_TICKETSTATION_COUPONS_FILTER_DISCOUNT'),
            ], $this->filters['kind']),
            'ordering' => ListControls::ordering([
                'coupon_name'     => 'COM_TICKETSTATION_COUPON_NAME',
                'coupon_code'     => 'COM_TICKETSTATION_COUPON_CODE',
                'coupon_added'    => 'COM_TICKETSTATION_COUPON_ADDED',
                'coupon_valid_to' => 'COM_TICKETSTATION_COUPON_EXPIRATION',
                'coupon_id'       => 'JGRID_HEADING_ID',
            ], $this->ordering, $this->direction),
            'limit'    => ListControls::limit((int) $model->getState('limit')),
        ];

        $this->items = $items;
        $this->config = $config;
        $this->pagination = $pagination;

        parent::display($tpl);

    }
}