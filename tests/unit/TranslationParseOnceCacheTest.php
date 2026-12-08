<?php
/**
 * TranslationParseOnceCacheTest
 *
 * F12: TranslationLoader should parse translation cache once per file version
 * by maintaining a PHP array cache alongside the JSON cache, keyed on the JSON
 * cache file mtime (same parse-once trick as dotenv-cache.php).
 *
 * @category Unit
 * @package  Tests
 * @license  MIT
 */

use PHPUnit\Framework\TestCase;

/**
 * Class TranslationParseOnceCacheTest
 *
 * @category Unit
 * @package  Tests
 */
class TranslationParseOnceCacheTest extends TestCase
{
    /**
     * Translation cache directory.
     *
     * @var string
     */
    private $cacheDir;

    /**
     * Locale key used for isolated test files.
     *
     * @var string
     */
    private $locale = 'zzparse';

    /**
     * JSON cache file path.
     *
     * @var string
     */
    private $jsonPath;

    /**
     * PHP parse-once cache file path.
     *
     * @var string
     */
    private $phpPath;

    /**
     * Set up isolated cache file paths.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->cacheDir = APP_ROOT . 'public' . DIRECTORY_SEPARATOR . 'files'
            . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'translations' . DIRECTORY_SEPARATOR;
        $this->jsonPath = $this->cacheDir . $this->locale . '.json';
        $this->phpPath = $this->cacheDir . $this->locale . '.cache.php';

        $this->cleanup();
    }

    /**
     * Clean up test artifacts.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $this->cleanup();
        parent::tearDown();
    }

    /**
     * Remove test cache files.
     *
     * @return void
     */
    private function cleanup(): void
    {
        foreach (array($this->jsonPath, $this->phpPath) as $path) {
            if (file_exists($path)) {
                @unlink($path);
            }
        }
        clearstatcache();
    }

    /**
     * Invoke a private/protected method for testing.
     *
     * @param object $object     Target object
     * @param string $methodName Method name
     * @param array  $args       Arguments
     * @return mixed
     */
    private function invokeMethod($object, string $methodName, array $args = array())
    {
        $method = new ReflectionMethod(get_class($object), $methodName);
        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true);
        }

        return $method->invokeArgs($object, $args);
    }

    /**
     * Ensure reading a JSON cache writes a PHP parse-once cache.
     *
     * @return void
     */
    public function testLoadFromCacheWritesPhpParseOnceCache(): void
    {
        $translations = array('greeting' => 'Hello', 'farewell' => 'Bye');
        file_put_contents($this->jsonPath, json_encode($translations));
        clearstatcache();

        $loader = new TranslationLoader();
        $result = $this->invokeMethod($loader, 'loadFromCache', array($this->locale));

        $this->assertSame($translations, $result);
        $this->assertFileExists($this->phpPath, 'A PHP parse-once cache should be written on JSON cache read');
        $this->assertSame($translations, require $this->phpPath);
    }

    /**
     * Ensure warm path prefers the PHP parse-once cache over JSON decode.
     *
     * @return void
     */
    public function testLoadFromCachePrefersPhpCacheOverJsonDecode(): void
    {
        $original = array('key' => 'original');
        $phpData = array('key' => 'from-php');
        file_put_contents($this->jsonPath, json_encode($original));
        touch($this->jsonPath, time() - 10);
        file_put_contents(
            $this->phpPath,
            "<?php\nreturn " . var_export($phpData, true) . ";\n"
        );
        touch($this->phpPath, time());
        clearstatcache();

        $loader = new TranslationLoader();
        $result = $this->invokeMethod($loader, 'loadFromCache', array($this->locale));

        $this->assertSame($phpData, $result, 'Warm path should load from PHP parse-once cache');
    }

    /**
     * Ensure stale PHP cache falls back to JSON and refreshes PHP cache.
     *
     * @return void
     */
    public function testStalePhpCacheFallsBackToJsonAndRefreshesPhp(): void
    {
        $stalePhp = array('key' => 'stale');
        $freshJson = array('key' => 'fresh');

        file_put_contents($this->phpPath, "<?php\nreturn " . var_export($stalePhp, true) . ";\n");
        touch($this->phpPath, time() - 20);
        file_put_contents($this->jsonPath, json_encode($freshJson));
        touch($this->jsonPath, time());
        clearstatcache();

        $loader = new TranslationLoader();
        $result = $this->invokeMethod($loader, 'loadFromCache', array($this->locale));

        $this->assertSame($freshJson, $result);
        $this->assertSame($freshJson, require $this->phpPath, 'PHP cache should be refreshed from current JSON');
    }

    /**
     * Ensure invalidate removes both JSON and PHP parse-once caches.
     *
     * @return void
     */
    public function testInvalidateRemovesPhpParseOnceCache(): void
    {
        file_put_contents($this->jsonPath, json_encode(array('key' => 'value')));
        file_put_contents($this->phpPath, "<?php\nreturn array('key' => 'value');\n");

        $loader = new TranslationLoader();
        $loader->invalidate($this->locale);

        $this->assertFileDoesNotExist($this->jsonPath);
        $this->assertFileDoesNotExist($this->phpPath);
    }

    /**
     * Ensure saving JSON cache also writes PHP parse-once cache.
     *
     * @return void
     */
    public function testSaveToCacheWritesPhpParseOnceCache(): void
    {
        $translations = array('alpha' => 'Beta');
        $loader = new TranslationLoader();

        $this->invokeMethod($loader, 'saveToCache', array($this->locale, $translations));
        clearstatcache();

        $this->assertFileExists($this->jsonPath);
        $this->assertFileExists($this->phpPath, 'saveToCache should write PHP parse-once cache');
        $this->assertSame($translations, require $this->phpPath);
    }
}
