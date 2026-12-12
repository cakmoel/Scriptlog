<?php

namespace Scriptlog\Core;

defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * A simple Read-Only Data Object to hold application state.
 * 
 * @property-read mixed $db_host
 * @property-read mixed $db_user
 * @property-read mixed $db_pwd
 * @property-read mixed $db_name
 * @property-read mixed $db_port
 * @property-read mixed $db_prefix
 * @property-read mixed $app_email
 * @property-read mixed $app_url
 * @property-read mixed $app_key
 * @property-read mixed $cipher_key
 * @property-read mixed $sessionMaker
 * @property-read mixed $searchPost
 * @property-read mixed $authenticator
 * @property-read mixed $ubench
 * @property-read mixed $sanitizer
 * @property-read mixed $validator
 * @property-read mixed $configDao
 * @property-read mixed $configService
 * @property-read mixed $dispatcher
 * @property-read mixed $i18n
 * @property-read mixed $userDao
 * @property-read mixed $userToken
 * @property-read mixed $themeRenderer
 * @property-read mixed $mediaDao
 * @property-read mixed $downloadService
 * @property-read mixed $downloadController
 * @property-read mixed $frontService
 * @property-read mixed $postDao
 * @property-read mixed $pageDao
 * @property-read mixed $topicDao
 * @property-read mixed $adminActionRegistry
 * @category Core Class
 * @author M.Noermoehammad
 * @license MIT
 * @version 1.0
 * @since Since Release 1.0
 *
 */

class AppContext
{
    private array $container = [];

    public function __construct(array $data)
    {
        $this->container = $data;
    }

    // Magic getter to allow $app->db_host
    public function __get($name)
    {
        return $this->container[$name] ?? null;
    }

    // Ensure we can check if a property exists with isset($app->userDao)
    public function __isset($name)
    {
        return isset($this->container[$name]);
    }
}
