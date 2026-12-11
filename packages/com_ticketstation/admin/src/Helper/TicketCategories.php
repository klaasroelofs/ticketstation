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
use Joomla\Registry\Registry;

/**
 * Price categories and sections: the child tickets of a parent ticket (parent > 0). A category
 * keeps its own row and ticket id (orders, VAT, PDFs, scanning, coupons and wallets hang on it),
 * but its sale state comes from the parent: mirror() copies the sale fields over and sets
 * published = parent published AND the category's own switch `active`. So every query that asks
 * "is this on sale?" can keep looking at one row.
 *
 * Every writer of `published` or a sale field of a ticket calls mirror() afterwards: saving a
 * ticket, the publish toggle of the ticket list, the Ticketstarter cron, copying an event and
 * shifting its dates.
 *
 * Not mirrored: show_seatplans (the readers of a category look at the parent's), the capacity and
 * how it's split (counter_choice, chosen on the parent), price, VAT, min./max., the ticket code
^ * and the PDF layout. Categories are managed in a table on their parent's tab (formRows(), save()).
 */
class TicketCategories
{
    /**
     * The sale fields a category always takes from its parent.
     */
    public const FOLLOWED = [
        'eventid',
        'venue',
        'startdate',
        'enddate',
        'doors_open',
        'scans_on',
        'use_auto_publish',
        'publish_date_time',
        'presale_display',
        // The free text on the ticket (decided 2026-12-11; the ticket code stays per category)
        'freetext_1',
    ];

    /**
     * The sales stop, which a category takes from its parent unless it has one of its own
     * (own_sale_stop, for an early bird category that stops before the rest).
     */
    public const SALE_STOP = ['use_sale_stop', 'sale_stop'];

    /**
     * Copies the sale state of a parent ticket to its categories; without a parent id, of all
     * parent tickets (the cron, the conversion on update).
     *
     * @param   int|null  $parentId  the parent ticket; a category's id is taken as its parent's
     *
     * @return  int  the number of categories that changed
     */
    public static function mirror(?int $parentId = null): int
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        if ($parentId !== null)
        {
            $parentId = self::parentOf($parentId);

            if ($parentId <= 0)
            {
                return 0;
            }
        }

        $set = [];

        foreach (self::FOLLOWED as $column)
        {
            $set[] = 'c.' . $db->quoteName($column) . ' = p.' . $db->quoteName($column);
        }

        foreach (self::SALE_STOP as $column)
        {
            $set[] = 'c.' . $db->quoteName($column) . ' = IF(c.' . $db->quoteName('own_sale_stop') . ' = 1, c.'
                . $db->quoteName($column) . ', p.' . $db->quoteName($column) . ')';
        }

        // On sale when the parent is, the category is switched on and its own sales stop (if any)
        // hasn't passed. The parent's own stop and end are already in its published.
        $set[] = 'c.' . $db->quoteName('published') . ' = IF(p.' . $db->quoteName('published') . ' = 1 AND '
            . self::offeredSql('c') . ', 1, 0)';

        $sql = 'UPDATE ' . $db->quoteName('#__ticketstation_tickets') . ' AS c'
            . ' INNER JOIN ' . $db->quoteName('#__ticketstation_tickets') . ' AS p ON p.' . $db->quoteName('ticketid') . ' = c.' . $db->quoteName('parent')
            . ' SET ' . implode(', ', $set)
            . ' WHERE c.' . $db->quoteName('parent') . ' > 0'
            . ($parentId !== null ? ' AND p.' . $db->quoteName('ticketid') . ' = ' . (int) $parentId : '');

        $db->setQuery($sql)->execute();

        return (int) $db->getAffectedRows();
    }

    /**
     * SQL condition for a category that is offered whenever its parent is on sale: switched on and
     * its own sales stop (if any) not passed. For lists of the categories inside one ticket where
     * the parent may not be on sale yet (Box Office, early access).
     *
     * @param   string  $alias  the table alias of the category
     */
    public static function offeredSql(string $alias): string
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $c  = $alias . '.';

        return '(' . $c . $db->quoteName('active') . ' = 1 AND NOT (' . $c . $db->quoteName('own_sale_stop') . ' = 1 AND '
            . $c . $db->quoteName('use_sale_stop') . ' = 1 AND ' . $c . $db->quoteName('sale_stop') . ' < '
            . $db->quote(Date::localNow()) . '))';
    }

    /**
     * Mirrors the parents of the given tickets once each (categories and parents may be mixed).
     *
     * @param   int[]  $ticketIds
     */
    public static function mirrorFor(array $ticketIds): void
    {
        $parents = [];

        foreach ($ticketIds as $ticketId)
        {
            $parent = self::parentOf((int) $ticketId);

            if ($parent > 0)
            {
                $parents[$parent] = true;
            }
        }

        foreach (array_keys($parents) as $parent)
        {
            self::mirror($parent);
        }
    }

    /**
     * Mirrors all parent tickets of an event.
     */
    public static function mirrorEvent(int $eventId): void
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery($db->getQuery(true)
            ->select('DISTINCT ' . $db->quoteName('c.parent'))
            ->from($db->quoteName('#__ticketstation_tickets', 'c'))
            ->innerJoin($db->quoteName('#__ticketstation_tickets', 'p') . ' ON ' . $db->quoteName('p.ticketid') . ' = ' . $db->quoteName('c.parent'))
            ->where('(' . $db->quoteName('p.eventid') . ' = ' . $eventId . ' OR ' . $db->quoteName('c.eventid') . ' = ' . $eventId . ')'));

        foreach ($db->loadColumn() as $parent)
        {
            self::mirror((int) $parent);
        }
    }

    /**
     * Switches categories on or off, the publish toggle of a category in the ticket list.
     *
     * @param   int[]  $ticketIds  only the categories among them are changed
     */
    public static function setActive(array $ticketIds, bool $active): void
    {
        $ticketIds = array_filter(array_map('intval', $ticketIds));

        if (!$ticketIds)
        {
            return;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery($db->getQuery(true)
            ->update($db->quoteName('#__ticketstation_tickets'))
            ->set($db->quoteName('active') . ' = ' . ($active ? 1 : 0))
            ->whereIn($db->quoteName('ticketid'), $ticketIds)
            ->where($db->quoteName('parent') . ' > 0'))
            ->execute();

        self::mirrorFor($ticketIds);
    }

    /**
     * The categories among the given tickets.
     *
     * @param   int[]  $ticketIds
     *
     * @return  int[]
     */
    public static function categoriesAmong(array $ticketIds): array
    {
        $ticketIds = array_filter(array_map('intval', $ticketIds));

        if (!$ticketIds)
        {
            return [];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery($db->getQuery(true)
            ->select($db->quoteName('ticketid'))
            ->from($db->quoteName('#__ticketstation_tickets'))
            ->whereIn($db->quoteName('ticketid'), $ticketIds)
            ->where($db->quoteName('parent') . ' > 0'));

        return array_map('intval', $db->loadColumn());
    }

    /**
     * The parent tickets whose categories are all switched off. Such a ticket is not on sale: it
     * is never sold as itself, so it stays unpublished (ticket save, list toggle, automatic
     * publishing) until a category is switched on again.
     *
     * @param   int[]|null  $among  only these tickets; null for all
     *
     * @return  int[]
     */
    public static function allOff(?array $among = null): array
    {
        if ($among !== null && !$among)
        {
            return [];
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->select($db->quoteName('parent'))
            ->from($db->quoteName('#__ticketstation_tickets'))
            ->where($db->quoteName('parent') . ' > 0')
            ->group($db->quoteName('parent'))
            ->having('MAX(' . $db->quoteName('active') . ') = 0');

        if ($among !== null)
        {
            $query->where($db->quoteName('parent') . ' IN (' . implode(',', array_map('intval', $among)) . ')');
        }

        $db->setQuery($query);

        return array_map('intval', $db->loadColumn());
    }

    /**
     * The ticket whose design (eTicket-<id>.jpg/.pdf) and layout fields a ticket prints with: a
     * category without a design of its own (own_design) prints like its parent ticket.
     */
    public static function layoutTicket(int $ticketId): int
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery($db->getQuery(true)
            ->select([$db->quoteName('parent'), $db->quoteName('own_design')])
            ->from($db->quoteName('#__ticketstation_tickets'))
            ->where($db->quoteName('ticketid') . ' = ' . $ticketId));
        $row = $db->loadObject();

        return $row && (int) $row->parent > 0 && (int) $row->own_design === 0 ? (int) $row->parent : $ticketId;
    }

    /**
     * Whether a column of the tickets table belongs to the printed layout (Ticket layout tab): size,
     * orientation, font, alignment and the colour, size and position of every field.
     */
    public static function isLayoutColumn(string $column): bool
    {
        return in_array($column, ['ticket_size', 'override_ticketsize', 'ticket_orientation', 'ticket_font',
                'ticket_textalign', 'qrcode_width'], true)
            || (bool) preg_match('/_(fontcolor|fontsize|position|prependtext|prependtext_print|centered)$/', $column);
    }

    /**
     * Puts the layout fields of the ticket it prints like (layoutTicket()) on a row with the columns
     * of a ticket, such as the order row of ticketcreator.
     *
     * @return  int  the ticket whose design file to draw
     */
    public static function applyLayout(object $row): int
    {
        $ticketId = (int) ($row->ticketid ?? 0);
        $layoutId = self::layoutTicket($ticketId);

        if ($layoutId === $ticketId)
        {
            return $ticketId;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery($db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__ticketstation_tickets'))
            ->where($db->quoteName('ticketid') . ' = ' . $layoutId));
        $layout = $db->loadAssoc();

        foreach ((array) $layout as $column => $value)
        {
            if (self::isLayoutColumn($column))
            {
                $row->$column = $value;
            }
        }

        return $layoutId;
    }

    /**
     * 2.45.0-rc3: a category prints like its parent unless own_design is on. Switches it on, once,
     * for the existing child tickets that printed differently from their parent: with a design
     * file of their own, or, where neither has one, with other layout fields. A child without a
     * design whose parent has one now prints with the parent's design.
     *
     * @param   bool  $fresh  a new install: there is nothing to convert
     */
    public static function convertDesigns(bool $fresh = false): void
    {
        $params = self::params();

        if ((int) $params->get('categories_designs_converted', 0) === 1)
        {
            return;
        }

        if (!$fresh)
        {
            $db     = Factory::getContainer()->get('DatabaseDriver');
            $folder = JPATH_ADMINISTRATOR . '/components/com_ticketstation/assets/etickets/eTicket-';
            $file   = static fn ($id) => file_exists($folder . (int) $id . '.jpg') || file_exists($folder . (int) $id . '.pdf');

            $db->setQuery('SELECT c.*, p.ticketid AS parent_id FROM ' . $db->quoteName('#__ticketstation_tickets') . ' AS c'
                . ' INNER JOIN ' . $db->quoteName('#__ticketstation_tickets') . ' AS p ON p.' . $db->quoteName('ticketid') . ' = c.' . $db->quoteName('parent'));

            foreach ($db->loadAssocList() as $child)
            {
                $own = $file($child['ticketid']);

                if (!$own && !$file($child['parent_id']))
                {
                    $db->setQuery($db->getQuery(true)
                        ->select('*')
                        ->from($db->quoteName('#__ticketstation_tickets'))
                        ->where($db->quoteName('ticketid') . ' = ' . (int) $child['parent_id']));
                    $parent = $db->loadAssoc();

                    foreach ($child as $column => $value)
                    {
                        if (self::isLayoutColumn($column) && (string) $value !== (string) ($parent[$column] ?? ''))
                        {
                            $own = true;
                            break;
                        }
                    }
                }

                if ($own)
                {
                    $db->setQuery($db->getQuery(true)
                        ->update($db->quoteName('#__ticketstation_tickets'))
                        ->set($db->quoteName('own_design') . ' = 1')
                        ->where($db->quoteName('ticketid') . ' = ' . (int) $child['ticketid']))
                        ->execute();
                }
            }
        }

        $params->set('categories_designs_converted', 1);
        self::saveParams($params);
    }

    /**
     * 2.45.0-rc10: the layout field "Ticket name" prints the name of the ticket and the new field
     * "Category" the name of the category. Before, a category printed its own name at the ticket
     * name position. Moves that position, once, to the category field for every ticket with
     * categories and every category, so their tickets print as before.
     *
     * @param   bool  $fresh  a new install: there is nothing to convert
     */
    public static function moveCategoryNames(bool $fresh = false): void
    {
        $params = self::params();

        if ((int) $params->get('categories_names_moved', 0) === 1)
        {
            return;
        }

        if (!$fresh)
        {
            $db    = Factory::getContainer()->get('DatabaseDriver');
            $table = $db->quoteName('#__ticketstation_tickets');

            $db->setQuery('UPDATE ' . $table
                . ' SET category_fontcolor = ticketname_fontcolor, category_fontsize = ticketname_fontsize,'
                . ' category_position = ticketname_position, ticketname_position = ' . $db->quote('')
                . ' WHERE category_position = ' . $db->quote('')
                . ' AND ticketname_position LIKE ' . $db->quote('%-%')
                . ' AND (parent > 0 OR ticketid IN (SELECT p FROM (SELECT DISTINCT parent AS p FROM ' . $table . ' WHERE parent > 0) AS x))')
                ->execute();
        }

        $params->set('categories_names_moved', 1);
        self::saveParams($params);
    }

    /**
     * Whether a ticket is a category or has categories: then its tickets carry a category name.
     */
    public static function hasCategories(int $ticketId): bool
    {
        if ($ticketId <= 0)
        {
            return false;
        }

        if (self::categoryOf($ticketId) > 0)
        {
            return true;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery($db->getQuery(true)
            ->select('1')
            ->from($db->quoteName('#__ticketstation_tickets'))
            ->where($db->quoteName('parent') . ' = ' . $ticketId), 0, 1);

        return (bool) $db->loadResult();
    }

    /**
     * The names a ticket prints (layout fields "Ticket name" and "Category"): for a category the
     * name of its ticket and its own name, for any other ticket its own name and none.
     *
     * @return  array{0: string, 1: string}
     */
    public static function printNames(int $ticketId): array
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery($db->getQuery(true)
            ->select(['t.ticketname', 'p.ticketname AS parentname'])
            ->from($db->quoteName('#__ticketstation_tickets', 't'))
            ->join('LEFT', $db->quoteName('#__ticketstation_tickets', 'p') . ' ON p.ticketid = t.parent AND t.parent > 0')
            ->where('t.ticketid = ' . $ticketId));
        $row = $db->loadObject();

        if (!$row)
        {
            return ['', ''];
        }

        return $row->parentname !== null ? [(string) $row->parentname, (string) $row->ticketname] : [(string) $row->ticketname, ''];
    }

    /**
     * The categories of a parent ticket as rows of the table on its tab (the subform
     * "categories" of forms/ticket.xml). Verkoop tot (sale_stop) is only filled in for a category
     * with a sales stop of its own.
     *
     * @return  array<string,array>
     */
    public static function formRows(int $parentId): array
    {
        if ($parentId <= 0)
        {
            return [];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery($db->getQuery(true)
            ->select(['ticketid', 'ticketname', 'ticketcode', 'ticketprice', 'vat_percentage', 'min_qty', 'max_qty',
                'starting_total_tickets', 'active', 'own_sale_stop', 'use_sale_stop', 'sale_stop', 'own_design'])
            ->from($db->quoteName('#__ticketstation_tickets'))
            ->where($db->quoteName('parent') . ' = ' . $parentId)
            ->order($db->quoteName('ticketid') . ' ASC'));

        $rows = [];

        foreach ($db->loadObjectList() as $i => $child)
        {
            $own = (int) $child->own_sale_stop === 1 && (int) $child->use_sale_stop === 1;

            $rows['categories' . $i] = [
                'ticketid'               => (int) $child->ticketid,
                'ticketname'             => $child->ticketname,
                'ticketcode'             => $child->ticketcode,
                'ticketprice'            => $child->ticketprice,
                'vat_percentage'         => $child->vat_percentage,
                'min_qty'                => $child->min_qty,
                'max_qty'                => $child->max_qty,
                'starting_total_tickets' => $child->starting_total_tickets,
                'sale_stop'              => $own ? $child->sale_stop : '',
                'active'                 => (int) $child->active,
                'own_design'             => (int) $child->own_design,
            ];
        }

        return $rows;
    }

    /**
     * Saves the table of categories of a parent ticket: changes the existing ones, makes the new
     * ones (as a copy of the parent: layout, code, free text) and removes the ones taken out of
     * the table. A category with orders or seats is switched off instead of removed. Mirrors the
     * parent afterwards.
     *
     * @param   array  $rows  the posted subform rows
     *
     * @return  string[]  the names of the categories that were switched off instead of removed
     */
    public static function save(int $parentId, array $rows): array
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery($db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__ticketstation_tickets'))
            ->where($db->quoteName('ticketid') . ' = ' . $parentId));
        $parent = $db->loadAssoc();

        if (!$parent || (int) $parent['parent'] !== 0)
        {
            return [];
        }

        $db->setQuery($db->getQuery(true)
            ->select([$db->quoteName('ticketid'), $db->quoteName('ticketname'), $db->quoteName('own_design')])
            ->from($db->quoteName('#__ticketstation_tickets'))
            ->where($db->quoteName('parent') . ' = ' . $parentId));
        $existing = $db->loadAssocList('ticketid');

        $kept     = [];
        $designed = [];

        foreach ($rows as $row)
        {
            $row  = (array) $row;
            $name = trim((string) ($row['ticketname'] ?? ''));

            if ($name === '')
            {
                continue;
            }

            $saleStop = trim((string) ($row['sale_stop'] ?? ''));
            $own      = Date::isDate($saleStop);

            // Its own code on the ticket and at the door; without one the parent's
            $code = substr(trim((string) ($row['ticketcode'] ?? '')), 0, 5);

            $fields = [
                'ticketname'     => $name,
                'ticketcode'     => $code !== '' ? $code : (string) $parent['ticketcode'],
                'ticketprice'    => (float) str_replace(',', '.', (string) ($row['ticketprice'] ?? 0)),
                'vat_percentage' => (float) str_replace(',', '.', (string) ($row['vat_percentage'] ?? 0)),
                'min_qty'        => max(0, (int) ($row['min_qty'] ?? 0)),
                'max_qty'        => max(0, (int) ($row['max_qty'] ?? 0)),
                'active'         => (int) ($row['active'] ?? 1) === 1 ? 1 : 0,
                'own_sale_stop'  => $own ? 1 : 0,
                'own_design'     => (int) ($row['own_design'] ?? 0) === 1 ? 1 : 0,
            ];

            // Not in the table when the capacity is shared: leave it as it is
            if (array_key_exists('starting_total_tickets', $row))
            {
                $fields['starting_total_tickets'] = max(0, (int) $row['starting_total_tickets']);
            }

            // Its own sales stop; without one mirror() takes the parent's
            if ($own)
            {
                $fields['use_sale_stop'] = 1;
                $fields['sale_stop']     = Date::fromForm($saleStop);
            }

            $id = (int) ($row['ticketid'] ?? 0);

            if ($id > 0 && isset($existing[$id]))
            {
                $object = (object) (['ticketid' => $id] + $fields);
                $db->updateObject('#__ticketstation_tickets', $object, 'ticketid');
                $kept[$id] = true;

                if ($fields['own_design'] === 1 && (int) $existing[$id]['own_design'] === 0)
                {
                    $designed[] = $id;
                }

                continue;
            }

            // A new category starts as a copy of its parent
            $object = (object) array_merge($parent, $fields, [
                'parent'                 => $parentId,
                'published'              => 0,
                'starting_total_tickets' => $fields['starting_total_tickets'] ?? 0,
            ]);
            unset($object->ticketid, $object->created, $object->modified);
            $db->insertObject('#__ticketstation_tickets', $object, 'ticketid');
            $kept[(int) $object->ticketid] = true;

            if ($fields['own_design'] === 1)
            {
                $designed[] = (int) $object->ticketid;
            }
        }

        // Own design switched on: start from the parent's design and layout
        foreach ($designed as $id)
        {
            self::copyDesign($parent, $id);
        }

        $switchedOff = [];

        foreach ($existing as $id => $category)
        {
            $name = $category['ticketname'];

            if (isset($kept[(int) $id]))
            {
                continue;
            }

            if (self::inUse((int) $id))
            {
                $db->setQuery($db->getQuery(true)
                    ->update($db->quoteName('#__ticketstation_tickets'))
                    ->set($db->quoteName('active') . ' = 0')
                    ->where($db->quoteName('ticketid') . ' = ' . (int) $id))
                    ->execute();
                $switchedOff[] = $name;

                continue;
            }

            $db->setQuery($db->getQuery(true)
                ->delete($db->quoteName('#__ticketstation_tickets'))
                ->where($db->quoteName('ticketid') . ' = ' . (int) $id))
                ->execute();
            self::forgetAligned((int) $id);
            self::deleteDesign((int) $id);
        }

        self::mirror($parentId);

        return $switchedOff;
    }

    /**
     * Gives a category the design file and layout fields of its parent, as the start of a design of
     * its own. A category that still has a design file (Own design switched off and on again) keeps
     * its design and layout.
     *
     * @param   array  $parent  the parent ticket's row
     */
    private static function copyDesign(array $parent, int $categoryId): void
    {
        $folder = JPATH_ADMINISTRATOR . '/components/com_ticketstation/assets/etickets/eTicket-';

        if (is_file($folder . $categoryId . '.pdf') || is_file($folder . $categoryId . '.jpg'))
        {
            return;
        }

        $db     = Factory::getContainer()->get('DatabaseDriver');
        $layout = ['ticketid' => $categoryId];

        foreach ($parent as $column => $value)
        {
            if (self::isLayoutColumn($column))
            {
                $layout[$column] = $value;
            }
        }

        $object = (object) $layout;
        $db->updateObject('#__ticketstation_tickets', $object, 'ticketid');

        foreach (['pdf', 'jpg'] as $ext)
        {
            if (is_file($folder . (int) $parent['ticketid'] . '.' . $ext))
            {
                copy($folder . (int) $parent['ticketid'] . '.' . $ext, $folder . $categoryId . '.' . $ext);
            }
        }
    }

    /**
     * Deletes the design file of a ticket, if it has one.
     */
    private static function deleteDesign(int $ticketId): void
    {
        foreach (['pdf', 'jpg'] as $ext)
        {
            $file = JPATH_ADMINISTRATOR . '/components/com_ticketstation/assets/etickets/eTicket-' . $ticketId . '.' . $ext;

            if (is_file($file))
            {
                unlink($file);
            }
        }
    }

    /**
     * Whether a category can't be removed: it has orders (also unpaid or test ones), seats on the
     * chart (a section) or people on the waiting list.
     */
    private static function inUse(int $ticketId): bool
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        foreach (['#__ticketstation_orders', '#__ticketstation_seatplancoords', '#__ticketstation_waitinglist'] as $table)
        {
            $db->setQuery($db->getQuery(true)
                ->select('1')
                ->from($db->quoteName($table))
                ->where($db->quoteName('ticketid') . ' = ' . $ticketId), 0, 1);

            if ($db->loadResult())
            {
                return true;
            }
        }

        return false;
    }

    /**
     * The component parameter that remembers which child tickets the update to 2.45.0 aligned with
     * their parent, and what they had before: [{id, fields: {column: old value}}].
     */
    public const ALIGNED_PARAM = 'categories_aligned';

    /**
     * The component parameter set once the child tickets have been converted.
     */
    public const CONVERTED_PARAM = 'categories_converted';

    /**
     * Converts the child tickets of a site from before 2.45.0, once (the installer script calls it
     * on every install and update). A child switched off while its parent is on sale stays off
     * (active = 0), every other one is switched on; a child with a sales stop of its own keeps it
     * (own_sale_stop). Then every child is aligned with its parent, and what changed is kept for
     * the notice on the dashboard and the ticket (aligned()).
     *
     * @param   bool  $fresh  a new install: there is nothing to convert
     */
    public static function convert(bool $fresh = false): void
    {
        $db     = Factory::getContainer()->get('DatabaseDriver');
        $params = self::params();

        if ((int) $params->get(self::CONVERTED_PARAM, 0) === 1)
        {
            return;
        }

        $aligned = [];

        if (!$fresh)
        {
            $columns = array_merge(self::FOLLOWED, self::SALE_STOP, ['published']);
            $before  = self::children($columns);
            $now     = Date::localNow();

            foreach ($before as $child)
            {
                $parent = $child->parentRow;

                // A sales stop of its own: on where the parent has none or another one
                $own = (int) $child->use_sale_stop === 1
                    && ((int) $parent->use_sale_stop !== 1 || (string) $child->sale_stop !== (string) $parent->sale_stop);
                $ownPassed = $own && (string) $child->sale_stop < $now;

                // Off while the parent is on sale (and not because its own stop passed): switched off
                $active = !((int) $parent->published === 1 && (int) $child->published === 0 && !$ownPassed);

                $db->setQuery($db->getQuery(true)
                    ->update($db->quoteName('#__ticketstation_tickets'))
                    ->set($db->quoteName('active') . ' = ' . ($active ? 1 : 0))
                    ->set($db->quoteName('own_sale_stop') . ' = ' . ($own ? 1 : 0))
                    ->where($db->quoteName('ticketid') . ' = ' . (int) $child->ticketid))
                    ->execute();
            }

            self::mirror();

            $after = self::children($columns);

            foreach ($before as $id => $child)
            {
                $fields = [];

                // A date whose switch is off before and after doesn't count: it isn't used
                $unused = [
                    'publish_date_time' => 'use_auto_publish',
                    'sale_stop'         => 'use_sale_stop',
                ];

                foreach ($columns as $column)
                {
                    if (!isset($after[$id]) || (string) $after[$id]->$column === (string) $child->$column)
                    {
                        continue;
                    }

                    if (isset($unused[$column]) && (int) $child->{$unused[$column]} === 0 && (int) $after[$id]->{$unused[$column]} === 0)
                    {
                        continue;
                    }

                    $fields[$column] = (string) $child->$column;
                }

                if ($fields)
                {
                    $aligned[] = ['id' => (int) $id, 'fields' => $fields];
                }
            }
        }

        $params->set(self::CONVERTED_PARAM, 1);
        $params->set(self::ALIGNED_PARAM, $aligned);
        self::saveParams($params);
    }

    /**
     * The child tickets the update to 2.45.0 aligned with their parent and that nobody has saved
     * since, with their old values.
     *
     * @return  array<int,array<string,string>>  ticket id => column => old value
     */
    public static function aligned(): array
    {
        $list = [];

        foreach ((array) self::params()->get(self::ALIGNED_PARAM, []) as $entry)
        {
            $entry = (array) $entry;

            if (!empty($entry['id']))
            {
                $list[(int) $entry['id']] = (array) ($entry['fields'] ?? []);
            }
        }

        return $list;
    }

    /**
     * Takes a ticket off the list of aligned() tickets: it has been saved since.
     */
    public static function forgetAligned(int $ticketId): void
    {
        $list = self::aligned();

        if (!isset($list[$ticketId]))
        {
            return;
        }

        unset($list[$ticketId]);

        $params = self::params();
        $params->set(self::ALIGNED_PARAM, array_map(
            static fn ($id, $fields) => ['id' => $id, 'fields' => $fields],
            array_keys($list),
            array_values($list)
        ));
        self::saveParams($params);
    }

    /**
     * The child tickets with the given columns, and their parent's as parentRow.
     *
     * @return  array<int,object>  by ticket id
     */
    private static function children(array $columns): array
    {
        $db     = Factory::getContainer()->get('DatabaseDriver');
        $select = ['c.ticketid'];

        foreach (array_unique(array_merge($columns, ['use_sale_stop', 'sale_stop', 'published'])) as $column)
        {
            $select[] = 'c.' . $db->quoteName($column);
            $select[] = 'p.' . $db->quoteName($column) . ' AS ' . $db->quoteName('p_' . $column);
        }

        $db->setQuery($db->getQuery(true)
            ->select($select)
            ->from($db->quoteName('#__ticketstation_tickets', 'c'))
            ->innerJoin($db->quoteName('#__ticketstation_tickets', 'p') . ' ON ' . $db->quoteName('p.ticketid') . ' = ' . $db->quoteName('c.parent'))
            ->where($db->quoteName('c.parent') . ' > 0'));

        $rows = [];

        foreach ($db->loadObjectList() as $row)
        {
            $parent = new \stdClass();

            foreach ((array) $row as $key => $value)
            {
                if (strpos($key, 'p_') === 0)
                {
                    $parent->{substr($key, 2)} = $value;
                    unset($row->$key);
                }
            }

            $row->parentRow = $parent;
            $rows[(int) $row->ticketid] = $row;
        }

        return $rows;
    }

    /**
     * The component parameters, fresh from the database (ComponentHelper caches them per request).
     */
    private static function params(): Registry
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery($db->getQuery(true)
            ->select($db->quoteName('params'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('com_ticketstation'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('component')));

        return new Registry((string) $db->loadResult());
    }

    private static function saveParams(Registry $params): void
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery($db->getQuery(true)
            ->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('params') . ' = ' . $db->quote($params->toString()))
            ->where($db->quoteName('element') . ' = ' . $db->quote('com_ticketstation'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('component')))
            ->execute();
    }

    /**
     * The parent ticket of a category; 0 for a parent ticket or a ticket that does not exist.
     */
    public static function categoryOf(int $ticketId): int
    {
        $parent = self::parentOf($ticketId);

        return $parent !== $ticketId ? $parent : 0;
    }

    /**
     * The parent ticket of a category, or the ticket itself when it is a parent (0 when unknown).
     */
    public static function parentOf(int $ticketId): int
    {
        if ($ticketId <= 0)
        {
            return 0;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        $db->setQuery($db->getQuery(true)
            ->select($db->quoteName('parent'))
            ->from($db->quoteName('#__ticketstation_tickets'))
            ->where($db->quoteName('ticketid') . ' = ' . $ticketId));

        $parent = $db->loadResult();

        if ($parent === null)
        {
            return 0;
        }

        return (int) $parent > 0 ? (int) $parent : $ticketId;
    }
}
