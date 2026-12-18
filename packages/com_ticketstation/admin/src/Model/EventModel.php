<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\Filesystem\File;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\AdminModel;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Date;
use Ticketstation\Component\Ticketstation\Administrator\Helper\TicketCategories;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Ticketstarter;


/**
 * Ticketstation Event Model
 * @since 0.0.1
 */
class EventModel extends AdminModel
{
    /**
     * @var int|\Joomla\Database\DatabaseInterface|mixed
     */
    private $eventid;

    /**
     * Method to get the record form.
     *
     * @param   array    $data      Data for the form. [optional]
     * @param   boolean  $loadData  True if the form is to load its own data (default case), false if not. [optional]
     *
     * @return  Form|boolean  A Form object on success, false on failure
     *
     * @since 1.0
     */
    public function getForm($data = array(), $loadData = true)
    {
        // Get the form.
        $form = $this->loadForm('com_ticketstation.event', 'event', array('control' => 'jform', 'load_data' => $loadData));

        if (empty($form))
        {
            return false;
        }

        return $form;
    }

    /**
     * Method to get the data that should be injected in the form.
     *
     * @return  mixed  The data for the form.
     *
     * @since   1.0
     */
    protected function loadFormData()
    {
        // Check the session for previously entered form data.
        $app  = Factory::getApplication();
        $data = $app->getUserState('com_ticketstation.edit.event.data', array());

        if (empty($data))
        {
            $session = $app->getSession();
            $session_postdata = $session->get('postdata');
            if (!empty($session_postdata)) {
                $data = (object) $session_postdata;
                $session->clear('postdata');
            } else {
                $input      	= $app->getInput()->get('cid', array(0), 'array');
                $this->eventid 	= (int)$input[0];
                $data 			= $this->getItem($this->eventid);

                // A new event starts on today's date, not with the blank date of the table default
                if (!$this->eventid && is_object($data) && !Date::isDate($data->eventdate ?? null)) {
                    $data->eventdate = Date::localNow('Y-m-d');
                }
            }
        }

        $this->preprocessData('com_ticketstation.event', $data);

        return $data;
    }

    function getItem($pk = null)
    {

        $app  			= Factory::getApplication();
        $input      	= $app->getInput()->get('cid', array(0), 'array');
        $this->eventid 	= (int)$input[0];

        return parent::getItem($this->eventid);

    }

    public function store($data)
    {
        $app    = Factory::getApplication();
        $jinput = $app->getInput();
        $table  = $this->getTable();

        if (!$table->save($data)) {
            Factory::getApplication()->enqueueMessage(Text::_('COM_TICKETSTATION_ERROR_SAVE_FAILED'), 'error');
            $this->setError($table->getError());
            return false;
        }

        if ($data['eventid'] != 0)
        {
            $this->eventid = $data['eventid'];
        }
        else
        {
            $this->eventid = $this->_db->insertid();
        }

        // Table::store() skips null values, so a publish or unpublish date that was emptied in the
        // form would keep its old value. Write those NULLs explicitly.
        $cleared = array_filter(['startdate', 'closingdate'], static fn ($field) => array_key_exists($field, $data) && $data[$field] === null);

        if ($cleared && (int) $this->eventid > 0) {
            $db    = $this->getDatabase();
            $query = $db->getQuery(true)
                ->update($db->quoteName('#__ticketstation_events'))
                ->where($db->quoteName('eventid') . ' = ' . (int) $this->eventid);

            foreach ($cleared as $field) {
                $query->set($db->quoteName($field) . ' = NULL');
            }

            $db->setQuery($query)->execute();
        }

        // On or off sale at once by its (new) dates
        Ticketstarter::syncEvents([(int) $this->eventid]);

        // Store files on server
        $files = $jinput->files->get('jform');

        // Ticket Background Image (for view=Upcoming frontend)
        $event_bg = $files['backgroundupcomingfile'];
        $path 		= JPATH_ADMINISTRATOR . '/components/com_ticketstation/assets/images/ticketbackgrounds/';

        if ($event_bg['name']) {

            $event_bg['name'] = File::makeSafe($event_bg['name']);
            ## The link to the previous saved data.
            $link = 'index.php?option=com_ticketstation&view=event&layout=edit&cid='.$this->eventid;

            // Check if submitted filetype is supported
            $allowed = array('image/jpeg','image/JPG','image/jpg');
            if (!in_array($event_bg['type'], $allowed)) {
                $app->enqueueMessage($event_bg['name'].' '.Text::_( 'COM_TICKETSTATION_ONLY_JPG_ALLOWED'), 'error');
                $app->redirect($link);
            }

            $event = 'event'.$this->eventid;


            chmod ($event_bg['tmp_name'], 0755);

            // Moving the file to the destination folder
            if (!File::upload($event_bg['tmp_name'], $path . $event . '.jpg')) {
                $app->enqueueMessage($event_bg['name'].' '.Text::_( 'COM_TICKETSTATION_COULD_NOT_MOVE_FILE'), 'error');
                $app->redirect($link);
            }

        }

        return true;

    }

    function getEventID()
    {
        return $this->eventid;
    }

    /**
     * The dates of an event as they are stored now: eventdate, startdate and closingdate.
     */
    public function getStoredDates(int $eventid): array
    {
        if ($eventid <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $db->setQuery($db->getQuery(true)
            ->select($db->quoteName(['eventdate', 'startdate', 'closingdate']))
            ->from($db->quoteName('#__ticketstation_events'))
            ->where($db->quoteName('eventid') . ' = ' . $eventid));

        return (array) $db->loadAssoc();
    }

    /**
     * The number of tickets of an event, children of multiseat tickets included.
     * Test and live tickets both count: moving an event moves all of them.
     */
    public function getTicketCount(int $eventid): int
    {
        if ($eventid <= 0) {
            return 0;
        }

        $db = $this->getDatabase();
        $db->setQuery($db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__ticketstation_tickets'))
            ->where($db->quoteName('eventid') . ' = ' . $eventid));

        return (int) $db->loadResult();
    }

    /**
     * Moves the dates of all tickets of an event by a number of days, keeping the time of day
     * (20:00 stays 20:00, also across a change between summer and winter time). That is the
     * ticket's own date and time, when it is published and when its sale stops.
     *
     * @param   int  $eventid  The event
     * @param   int  $days     Days to move, negative for earlier
     *
     * @return  int  The number of tickets moved
     */
    public function shiftTicketDates(int $eventid, int $days): int
    {
        if ($eventid <= 0 || $days === 0) {
            return 0;
        }

        $db   = $this->getDatabase();
        $set  = [];

        foreach (['startdate', 'enddate', 'publish_date_time', 'sale_stop'] as $column) {
            $name  = $db->quoteName($column);
            // A blank date ('0000-00-00') stays as it is
            $set[] = $name . ' = IF(' . $name . ' > ' . $db->quote('1000-01-01')
                . ', DATE_ADD(' . $name . ', INTERVAL ' . $days . ' DAY), ' . $name . ')';
        }

        $db->setQuery($db->getQuery(true)
            ->update($db->quoteName('#__ticketstation_tickets'))
            ->set($set)
            ->where($db->quoteName('eventid') . ' = ' . $eventid));
        $db->execute();

        $shifted = (int) $db->getAffectedRows();

        // A category's own sales stop moved along above; the rest it takes from its parent
        TicketCategories::mirrorEvent($eventid);

        // On or off sale at once by the moved dates
        $db->setQuery($db->getQuery(true)
            ->select($db->quoteName('ticketid'))
            ->from($db->quoteName('#__ticketstation_tickets'))
            ->where($db->quoteName('eventid') . ' = ' . $eventid)
            ->where($db->quoteName('parent') . ' = 0'));
        Ticketstarter::syncTickets(array_map('intval', $db->loadColumn()));

        return $shifted;
    }

}