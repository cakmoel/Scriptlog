<?php

namespace Scriptlog\Core;

defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * Class Wall extends Dashboard
 *
 * @category Core Class
 * @author   M.Noermoehammad
 * @license  MIT
 * @version  1.0
 * @since    Since Release 1.0
 *
 */

class Wall extends Dashboard
{
    /**
     * Checklist items passed to the home-admin view.
     *
     * @var array|null
     */
    private $checklistItems;

    /**
     * list Items
     *
     * @method listItems()
     *
     */
    public function listItems(Authentication $authenticator, $user_login)
    {

        if (is_non_administrator() === true) {
            $non_admin = isset($_COOKIE['scriptlog_auth']) ? user_info($authenticator, $user_login)['user_fullname'] : Session::getInstance()->scriptlog_session_fullname;

            $this->welcomeUser(safe_html($non_admin));
            return;
        }

        $administrator = isset($_COOKIE['scriptlog_auth']) ? user_info($authenticator, $user_login)['user_login'] : Session::getInstance()->scriptlog_session_login;

        $this->welcomeAdmin(safe_html($administrator));
    }

    /**
     * Detail item
     *
     * @param integer $id
     *
     */
    public function detailItem($id)
    {
    }

    /**
     * Set the checklist items that the home-admin view receives.
     *
     * @param array $checklistItems
     */
    public function setChecklistItems(array $checklistItems)
    {
        $this->checklistItems = $checklistItems;
    }

    /**
     * Welcome Admin
     *
     * @param string $pageTitle
     *
     */
    public function welcomeAdmin($pageTitle)
    {
        $this->setView('home-admin');
        $this->setPageTitle($pageTitle);
        $this->view->set('pageTitle', $this->getPageTitle());
        if ($this->checklistItems !== null) {
            $this->view->set('checklistItems', $this->checklistItems);
        }
        return $this->view->render();
    }

    /**
     * Welcome User
     *
     * @param string $pageTitle
     *
     */
    public function welcomeUser($pageTitle)
    {
        $this->setView('home-user');
        $this->setPageTitle($pageTitle);
        $this->view->set('pageTitle', $this->getPageTitle());
        return $this->view->render();
    }
}
