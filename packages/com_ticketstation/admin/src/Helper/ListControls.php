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
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;

/**
 * The controls above a backend list, the same in every list: the search box, the filters behind
 * the Filter Options button, the sort order and the number of rows per page. They work with
 * Joomla's searchtools script, as in Joomla's own lists, and with the state of the ListState
 * mixin.
 */
final class ListControls
{
    /**
     * Joomla's own choices for the number of rows per page (as in Articles).
     */
    private const LIMITS = [5, 10, 15, 20, 25, 30, 50, 100, 200, 500];

    /**
     * The bar above a list.
     *
     * @param   array  $data  'search' => the current search (null: no search box),
     *                        'searchDescription' => language key of the hint under the search box,
     *                        'placeholder' => language key of the search box placeholder,
     *                        'filters' => the HTML of each filter, 'active' => whether one of
     *                        them is on, 'ordering' => the sort select (ordering()), 'limit' =>
     *                        the rows-per-page select (limit()).
     *
     * @return  string
     */
    public static function bar(array $data): string
    {
        $data += [
            'search'            => null,
            'searchDescription' => '',
            'placeholder'       => 'JSEARCH_FILTER',
            'filters'         => [],
            'active'            => false,
            'ordering'          => '',
            'limit'             => '',
        ];

        // Joomla's script for the Filter Options button, the active filters, Clear and the sortable column headers.
        HTMLHelper::_('searchtools.form', '#adminForm', $data['search'] !== null ? ['searchFieldSelector' => '#searchbox'] : []);

        return LayoutHelper::render('listcontrols', $data, JPATH_ADMINISTRATOR . '/components/com_ticketstation/layouts');
    }

    /**
     * A filter select. Its first option is the "all" choice and has the empty value, as in
     * Joomla's own lists, so the Filter Options script can tell which filters are on and Clear
     * can reset it. The list is submitted as soon as a filter changes.
     *
     * @param   string  $name      The request parameter, e.g. 'filter_state'.
     * @param   string  $label     Language key of the "all" choice, also the label.
     * @param   array   $choices   value => text.
     * @param   mixed   $selected  The current value; empty, 0 or '' for all.
     *
     * @return  string
     */
    public static function filter(string $name, string $label, array $choices, $selected): string
    {
        $options = [HTMLHelper::_('select.option', '', Text::_($label))];

        foreach ($choices as $value => $text)
        {
            $options[] = HTMLHelper::_('select.option', (string) $value, $text);
        }

        return HTMLHelper::_('select.genericlist', $options, $name,
            'class="form-select js-select-submit-on-change" aria-label="' . Text::_($label) . '"',
            'value', 'text', self::isOn($selected) ? (string) $selected : '');
    }

    /**
     * Whether a filter value selects something. Null, '' and the integer 0 mean "all"; the
     * string '0' is a choice, e.g. "unpublished".
     *
     * @param   mixed  $value  The filter value.
     *
     * @return  boolean
     */
    public static function isOn($value): bool
    {
        return $value !== null && $value !== '' && $value !== 0;
    }

    /**
     * Whether any of the filters selects something, so the Filter Options panel opens.
     *
     * @param   array  $values  The filter values.
     *
     * @return  boolean
     */
    public static function anyOn(array $values): bool
    {
        return (bool) array_filter($values, [self::class, 'isOn']);
    }

    /**
     * The choices of an event filter: every event, the most recent first, with its date so
     * events with the same name (a series) can be told apart. Event dates are stored in site
     * time, as entered.
     *
     * @return  array  eventid => "name (date)"
     */
    public static function eventChoices(): array
    {
        // Read the date format first: the configuration may need a query of its own.
        $format = (string) (new Config())->get()->dateformat;
        $db     = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery($db->getQuery(true)
            ->select($db->quoteName(['eventid', 'eventname', 'eventdate']))
            ->from($db->quoteName('#__ticketstation_events'))
            ->order($db->quoteName('eventdate') . ' DESC'));

        $choices = [];

        foreach ($db->loadObjectList() as $event)
        {
            $choices[$event->eventid] = $event->eventname . ($event->eventdate ? ' (' . Date::display($event->eventdate, $format) . ')' : '');
        }

        return $choices;
    }

    /**
     * The choices of a venue filter: every venue by name.
     *
     * @return  array  id => name
     */
    public static function venueChoices(): array
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery($db->getQuery(true)
            ->select($db->quoteName(['id', 'venue']))
            ->from($db->quoteName('#__ticketstation_venues'))
            ->order($db->quoteName('venue') . ' ASC'));

        return array_column($db->loadObjectList(), 'venue', 'id');
    }

    /**
     * A date filter ("from" or "to"), submitted as soon as it changes.
     *
     * @param   string  $name   The request parameter, e.g. 'filter_datefrom'.
     * @param   string  $label  Language key of its label.
     * @param   string  $value  The current date, Y-m-d, or ''.
     *
     * @return  string
     */
    public static function date(string $name, string $label, string $value): string
    {
        $name = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');

        return '<div class="input-group">'
            . '<label class="input-group-text" for="' . $name . '">' . Text::_($label) . '</label>'
            . '<input type="date" name="' . $name . '" id="' . $name . '" value="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '" class="form-control js-select-submit-on-change">'
            . '</div>';
    }

    /**
     * The select for the number of rows per page: Joomla's own choices, plus the current value
     * when the site's default is another one. It is the setting for all lists (see ListState).
     *
     * @param   integer  $limit  The current number, 0 for all.
     *
     * @return  string
     */
    public static function limit(int $limit): string
    {
        $limits = array_unique(array_merge(self::LIMITS, $limit > 0 ? [$limit] : []));
        sort($limits);

        $options = [];

        foreach ($limits as $value)
        {
            $options[] = HTMLHelper::_('select.option', (string) $value, (string) $value);
        }

        $options[] = HTMLHelper::_('select.option', '0', Text::_('JALL'));

        return HTMLHelper::_('select.genericlist', $options, 'limit',
            'class="form-select js-select-submit-on-change" aria-label="' . Text::_('JGLOBAL_LIST_LIMIT') . '" title="' . Text::_('JGLOBAL_LIST_LIMIT') . '"',
            'value', 'text', (string) $limit, 'list_limit');
    }

    /**
     * The sort select: each column ascending and descending. The column headers made with sort()
     * set it through Joomla's searchtools script.
     *
     * @param   array   $columns    key => language key of the column, in the order to offer them.
     * @param   string  $ordering   The current column key.
     * @param   string  $direction  The current direction, ASC or DESC.
     *
     * @return  string
     */
    public static function ordering(array $columns, string $ordering, string $direction): string
    {
        $options = [];

        foreach ($columns as $key => $label)
        {
            foreach (['ASC', 'DESC'] as $dir)
            {
                $options[] = HTMLHelper::_('select.option', $key . ' ' . $dir, Text::sprintf('COM_TICKETSTATION_SORT_' . $dir, Text::_($label)));
            }
        }

        return HTMLHelper::_('select.genericlist', $options, 'list_fullordering',
            'class="form-select js-stools-field-order js-select-submit-on-change" aria-label="' . Text::_('JGLOBAL_SORT_BY') . '" title="' . Text::_('JGLOBAL_SORT_BY') . '"',
            'value', 'text', $ordering . ' ' . $direction, 'list_fullordering');
    }

    /**
     * A column header that sorts the list on that column, and on a second click the other way.
     *
     * @param   string  $title         Language key of the column.
     * @param   string  $key           The column key, as in the model's sort columns.
     * @param   string  $ordering      The current column key.
     * @param   string  $direction     The current direction, ASC or DESC.
     * @param   string  $newDirection  The direction a first click sorts in: 'asc' for names,
     *                                 'desc' for dates and amounts.
     *
     * @return  string
     */
    public static function sort(string $title, string $key, string $ordering, string $direction, string $newDirection = 'asc'): string
    {
        return HTMLHelper::_('searchtools.sort', $title, $key, strtolower($direction), $ordering, null, $newDirection);
    }
}
