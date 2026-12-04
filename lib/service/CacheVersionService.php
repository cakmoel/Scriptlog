<?php

declare(strict_types=1);

namespace Scriptlog\Service;

defined('SCRIPTLOG') || die("Direct access not permitted");

use Scriptlog\Dao\ConfigurationDao;

/**
 * Database-backed cache generation service.
 *
 * Increments the `cache_generation` setting in tbl_settings. The setting is
 * read once per request by app_settings(), which the page-cache key already
 * uses, so bumping it invalidates all cached HTML without a filesystem purge
 * or an extra query on cache hits.
 *
 * @category Service
 * @author   M.Noermoehammad
 * @license  MIT
 */
class CacheVersionService implements CacheVersionInterface
{
    /**
     * Configuration DAO used to increment the setting.
     *
     * @var ConfigurationDao
     */
    private ?ConfigurationDao $dao;

    /**
     * Constructor.
     *
     * @param ConfigurationDao|null $dao Injected DAO; defaults to a new instance
     */
    public function __construct(?ConfigurationDao $dao = null)
    {
        $this->dao = $dao ?? new ConfigurationDao();
    }

    /**
     * {@inheritDoc}
     *
     * @see CacheVersionInterface::bumpWithin()
     */
    public function bumpWithin(callable $work)
    {
        try {
            return $this->dao->runInTransaction(function () use ($work) {
                if (!$this->dao->bumpCacheGeneration()) {
                    throw new \RuntimeException('cache generation bump failed');
                }

                $result = $work();

                if ($result === false) {
                    throw new \RuntimeException('dependent write failed');
                }

                return $result;
            });
        } catch (\Throwable $e) {
            error_log('[scriptlog][cache-generation] transactional bump failed: ' . $e->getMessage());

            return false;
        }
    }
}
