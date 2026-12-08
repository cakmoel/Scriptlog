<?php

declare(strict_types=1);

/**
 * TastybitesPhpdocTest
 *
 * Guards the TastyBites theme-wide PHPDoc requirement and confirms that the
 * nav/media helper modules stay aligned with the blog theme's shared
 * pipeline (typed menu view models and controller-backed download data).
 *
 * @category UnitTests
 * @package  Scriptlog
 * @version  1.0
 */

use PHPUnit\Framework\TestCase;

/**
 * Enforce complete PHPDoc and blog-aligned helper logic in TastyBites.
 */
final class TastybitesPhpdocTest extends TestCase
{
    /**
     * Absolute path to the TastyBites theme directory.
     */
    private const THEME_DIR = __DIR__ . '/../../public/themes/tastybites';

    /**
     * Every named function in the theme must declare all parameters and a return type.
     *
     * @return void
     */
    public function testEveryThemeFunctionHasCompletePhpdoc(): void
    {
        $problems = array();

        foreach ($this->phpFiles() as $path) {
            $problems = array_merge($problems, $this->problemsInFile($path));
        }

        $this->assertSame(array(), $problems, 'Incomplete TastyBites PHPDoc blocks');
    }

    /**
     * The navigation module must use the shared menu ViewModel pipeline with no local SQL.
     *
     * @return void
     */
    public function testNavigationModuleUsesSharedMenuPipeline(): void
    {
        $source = (string)file_get_contents(self::THEME_DIR . '/functions-nav.php');

        $this->assertStringContainsString('function build_menu_tree(', $source);
        $this->assertStringContainsString('function render_menu_tree(', $source);
        $this->assertStringContainsString('makeMenuFromPrepared(', $source);
        $this->assertStringNotContainsString('function theme_navigation(', $source);
        $this->assertStringNotContainsString('dbQuery(', $source);
        $this->assertSame(0, preg_match('/\bSELECT\b/i', $source), 'Navigation module must not contain raw SQL');
    }

    /**
     * The media module must expose the same helper set as the blog theme.
     *
     * @return void
     */
    public function testMediaModuleMatchesBlogHelperSet(): void
    {
        $source = (string)file_get_contents(self::THEME_DIR . '/functions-media.php');

        foreach (array('get_slideshow', 'display_galleries', 'get_download_page_data', 'get_post_thumbnail') as $function) {
            $this->assertStringContainsString('function ' . $function . '(', $source);
        }

        $this->assertStringContainsString("Registry::get('downloadController')", $source);
    }

    /**
     * Collect every PHP source file in the theme.
     *
     * @return array<int, string> Sorted absolute file paths
     */
    private function phpFiles(): array
    {
        $files = array();
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::THEME_DIR));

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }

    /**
     * Find incomplete PHPDoc blocks for named functions in one file.
     *
     * @param string $path Absolute PHP file path
     * @return array<int, string> Human-readable problem descriptions
     */
    private function problemsInFile(string $path): array
    {
        $tokens = token_get_all((string)file_get_contents($path));
        $lastDoc = null;
        $problems = array();

        foreach ($tokens as $index => $token) {
            if (is_array($token) && $token[0] === T_DOC_COMMENT) {
                $lastDoc = $token[1];
                continue;
            }

            if (!is_array($token) || $token[0] !== T_FUNCTION) {
                continue;
            }

            $name = '';
            for ($i = $index + 1, $count = count($tokens); $i < $count; $i++) {
                $next = $tokens[$i];
                if (is_array($next) && $next[0] === T_WHITESPACE) {
                    continue;
                }
                if (is_array($next) && $next[0] === T_STRING) {
                    $name = $next[1];
                }
                break;
            }

            if ($name === '') {
                continue;
            }

            $paramCount = 0;
            $depth = 0;
            $seenOpen = false;

            for ($i = $index + 1, $count = count($tokens); $i < $count; $i++) {
                $next = $tokens[$i];
                if ($next === '(') {
                    $depth++;
                    $seenOpen = true;
                    continue;
                }
                if ($next === ')') {
                    $depth--;
                    if ($seenOpen && $depth === 0) {
                        break;
                    }
                    continue;
                }
                if ($seenOpen && is_array($next) && $next[0] === T_VARIABLE && $depth === 1) {
                    $paramCount++;
                }
            }

            $missing = array();
            if ($lastDoc === null) {
                $missing[] = 'docblock';
            } else {
                preg_match_all('/@param\s+/', $lastDoc, $paramMatches);
                if (count($paramMatches[0]) < $paramCount) {
                    $missing[] = 'param(' . $paramCount . ')';
                }
                if (stripos($lastDoc, '@return') === false) {
                    $missing[] = 'return';
                }
            }

            if ($missing !== array()) {
                $problems[] = str_replace(self::THEME_DIR . '/', '', $path)
                    . ': ' . $name . ' [' . implode(', ', $missing) . ']';
            }

            $lastDoc = null;
        }

        return $problems;
    }
}
