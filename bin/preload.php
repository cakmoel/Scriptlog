<?php

/**
 * OPcache preload entry point.
 *
 * Binds the utility functions, classes and class_alias shims once at server
 * startup so requests do not include lib/utility/*.php individually. OPcache
 * executes this file in the server SAPI context (not CLI), so it must not
 * contain a php_sapi_name() guard. Constants defined here or in preloaded
 * files do not persist into requests; lib/common.php defines SCRIPTLOG per
 * request as before.
 *
 * Required include order:
 * 1. lib/vendor/autoload.php so cookie-consent.php can resolve ConsentDao and
 *    ConsentService through Composer while the loader runs.
 * 2. lib/utility-loader.php, which executes the generated require loop once.
 *
 * @category Preload
 * @package  Scriptlog
 * @author   M.Noermoehammad
 * @license  MIT
 * @version  1.0.0
 * @since    1.16.1
 */

define('SCRIPTLOG', true); // satisfies utility file guards during preload only

require __DIR__ . '/../lib/vendor/autoload.php';

require __DIR__ . '/../lib/utility-loader.php';
