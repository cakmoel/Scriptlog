<?php

namespace Scriptlog\Controller\Api;

// Psalm folds this guard to true because lib/common.php declares SCRIPTLOG;
// it still protects direct HTTP access, where the bootstrap never ran.
/** @psalm-suppress ParadoxicalCondition */
defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * GDPR API Controller
 *
 * Handles GDPR-related API endpoints including consent management
 *
 * @category  Controller Class
 * @author    M.Noermoehammad
 * @license   MIT
 * @version   1.0
 * @since     Since Release 1.0
 *
 */

use Scriptlog\Controller\ApiController;
use Scriptlog\Core\ApiHateoas;
use Scriptlog\Core\ApiResponse;
use Scriptlog\Dao\ApiIdempotencyDao;
use Scriptlog\Dao\ConsentDao;
use Scriptlog\Service\ConsentService;

final class GdprApiController extends ApiController
{
    /**
     * ConsentDao instance
     * @var object
     */
    private $consentDao;

    /**
     * ConsentService instance
     * @var object
     */
    private $consentService;

    /**
     * @var ApiHateoas
     */
    private $hateoas;

    /**
     * Constructor
     */
    public function __construct()
    {
        // GDPR endpoints don't require authentication
        $this->requiresAuth = false;

        parent::__construct();

        $this->hateoas = new ApiHateoas();

        // Initialize consent DAO and service
        if (class_exists('ConsentDao')) {
            $this->consentDao = new ConsentDao();
            $this->consentService = new ConsentService($this->consentDao);
        }
    }

    /**
     * Process cookie consent
     *
     * POST /api/v1/gdpr/consent
     *
     * @param array $_params
     */
    public function consent($_params = [])
    {
        if ($this->method !== 'POST') {
            ApiResponse::error('Method not allowed', 405, 'METHOD_NOT_ALLOWED');
            return;
        }

        // Validate request data
        if (empty($this->requestData)) {
            // Try to get from raw input
            $input = file_get_contents('php://input');
            $this->requestData = json_decode($input, true);
        }

        if (!isset($this->requestData['status']) || !in_array($this->requestData['status'], ['accepted', 'rejected'])) {
            ApiResponse::error('Invalid consent status. Must be "accepted" or "rejected"', 400, 'INVALID_STATUS');
            return;
        }

        $status = $this->requestData['status'];
        $ipAddress = $this->getClientIp();
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? null;

        // Idempotency-Key: replay the original write outcome on safe retries,
        // or reject the retry when the payload differs from the stored one.
        $idempotencyKey = $this->getIdempotencyKey();

        if ($idempotencyKey !== null) {
            $createFingerprint = ApiIdempotencyDao::computeFingerprint($this->method, $this->requestData);
            $storedCreateRecord = $this->findIdempotencyRecord($idempotencyKey);
            $action = $this->evaluateIdempotency($storedCreateRecord, $createFingerprint);

            if ($action === 'replay') {
                $this->replayIdempotentCreate($storedCreateRecord);
                return;
            }

            if ($action === 'conflict') {
                ApiResponse::conflict('Idempotency-Key was already used with a different request payload');
                return;
            }
        }

        try {
            if ($this->consentService) {
                $this->consentService->recordConsent('cookie', $status, $ipAddress, $userAgent);
            }

            $links = $this->hateoas->rootLinks();

            $responsePayload = [
                'status' => $status,
                'message' => 'Consent recorded successfully',
                'timestamp' => date('Y-m-d H:i:s')
            ];

            // Persist the write outcome so safe retries can replay it.
            if ($idempotencyKey !== null) {
                $createFingerprint = ApiIdempotencyDao::computeFingerprint($this->method, $this->requestData);
                $idempotencyDao = $this->getIdempotencyDao();
                $idempotencyRecordId = $idempotencyDao->createIdempotencyRecord($this->getIdempotencyUserId(), $idempotencyKey, $createFingerprint);
                $idempotencyDao->updateIdempotencyOutcome($idempotencyRecordId, ApiResponse::HTTP_OK, json_encode($responsePayload), null);
            }

            ApiResponse::success(
                $responsePayload,
                200,
                'Consent recorded',
                $links
            );
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to record consent', 'CONSENT_FAILED', $e, __METHOD__);
        }
    }

    /**
     * Get consent status
     *
     * GET /api/v1/gdpr/consent
     *
     * @param array $_params
     */
    public function getConsentStatus($_params = [])
    {
        if ($this->method !== 'GET') {
            ApiResponse::error('Method not allowed', 405, 'METHOD_NOT_ALLOWED');
            return;
        }

        try {
            $consentType = isset($this->queryParams['type']) ? $this->queryParams['type'] : 'cookie';
            $hasConsented = false;

            if ($this->consentService) {
                $hasConsented = $this->consentService->hasConsented($consentType, $this->getClientIp());
            }

            $links = $this->hateoas->rootLinks();

            ApiResponse::success([
                'consent_given' => $hasConsented,
                'consent_type' => $consentType
            ], 200, null, $links);
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to get consent status', 'CONSENT_STATUS_FAILED', $e, __METHOD__);
        }
    }

    /**
     * Get client IP address
     *
     * Delegates to the shared get_ip_address() helper so proxy headers are
     * only trusted when the request actually came through Cloudflare.
     *
     * @return string
     */
    private function getClientIp()
    {
        if (function_exists('get_ip_address')) {
            return get_ip_address();
        }

        return '0.0.0.0';
    }
}
