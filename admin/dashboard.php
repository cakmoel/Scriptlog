<?php

defined('SCRIPTLOG') || die("Direct access not permitted");

$action = isset($_GET['action']) ? htmlentities(strip_tags($_GET['action']), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401) : "";
$displayWall = class_exists('Wall') ? new Wall() : "";

try {
    switch ($action) {
        case ActionConst::DETAILITEM:
            break;

        default:
            if (false === $app->authenticator->userAccessControl(ActionConst::DASHBOARD)) {
                direct_page('index.php?load=403&forbidden=' . forbidden_id(), 403);
            } else {
                $checklistItems = array();
                if (class_exists('DashboardChecklistService')) {
                    $postDao = class_exists('PostDao') ? new PostDao() : null;
                    $topicDao = class_exists('TopicDao') ? new TopicDao() : null;
                    $configDao = class_exists('ConfigurationDao') ? new ConfigurationDao() : null;
                    $configService = (class_exists('ConfigurationService') && null !== $configDao)
                        ? new ConfigurationService($configDao, $app->validator, $app->sanitizer)
                        : null;
                    $policyDao = class_exists('PrivacyPolicyDao') ? new PrivacyPolicyDao() : null;

                    if (null !== $postDao && null !== $topicDao && null !== $configService && null !== $policyDao) {
                        $checklistService = new DashboardChecklistService($postDao, $topicDao, $configService, $policyDao);

                        if (isset($_GET['dismiss'])) {
                            $dismissKey = (string) $_GET['dismiss'];
                            if ($checklistService->isItemKey($dismissKey)) {
                                $cookieName = DashboardChecklistService::DISMISSED_COOKIE_PREFIX . $dismissKey;
                                if (!isset($_COOKIE[$cookieName])) {
                                    setcookie($cookieName, '1', time() + 31536000, '/');
                                }
                            }
                        }

                        $checklistItems = $checklistService->getVisibleChecklistItems($_COOKIE);
                    }
                }
                $displayWall->setChecklistItems($checklistItems);
                $displayWall->listItems($app->authenticator, $user_login);
            }
    }
} catch (\Throwable $th) {
    if (class_exists('LogError')) {
        LogError::setStatusCode(http_response_code());
        LogError::exceptionHandler($th);
    }
} catch (AppException $e) {
    LogError::setStatusCode(http_response_code());
    LogError::exceptionHandler($e);
}
