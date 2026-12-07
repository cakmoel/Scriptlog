<?php

defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * csrf_check_token
 *
 * @category function
 * @author M.Noermoehammad
 * @license MIT
 * @version 1.0
 * @param string $key
 * @param array|string $origin
 * @param int|null $timespan
 * @return boolean
 *
 */
function csrf_check_token($key, $origin, $timespan = null)
{
    $check_csrf = class_exists('CSRFGuard') ? CSRFGuard::check($key, $origin, true, $timespan, false) : "";

    return ($check_csrf) ? true : false;
}

/**
 * csrf_generate_token
 *
 * @category function
 * @author M.Noermoehammad
 * @license
 * @version 1.0
 * @param string $key
 * @return string
 *
 */
function csrf_generate_token($key)
{
    return (class_exists('CSRFGuard')) ? CSRFGuard::generate($key) : "";
}

/**
 * admin_action_token
 *
 * Per-session token authorizing destructive admin actions that are
 * dispatched over GET. Generated once per request so every link rendered
 * on a page shares the same value.
 *
 * @category function
 * @return string
 *
 */
function admin_action_token()
{
    static $token = null;

    if ($token === null) {
        $token = csrf_generate_token('adminAction');
    }

    return $token;
}

/**
 * verify_admin_action_token
 *
 * Validates the admin action token carried by a request (csrfToken
 * parameter). Tokens are single-use: a successful check consumes it.
 *
 * @category function
 * @param array $origin Request array carrying the csrfToken parameter
 * @return boolean
 *
 */
function verify_admin_action_token(array $origin)
{
    $token = isset($origin['csrfToken']) ? (string) $origin['csrfToken'] : '';

    if ($token === '') {
        return false;
    }

    return csrf_check_token('adminAction', array('adminAction' => $token), 60 * 10);
}
