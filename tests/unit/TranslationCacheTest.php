<?php
/**
 * TranslationCacheTest
 *
 * S2: translation loading must use its cache. Frontend requests build a
 * single TranslationLoader (I18nManager single-instance guard), and every
 * TranslationService write path invalidates the file cache (write-through),
 * so warm requests never run loadFromDatabase().
 */

use PHPUnit\Framework\TestCase;

class TranslationCacheTest extends TestCase
{
    /** @var string */
    private $translationsCacheDir;

    /** @var array<string, string> Snapshot of tracked cache files. */
    private $cacheSnapshot = array();

    protected function setUp(): void
    {
        // Initializing I18nManager rewrites the file cache as a side effect;
        // snapshot tracked JSON and parse-once PHP cache files so the suite
        // never dirties or removes them.
        $this->translationsCacheDir = APP_ROOT . 'public' . DIRECTORY_SEPARATOR
            . 'files' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR
            . 'translations' . DIRECTORY_SEPARATOR;

        foreach (array_merge(
            glob($this->translationsCacheDir . '*.json') ?: array(),
            glob($this->translationsCacheDir . '*.cache.php') ?: array()
        ) as $file) {
            $this->cacheSnapshot[$file] = file_get_contents($file);
        }

        I18nManager::resetInstance();
    }

    protected function tearDown(): void
    {
        foreach (array_merge(
            glob($this->translationsCacheDir . '*.json') ?: array(),
            glob($this->translationsCacheDir . '*.cache.php') ?: array()
        ) as $file) {
            if (!isset($this->cacheSnapshot[$file])) {
                @unlink($file);
            }
        }
        foreach ($this->cacheSnapshot as $file => $contents) {
            file_put_contents($file, $contents);
        }

        I18nManager::resetInstance();
    }

    public function testFrontendBuildsSingleLoaderSetup()
    {
        $i18n = I18nManager::getInstance();

        $first = $i18n->getLoader();
        $second = $i18n->getLoader();

        $this->assertInstanceOf(TranslationLoader::class, $first);
        $this->assertSame($first, $second, 'One TranslationLoader per request.');
    }

    public function testEveryServiceWritePathInvalidatesCache()
    {
        $source = file_get_contents(
            APP_ROOT . 'lib' . DIRECTORY_SEPARATOR . 'service' . DIRECTORY_SEPARATOR . 'TranslationService.php'
        );

        foreach (array('createTranslation', 'updateTranslation', 'deleteTranslation', 'importFromArray') as $method) {
            $this->assertMatchesRegularExpression(
                '/function ' . $method . '\b[\s\S]*?->invalidate\(/',
                $source,
                $method . '() must invalidate the translation file cache on write.'
            );
        }
    }
}
