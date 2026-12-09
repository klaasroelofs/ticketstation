<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Administrator\Model\Mixin;

defined('_JEXEC') || die;

use Joomla\CMS\Factory;

/**
 * The page, search, filters and sort order of a backend list, kept in the user state under a
 * prefix of that list only ("com_ticketstation.<list>."), so a search or page in one list never
 * carries over to another.
 *
 * The request parameters stay the ones the list templates post (searchbox, limitstart,
 * filter_*, list_fullordering). A changed filter or search starts again at the first page: the
 * page the list was on could hold nothing of the new selection. The number of rows per page is
 * Joomla's own setting for all lists (global.list.limit).
 */
trait ListState
{
    /**
     * The columns the list can be sorted on: key => SQL expression. Only these ever reach the
     * query, so a posted sort order can never inject SQL.
     *
     * @var  array
     */
    private $sortColumns = [];

    /**
     * Puts the list's page, filters and sort order in the model state: 'limit', 'limitstart',
     * 'filter.<name>' for each filter, and 'list.ordering' and 'list.direction' when the list can
     * be sorted.
     *
     * @param   string  $list     Name of the list, e.g. 'clients'.
     * @param   array   $filters  name => [request parameter, default, filter type]. A filter
     *                            named 'search' is trimmed.
     * @param   array   $sorting  The columns the list can be sorted on, key => SQL expression,
     *                            and as last element 'default' => '<key> ASC|DESC'. Empty: the
     *                            list has a fixed order.
     *
     * @return  void
     */
    protected function populateListState(string $list, array $filters = [], array $sorting = [])
    {
        $app     = Factory::getApplication();
        $context = 'com_ticketstation.' . $list . '.';
        $changed = false;

        foreach ($filters as $name => [$request, $default, $type])
        {
            $previous = $app->getUserState($context . $name, $default);
            $value    = $app->getUserStateFromRequest($context . $name, $request, $default, $type);

            if ($name === 'search')
            {
                $value = trim((string) $value);
            }

            $changed = $changed || (string) $previous !== (string) $value;

            $this->setState('filter.' . $name, $value);
        }

        if ($sorting)
        {
            $this->populateSortState($context, $sorting);
        }

        $limit      = (int) $app->getUserStateFromRequest('global.list.limit', 'limit', $app->get('list_limit'), 'uint');
        $limitstart = (int) $app->getUserStateFromRequest($context . 'limitstart', 'limitstart', 0, 'uint');

        if ($changed)
        {
            $limitstart = 0;
            $app->setUserState($context . 'limitstart', 0);
        }

        // In case limit has been changed, adjust limitstart accordingly
        $limitstart = ($limit != 0 ? (int) (floor($limitstart / $limit) * $limit) : 0);

        $this->setState('limit', $limit);
        $this->setState('limitstart', $limitstart);

        // The state is complete: ListModel::populateState() must not run over it.
        $this->__state_set = true;
    }

    /**
     * Reads the chosen sort order, "<key> <direction>", and falls back to the list's default
     * when it names a column the list does not offer (or nothing was chosen).
     *
     * @param   string  $context  The user state prefix of the list.
     * @param   array   $sorting  See populateListState().
     *
     * @return  void
     */
    private function populateSortState(string $context, array $sorting)
    {
        $default = (string) ($sorting['default'] ?? '');
        unset($sorting['default']);

        $this->sortColumns = $sorting;

        $value = (string) Factory::getApplication()->getUserStateFromRequest($context . 'fullordering', 'list_fullordering', $default, 'string');

        if (!$this->isSortValue($value))
        {
            $value = $default;
            Factory::getApplication()->setUserState($context . 'fullordering', $value);
        }

        [$key, $direction] = explode(' ', $value);

        $this->setState('list.ordering', $key);
        $this->setState('list.direction', $direction);
    }

    /**
     * Whether a sort order is "<key> ASC" or "<key> DESC" for a column of this list.
     *
     * @param   string  $value  The sort order.
     *
     * @return  boolean
     */
    private function isSortValue(string $value): bool
    {
        $parts = explode(' ', $value);

        return count($parts) === 2 && isset($this->sortColumns[$parts[0]]) && in_array($parts[1], ['ASC', 'DESC'], true);
    }

    /**
     * The ORDER BY clause of the chosen sort order, e.g. "e.eventdate DESC". A column of several
     * expressions ("a, b") sorts each of them in the chosen direction.
     *
     * @return  string  Empty when the list cannot be sorted.
     */
    protected function getSortClause(): string
    {
        $key = (string) $this->getState('list.ordering');

        if (!isset($this->sortColumns[$key]))
        {
            return '';
        }

        $direction = $this->getState('list.direction') === 'ASC' ? 'ASC' : 'DESC';

        return implode(', ', array_map(static function ($expression) use ($direction) {
            return trim($expression) . ' ' . $direction;
        }, explode(',', $this->sortColumns[$key])));
    }
}
