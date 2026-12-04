<?php

namespace Scriptlog\Controller\Api;

// Psalm folds this guard to true because lib/common.php declares SCRIPTLOG;
// it still protects direct HTTP access, where the bootstrap never ran.
/** @psalm-suppress ParadoxicalCondition */
defined('SCRIPTLOG') || die("Direct access not permitted");

use Scriptlog\Controller\ApiController;
use Scriptlog\Core\ApiHateoas;
use Scriptlog\Core\ApiResponse;
use Scriptlog\Dao\ApiIdempotencyDao;
use Scriptlog\Service\LanguageService;

final class LanguagesApiController extends ApiController
{
    private $languageService;

    private $hateoas;

    public function __construct()
    {
        $this->requiresAuth = false;

        parent::__construct();
        $this->languageService = new LanguageService();
        $this->hateoas = new ApiHateoas();
    }

    public function index($_params = []): void
    {
        try {
            $languages = $this->languageService->getActiveLanguages();
            $pagination = $this->getPagination($_GET);

            $total = count($languages);
            $offset = $pagination['offset'];
            $perPage = $pagination['per_page'];
            $page = $pagination['page'];

            $paginated = array_slice($languages, $offset, $perPage);

            $links = $this->hateoas->paginationLinks('languages', $page, $perPage, $total);

            ApiResponse::paginated($paginated, $page, $perPage, $total, $links);
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to fetch languages', 'FETCH_ERROR', $e, __METHOD__);
        }
    }

    public function show($params = []): void
    {
        $code = isset($params['code']) ? $params['code'] : '';

        if (empty($code)) {
            ApiResponse::badRequest('Language code is required');
            return;
        }

        try {
            $language = $this->languageService->getLanguageByCode($code);

            if (!$language) {
                ApiResponse::notFound('Language not found');
                return;
            }

            ApiResponse::success($language, 200, null, $this->hateoas->rootLinks());
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to fetch languages', 'FETCH_ERROR', $e, __METHOD__);
        }
    }

    public function default($_params = []): void
    {
        try {
            $language = $this->languageService->getDefaultLanguage();

            if (!$language) {
                ApiResponse::notFound('Default language not found');
                return;
            }

            ApiResponse::success($language, 200, null, $this->hateoas->rootLinks());
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to fetch languages', 'FETCH_ERROR', $e, __METHOD__);
        }
    }

    public function store($_params = []): void
    {
        $this->requiresAuth = true;

        if (!$this->hasPermission(['administrator'])) {
            ApiResponse::forbidden('Permission denied');
            return;
        }

        $validationErrors = $this->validateRequired($this->requestData, ['lang_code', 'lang_name', 'lang_native']);

        if ($validationErrors) {
            ApiResponse::unprocessableEntity('Validation failed', $validationErrors);
            return;
        }

        try {
            // Idempotency-Key: replay the original create outcome on safe retries,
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

            $id = $this->languageService->createLanguage([
                'lang_code' => $this->requestData['lang_code'],
                'lang_name' => $this->requestData['lang_name'],
                'lang_native' => $this->requestData['lang_native'],
                'lang_locale' => $this->requestData['lang_locale'] ?? null,
                'lang_direction' => $this->requestData['lang_direction'] ?? 'ltr',
                'lang_sort' => $this->requestData['lang_sort'] ?? 0,
                'lang_is_default' => !empty($this->requestData['lang_is_default']) ? 1 : 0,
            ]);

            // Persist the create outcome so safe retries can replay it.
            if ($idempotencyKey !== null) {
                $createFingerprint = ApiIdempotencyDao::computeFingerprint($this->method, $this->requestData);
                $idempotencyDao = $this->getIdempotencyDao();
                $idempotencyRecordId = $idempotencyDao->createIdempotencyRecord($this->getIdempotencyUserId(), $idempotencyKey, $createFingerprint);
                $idempotencyDao->updateIdempotencyOutcome($idempotencyRecordId, ApiResponse::HTTP_CREATED, json_encode(['id' => $id]), $id);
            }

            ApiResponse::created(['id' => $id], 'Language created successfully', $this->hateoas->rootLinks());
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to create language', 'CREATE_ERROR', $e, __METHOD__);
        }
    }

    public function update($params = []): void
    {
        $this->requiresAuth = true;

        if (!$this->hasPermission(['administrator'])) {
            ApiResponse::forbidden('Permission denied');
            return;
        }

        $code = isset($params['code']) ? $params['code'] : '';

        if (empty($code)) {
            ApiResponse::badRequest('Language code is required');
            return;
        }

        $language = $this->languageService->getLanguageByCode($code);

        if (!$language) {
            ApiResponse::notFound('Language not found');
            return;
        }

        try {
            $this->languageService->updateLanguage($language['ID'], $this->requestData);
            ApiResponse::success(['id' => $language['ID']], 200, 'Language updated successfully', $this->hateoas->rootLinks());
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to update language', 'UPDATE_ERROR', $e, __METHOD__);
        }
    }

    public function destroy($params = []): void
    {
        $this->requiresAuth = true;

        if (!$this->hasPermission(['administrator'])) {
            ApiResponse::forbidden('Permission denied');
            return;
        }

        $code = isset($params['code']) ? $params['code'] : '';

        if (empty($code)) {
            ApiResponse::badRequest('Language code is required');
            return;
        }

        $language = $this->languageService->getLanguageByCode($code);

        if (!$language) {
            ApiResponse::notFound('Language not found');
            return;
        }

        try {
            $this->languageService->deleteLanguage($language['ID']);
            ApiResponse::success(null, 200, 'Language deleted successfully', $this->hateoas->rootLinks());
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to delete language', 'DELETE_ERROR', $e, __METHOD__);
        }
    }

    public function setDefault($params = []): void
    {
        $this->requiresAuth = true;

        if (!$this->hasPermission(['administrator'])) {
            ApiResponse::forbidden('Permission denied');
            return;
        }

        $code = isset($params['code']) ? $params['code'] : '';

        if (empty($code)) {
            ApiResponse::badRequest('Language code is required');
            return;
        }

        $language = $this->languageService->getLanguageByCode($code);

        if (!$language) {
            ApiResponse::notFound('Language not found');
            return;
        }

        try {
            $this->languageService->setDefaultLanguage($language['ID']);
            ApiResponse::success(['id' => $language['ID']], 200, 'Default language set successfully', $this->hateoas->rootLinks());
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to update language', 'UPDATE_ERROR', $e, __METHOD__);
        }
    }
}
