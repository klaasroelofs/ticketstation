<?php
/**
 * @package     Ticketstation
 * @subpackage  com_ticketstation
 *
 * @copyright   Copyright (C) 2026 Klaas Roelofs. All rights reserved.
 * @license     GNU General Public License version 3; see LICENSE
 */

namespace Ticketstation\Component\Ticketstation\Site\Service;

// no direct access
defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Categories\CategoryFactoryInterface;
use Joomla\CMS\Component\Router\RouterView;
use Joomla\CMS\Component\Router\RouterViewConfiguration;
use Joomla\CMS\Component\Router\Rules\MenuRules;
use Ticketstation\Component\Ticketstation\Site\Service\TicketstationNomenuRules as NomenuRules;
use Joomla\CMS\Component\Router\Rules\StandardRules;
use Joomla\CMS\Menu\AbstractMenu;
use Joomla\Database\DatabaseInterface;

/**
 * Routing class of com_ticketstation
 *
 * @since  3.3
 */
class Router extends RouterView
{
    /**
     * The category factory
     *
     * @var CategoryFactoryInterface
     *
     * @since  4.0.0
     */
    private $categoryFactory;

    /**
     * The db
     *
     * @var DatabaseInterface
     *
     * @since  4.0.0
     */
    private $db;

    /**
     * Ticketstation Component router constructor
     *
     * @param   SiteApplication           $app              The application object
     * @param   AbstractMenu              $menu             The menu object to work with
     * @param   CategoryFactoryInterface  $categoryFactory  The category object
     * @param   DatabaseInterface         $db               The database object
     */
    public function __construct(SiteApplication $app, AbstractMenu $menu,
                                CategoryFactoryInterface $categoryFactory, DatabaseInterface $db)
    {
        $this->categoryFactory = $categoryFactory;
        $this->db              = $db;

        $upcoming = new RouterViewConfiguration('upcoming');
        $this->registerView($upcoming);

        $event = new RouterViewConfiguration('event');
        $this->registerView($event);

        $seatedevent = new RouterViewConfiguration('seatedevent');
        $this->registerView($seatedevent);

        $cart = new RouterViewConfiguration('cart');
        $this->registerView($cart);

        $checkout = new RouterViewConfiguration('checkout');
        $this->registerView($checkout);

        $payment = new RouterViewConfiguration('payment');
        $this->registerView($payment);

        $paymentresult = new RouterViewConfiguration('paymentresult');
        $this->registerView($paymentresult);

        $ticketscanning = new RouterViewConfiguration('ticketscanning');
        $this->registerView($ticketscanning);

        // The scan overview of a ticket hangs below the scanning start page, so it is routed
        // through that page's menu item (and keeps it active) when one exists.
        $scanchart = new RouterViewConfiguration('scanchart');
        $scanchart->setKey('id')->setParent($ticketscanning);
        $this->registerView($scanchart);

        $ticketscanner = new RouterViewConfiguration('ticketscanner');
        $this->registerView($ticketscanner);

        $ticket = new RouterViewConfiguration('ticket');
        $this->registerView($ticket);

        $losttickets = new RouterViewConfiguration('losttickets');
        $this->registerView($losttickets);

        $portal = new RouterViewConfiguration('portal');
        $this->registerView($portal);

        parent::__construct($app, $menu);

        $this->attachRule(new MenuRules($this));
        $this->attachRule(new StandardRules($this));
        $this->attachRule(new NomenuRules($this));
    }

    /**
     * Segment of a scan overview: "scanchart-<ticket id>", the same form the menu-less URLs use.
     *
     * @param   string  $id     The ticket id
     * @param   array   $query  The request being built
     *
     * @return  array  The segment, keyed by id
     */
    public function getScanchartSegment($id, $query)
    {
        return [(int) $id => 'scanchart-' . (int) $id];
    }

    /**
     * Ticket id of a scan overview segment.
     *
     * @param   string  $segment  The URL segment
     * @param   array   $query    The vars parsed so far
     *
     * @return  integer|false  The ticket id, or false when the segment is not a scan overview
     */
    public function getScanchartId($segment, $query)
    {
        return preg_match('/^scanchart-(\d+)$/', $segment, $match) ? (int) $match[1] : false;
    }
}