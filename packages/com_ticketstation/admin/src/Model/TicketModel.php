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
use Ticketstation\Component\Ticketstation\Administrator\Helper\Config;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Date;
use Ticketstation\Component\Ticketstation\Administrator\Helper\Ticket;
use Ticketstation\Component\Ticketstation\Administrator\Helper\TicketCategories;
use Ticketstation\Component\Ticketstation\Administrator\Helper\TicketDesign;
use Ticketstation\Component\Ticketstation\Administrator\Helper\WaitingList;


/**
 * Ticketstation Ticket Model
 * @since 0.0.1
 */
class TicketModel extends AdminModel
{
    /**
     * @var int|\Joomla\Database\DatabaseInterface|mixed
     */
    private $ticketid;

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
        $form = $this->loadForm('com_ticketstation.ticket', 'ticket', array('control' => 'jform', 'load_data' => $loadData));

        if (empty($form))
        {
            return false;
        }

        // The price is entered in the currency of the configuration
        $valuta = trim((string) ((new Config)->getPartialConfig(['valuta'])->valuta ?? ''));

        if ($valuta !== '')
        {
            $form->setFieldAttribute('ticketprice', 'addonBefore', $valuta);
        }

        // How capacity is split between a parent and its child tickets is chosen on the
        // parent; a child that shares the parent's capacity has none of its own to enter.
        $parentId = TicketCategories::categoryOf((int) $form->getValue('ticketid'));

        if ($parentId <= 0)
        {
            // Only a price category can have a sales stop of its own
            $form->removeField('own_sale_stop');

            // The capacity per category only when the parent splits it that way; a seated ticket's
            // capacity is its seats
            if ((int) $form->getValue('counter_choice') !== 1 || (int) $form->getValue('show_seatplans') === 1)
            {
                foreach ($form->getXml()->xpath('//field[@name="categories"]/form/field[@name="starting_total_tickets"]') as $node)
                {
                    $dom = dom_import_simplexml($node);
                    $dom->parentNode->removeChild($dom);
                }
            }
        }
        else
        {
            // A category has no categories of its own
            $form->removeField('categories');
            $form->removeField('categories_present');
        }

        if ($parentId > 0)
        {
            $form->removeField('counter_choice');

            // A price category takes its sale state from its parent (TicketCategories::mirror()),
            // apart from an own sales stop for an early bird category
            foreach (TicketCategories::FOLLOWED as $field)
            {
                $form->setFieldAttribute($field, 'readonly', 'true');
                $form->setFieldAttribute($field, 'description', 'COM_TICKETSTATION_CATEGORY_FOLLOWS_PARENT');
            }

            $form->setFieldAttribute('use_sale_stop', 'showon', 'own_sale_stop:1');
            $form->setFieldAttribute('sale_stop', 'showon', 'own_sale_stop:1');

            $parent = (new Ticket)->getTicketDetailsById($parentId);

            if ($parent && $parent->counter_choice == 0)
            {
                $form->setFieldAttribute('starting_total_tickets', 'readonly', 'true');
                $form->setFieldAttribute('starting_total_tickets', 'description', 'COM_TICKETSTATION_CAPACITY_SHARED_NOTE');
            }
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
        $data = $app->getUserState('com_ticketstation.edit.ticket.data', array());

        if (empty($data))
        {
            $session = $app->getSession();
            $session_postdata = $session->get('postdata');
            if (!empty($session_postdata)) {
                $data = (object) $session_postdata;
                $session->clear('postdata');
            } else {
                $input      	= $app->getInput()->get('cid', array(0), 'array');
                $this->ticketid	= (int)$input[0];
                $data 			= $this->getItem($this->ticketid);

                // A new ticket starts at the current time, not with the blank dates of the table defaults
                if (!$this->ticketid && is_object($data)) {
                    foreach (['startdate', 'enddate', 'publish_date_time', 'sale_stop'] as $field) {
                        if (!Date::isDate($data->$field ?? null)) {
                            $data->$field = Date::localNow();
                        }
                    }
                }
            }
        }

        // The price categories and sections of a parent ticket, for the table on their tab
        if (is_object($data) && !isset($data->categories) && (int) ($data->parent ?? 0) === 0) {
            $data->categories = TicketCategories::formRows((int) ($data->ticketid ?? 0));
        }

        $this->preprocessData('com_ticketstation.ticket', $data);

        return $data;
    }

    function getItem($pk = null)
    {

        $app  			= Factory::getApplication();
        $input      	= $app->getInput()->get('cid', array(0), 'array');
        $this->ticketid	= (int)$input[0];

        return parent::getItem($this->ticketid);

    }

    function store($data)
    {

        $app = Factory::getApplication();
        $jinput = $app->getInput();
        $table = $this->getTable();

        // The Capacity before this save, to see whether it was raised.
        $oldCapacity = null;

        if (!empty($data['ticketid'])) {
            $query = $this->_db->getQuery(true)
                ->select($this->_db->quoteName('starting_total_tickets'))
                ->from($this->_db->quoteName('#__ticketstation_tickets'))
                ->where($this->_db->quoteName('ticketid') . ' = ' . (int) $data['ticketid']);
            $this->_db->setQuery($query);
            $oldCapacity = $this->_db->loadResult();
        }

        // Bind the data.
        if (!$table->bind($data)) {
            $app->enqueueMessage(Text::_('COM_TICKETSTATION_ERROR_BIND_FAILED'), 'error');
            //$this->setError($table->getError());
            return false;
        }

        // Check the data.
        if (!$table->check()) {
            $app->enqueueMessage(Text::_('COM_TICKETSTATION_ERROR_CHECK_FAILED'), 'error');
            //$this->setError($table->getError());
            return false;
        }

        // Store the data.
        if (!$table->store()) {
            $app->enqueueMessage(Text::_('COM_TICKETSTATION_ERROR_STORE_FAILED') . ' ' . $table->getError(), 'error');
            //$app->enqueueMessage('<pre>' . print_r($data, 1) . '</pre>', 'error');
            //$this->setError($table->getError());
            return false;
        }

        if ($data['ticketid'] != 0) {
            $this->ticketid = $data['ticketid'];
        } else {
            $this->ticketid = $this->_db->insertid();
        }

        // The table on the tab Price categories and sections of a parent ticket
        if (!empty($data['categories_present']) && (int) ($data['parent'] ?? 0) === 0) {
            $switchedOff = TicketCategories::save((int) $this->ticketid, (array) ($data['categories'] ?? []));

            if ($switchedOff) {
                $app->enqueueMessage(Text::sprintf('COM_TICKETSTATION_CATEGORIES_SWITCHED_OFF', implode(', ', $switchedOff)), 'warning');
            }

            // All categories switched off: nothing to sell, and never the ticket itself
            if (TicketCategories::allOff([(int) $this->ticketid])) {
                $db = Factory::getContainer()->get('DatabaseDriver');

                $db->setQuery($db->getQuery(true)
                    ->update($db->quoteName('#__ticketstation_tickets'))
                    ->set($db->quoteName('published') . ' = 0')
                    ->where($db->quoteName('ticketid') . ' = ' . (int) $this->ticketid)
                    ->where($db->quoteName('published') . ' = 1'))
                    ->execute();

                if ($db->getAffectedRows() > 0) {
                    $app->enqueueMessage(Text::_('COM_TICKETSTATION_CATEGORIES_ALL_OFF'), 'warning');
                }
            }
        }

        // A parent passes its sale state on to its categories, a category takes it from its parent
        TicketCategories::mirror((int) $this->ticketid);

        // Saved since the update aligned it (or its categories) with the parent: the notice has been seen
        TicketCategories::forgetAligned((int) $this->ticketid);

        foreach (array_column(TicketCategories::formRows((int) $this->ticketid), 'ticketid') as $categoryId) {
            TicketCategories::forgetAligned((int) $categoryId);
        }

        // A raised Capacity goes to the waiting list first, like the tickets of a removed order.
        if ($oldCapacity !== null && isset($data['starting_total_tickets'])
            && (int) $data['starting_total_tickets'] > (int) $oldCapacity) {
            $promoted = (new WaitingList)->promote([(int) $this->ticketid]);

            if ($promoted > 0) {
                $app->enqueueMessage(Text::plural('COM_TICKETSTATION_WAITINGLIST_N_PROMOTED', $promoted));
            }
        }

        // Store files on server
        $files = $jinput->files->get('jform');

        // Ticket Template (layout)
        $ticket_design  = $files['designfile'];
        $path 		    = JPATH_ADMINISTRATOR . '/components/com_ticketstation/assets/etickets/';
        $uploaded 	    = false;

        if ($ticket_design['name']) {

            $ticket_design['name'] = File::makeSafe($ticket_design['name']);
            ## The link to the previous saved data.
            $link = 'index.php?option=com_ticketstation&controller=tickets&task=edit&cid='.$this->ticketid;

            // Check if submitted filetype is supported
            $allowed = array('image/jpeg','image/JPG','image/jpg','application/pdf');
                if (!in_array($ticket_design['type'], $allowed)) {
                $app->enqueueMessage($ticket_design['name'].' '.Text::_( 'COM_TICKETSTATION_ONLY_JPG_PDF_ALLOWED'), 'error');
                $app->redirect($link);
            }

            $ticket = 'eTicket-'.$this->ticketid;

            $image_ext = array('image/jpeg','image/JPG','image/jpg');

            if (in_array($ticket_design['type'], $image_ext)) {
                // The submitted file is an image

                chmod ($ticket_design['tmp_name'], 0755);

                // Moving the file to the destination folder
                if (!File::upload($ticket_design['tmp_name'], $path . $ticket . '.jpg')) {
                    $app->enqueueMessage($ticket_design['name'].' '.Text::_( 'COM_TICKETSTATION_COULD_NOT_MOVE_FILE'), 'error');
                    $app->redirect($link);
                }

                // Scale a heavy picture down to what the ticket needs: every ticket in an order carries it
                $shrunk = TicketDesign::shrinkJpg($path . $ticket . '.jpg', TicketDesign::pageSize($data));

                if ($shrunk) {
                    $app->enqueueMessage(Text::sprintf(
                        'COM_TICKETSTATION_DESIGN_SHRUNK',
                        $shrunk['width'],
                        $shrunk['height'],
                        round($shrunk['to'] / 1024),
                        round($shrunk['from'] / 1024)
                    ), 'notice');
                }

                // Delete PDF design, if present
                $file = 'eTicket-' . $this->ticketid . '.pdf';

                if (file_exists($path . $file)) {
                    File::delete( $path . $file );
                }

                $uploaded = true;

            } else {
                // The submitted file is a PDF

                chmod ($ticket_design['tmp_name'], 0755);

                // Moving the file to the destination folder
                if (!File::upload($ticket_design['tmp_name'], $path . $ticket . '.pdf'))
                {
                    $app->enqueueMessage($ticket_design['name'].' '.Text::_( 'COM_TICKETSTATION_COULD_NOT_MOVE_FILE'), 'error');
                    $app->redirect($link);
                }

                // Delete JPG design, if present
                $file = 'eTicket-' . $this->ticketid . '.jpg';

                if (file_exists($path . $file))
                {
                    File::delete( $path . $file );
                }

                $uploaded = true;
            }
        }

        // Ticket Background Image (for view=Upcoming frontend)
        $ticket_bg  = $files['backgroundupcomingfile'];
        $path 		= JPATH_ADMINISTRATOR . '/components/com_ticketstation/assets/images/ticketbackgrounds/';

        if ($ticket_bg['name']) {

            $ticket_bg['name'] = File::makeSafe($ticket_bg['name']);
            ## The link to the previous saved data.
            $link = 'index.php?option=com_ticketstation&controller=tickets&task=edit&cid='.$this->ticketid;

            // Check if submitted filetype is supported
            $allowed = array('image/jpeg','image/JPG','image/jpg');
            if (!in_array($ticket_bg['type'], $allowed)) {
                $app->enqueueMessage($ticket_bg['name'].' '.Text::_( 'COM_TICKETSTATION_ONLY_JPG_ALLOWED'), 'error');
                $app->redirect($link);
            }

            $ticket = 'ticket'.$this->ticketid;


            chmod ($ticket_bg['tmp_name'], 0755);

            // Moving the file to the destination folder
            if (!File::upload($ticket_bg['tmp_name'], $path . $ticket . '.jpg')) {
                $app->enqueueMessage($ticket_bg['name'].' '.Text::_( 'COM_TICKETSTATION_COULD_NOT_MOVE_FILE'), 'error');
                $app->redirect($link);
            }

        }


        ## Copy ticket if file is exists:
        if( $data['copy_ticket'] == 1 && $data['jquerselect'] > 0 && $uploaded == false  )
        {

            if (file_exists($path.'eTicket-'.$data['jquerselect'].'.pdf'))
            {
                File::copy($path.'eTicket-'.$data['jquerselect'].'.pdf', $path.'eTicket-'.$this->ticketid.'.pdf');
            }
            else if(file_exists($path.'eTicket-'.$data['jquerselect'].'.jpg'))
            {
                File::copy($path.'eTicket-'.$data['jquerselect'].'.jpg', $path.'eTicket-'.$this->ticketid.'.jpg');
            }
            else
            {
                return true;
            }
        }

        return true;
    }

    function getTicketID()
    {
        return $this->ticketid;
    }

    function copyTicket($id)
    {
        if (empty($id))
        {
            return false;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__ticketstation_tickets'))
            ->where($db->quoteName('ticketid') . ' = ' . (int) $id);

        $db->setQuery($query);

        $data = $db->loadAssoc();

        unset($data['ticketid']);

        $data['ticketname'] 	= $data['ticketname'] . ' ' . Text::_('COM_TICKETSTATION_COPIED');

        $saved = parent::save($data);

        // A copied category joins its parent's sale state
        if ($saved && (int) $data['parent'] > 0)
        {
            TicketCategories::mirror((int) $data['parent']);
        }

        return $saved;

    }

    function getTicketLayout($id)
    {
        if (empty($id))
        {
            return false;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__ticketstation_tickets'))
            ->where($db->quoteName('ticketid') . ' = ' . (int) $id);

        $db->setQuery($query);

        return $db->loadObject();
    }

}