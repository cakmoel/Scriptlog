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
use Scriptlog\Service\TranslationService;

final class TranslationsApiController extends ApiController
{
    private $translationService;
    private $languageService;
    private $hateoas;

    public function __construct()
    {
        $this->requiresAuth = false;

        parent::__construct();
        $this->translationService = new TranslationService();
        $this->languageService = new LanguageService();
        $this->hateoas = new ApiHateoas();
    }

    public function index($params = []): void
    {
        $langCode = isset($params['code']) ? $params['code'] : 'en';

        $pagination = $this->getPagination($_GET);

        try {
            $translations = $this->translationService->getTranslations($langCode);

            $total = count($translations);
            $offset = $pagination['offset'];
            $perPage = $pagination['per_page'];
            $page = $pagination['page'];

            $paginated = array_slice($translations, $offset, $perPage);

            $links = $this->hateoas->paginationLinks('translations/' . $langCode, $page, $perPage, $total);

            ApiResponse::paginated($paginated, $page, $perPage, $total, $links);
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to fetch translations', 'FETCH_ERROR', $e, __METHOD__);
        }
    }

    public function show($params = []): void
    {
        $langCode = isset($params['code']) ? $params['code'] : 'en';
        $key = isset($params['key']) ? $params['key'] : '';

        if (empty($key)) {
            ApiResponse::badRequest('Translation key is required');
            return;
        }

        try {
            $translations = $this->translationService->getTranslations($langCode);

            foreach ($translations as $t) {
                if ($t['translation_key'] === $key) {
                    ApiResponse::success($t, 200, null, $this->hateoas->rootLinks());
                    return;
                }
            }

            ApiResponse::notFound('Translation not found');
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to fetch translations', 'FETCH_ERROR', $e, __METHOD__);
        }
    }

    /**
     * @param array<string,mixed> $params
     * @psalm-suppress UnusedParam
     */
    public function store(array $params = array()): void
    {
        $this->requiresAuth = true;

        if (!$this->hasPermission(['administrator'])) {
            ApiResponse::forbidden('Permission denied');
            return;
        }

        $validationErrors = $this->validateRequired($this->requestData, ['lang_code', 'translation_key', 'translation_value']);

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

            $id = $this->translationService->createTranslation([
                'lang_code' => $this->requestData['lang_code'],
                'translation_key' => $this->requestData['translation_key'],
                'translation_value' => $this->requestData['translation_value'],
                'translation_context' => $this->requestData['translation_context'] ?? null,
                'is_html' => !empty($this->requestData['is_html']) ? 1 : 0,
            ]);

            // Persist the create outcome so safe retries can replay it.
            if ($idempotencyKey !== null) {
                $createFingerprint = ApiIdempotencyDao::computeFingerprint($this->method, $this->requestData);
                $idempotencyDao = $this->getIdempotencyDao();
                $idempotencyRecordId = $idempotencyDao->createIdempotencyRecord($this->getIdempotencyUserId(), $idempotencyKey, $createFingerprint);
                $idempotencyDao->updateIdempotencyOutcome($idempotencyRecordId, ApiResponse::HTTP_CREATED, json_encode(['id' => $id]), $id);
            }

            ApiResponse::created(['id' => $id], 'Translation created successfully', $this->hateoas->rootLinks());
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to create translation', 'CREATE_ERROR', $e, __METHOD__);
        }
    }

    public function update($params = []): void
    {
        $this->requiresAuth = true;

        if (!$this->hasPermission(['administrator'])) {
            ApiResponse::forbidden('Permission denied');
            return;
        }

        $id = isset($params['id']) ? (int)$params['id'] : 0;

        if ($id <= 0) {
            ApiResponse::badRequest('Translation ID is required');
            return;
        }

        $validationErrors = $this->validateRequired($this->requestData, ['translation_value']);

        if ($validationErrors) {
            ApiResponse::unprocessableEntity('Validation failed', $validationErrors);
            return;
        }

        try {
            $this->translationService->updateTranslation($id, [
                'translation_value' => $this->requestData['translation_value'],
                'translation_context' => $this->requestData['translation_context'] ?? null,
                'is_html' => !empty($this->requestData['is_html']) ? 1 : 0,
            ]);

            ApiResponse::success(['id' => $id], 200, 'Translation updated successfully', $this->hateoas->rootLinks());
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to update translation', 'UPDATE_ERROR', $e, __METHOD__);
        }
    }

    public function destroy($params = []): void
    {
        $this->requiresAuth = true;

        if (!$this->hasPermission(['administrator'])) {
            ApiResponse::forbidden('Permission denied');
            return;
        }

        $id = isset($params['id']) ? (int)$params['id'] : 0;

        if ($id <= 0) {
            ApiResponse::badRequest('Translation ID is required');
            return;
        }

        try {
            $this->translationService->deleteTranslation($id);
            ApiResponse::success(null, 200, 'Translation deleted successfully', $this->hateoas->rootLinks());
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to delete translation', 'DELETE_ERROR', $e, __METHOD__);
        }
    }

    public function export($params = []): void
    {
        $langCode = isset($params['code']) ? $params['code'] : 'en';

        try {
            $translations = $this->translationService->exportToArray($langCode);
            ApiResponse::success($translations, 200, null, $this->hateoas->rootLinks());
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to export translations', 'EXPORT_ERROR', $e, __METHOD__);
        }
    }

    public function import($params = []): void
    {
        $this->requiresAuth = true;

        if (!$this->hasPermission(['administrator'])) {
            ApiResponse::forbidden('Permission denied');
            return;
        }

        $langCode = isset($params['code']) ? $params['code'] : '';

        if (empty($langCode)) {
            ApiResponse::badRequest('Language code is required');
            return;
        }

        $data = json_decode(file_get_contents('php://input'), true);

        if (!is_array($data)) {
            ApiResponse::badRequest('Invalid JSON data');
            return;
        }

        try {
            $count = $this->translationService->importFromArray($langCode, $data);
            ApiResponse::created(['count' => $count], "Imported {$count} translations successfully", $this->hateoas->rootLinks());
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to import translations', 'IMPORT_ERROR', $e, __METHOD__);
        }
    }

    public function cache($params = []): void
    {
        $this->requiresAuth = true;

        if (!$this->hasPermission(['administrator'])) {
            ApiResponse::forbidden('Permission denied');
            return;
        }

        $langCode = isset($params['code']) ? $params['code'] : 'en';

        try {
            $this->translationService->regenerateCache($langCode);
            ApiResponse::success(null, 200, 'Cache regenerated successfully', $this->hateoas->rootLinks());
        } catch (\Throwable $e) {
            ApiResponse::serverError('Failed to regenerate translation cache', 'CACHE_ERROR', $e, __METHOD__);
        }
    }
}
