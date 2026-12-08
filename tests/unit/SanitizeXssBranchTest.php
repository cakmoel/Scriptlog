<?php
/**
 * SanitizeXssBranchTest
 *
 * Locks down the output contract of Sanitize::sanitasi('xss') after the
 * redundant htmLawed pass was removed (F4, plan/DYNAMIC_PATH_OPTIMIZATION_NOV2026.md).
 *
 * The contract: the 'xss' branch reduces its input to [A-Za-z0-9_] only.
 * Because of that, a trailing prevent_injection()/htmLawed() call could never
 * change the result, so removing it is behaviour-preserving. These tests fail
 * if anyone reintroduces an HTML-bearing character into the output.
 */

use PHPUnit\Framework\TestCase;

class SanitizeXssBranchTest extends TestCase
{
    /**
     * @var Sanitize
     */
    private $sanitizer;

    protected function setUp(): void
    {
        $this->sanitizer = new Sanitize();
    }

    public function testXssBranchKeepsOnlyWordCharacters()
    {
        $hostile = [
            '<script>alert(1)</script>',
            '"><img src=x onerror=alert(1)>',
            "'; DROP TABLE tbl_users; --",
            '&amp;&lt;&gt;&quot;&#39;',
            'a<!-- comment -->b',
            'a<br/>b',
            'javascript:alert(1)',
            'a b c',
            "line\nbreak",
            '日本語',
            'Ünïcode',
        ];

        foreach ($hostile as $input) {
            $output = $this->sanitizer->sanitasi($input, 'xss');

            $this->assertMatchesRegularExpression(
                '/^[A-Za-z0-9_]*$/',
                $output,
                'sanitasi(xss) must only ever return word characters, got: ' . var_export($output, true)
            );
        }
    }

    public function testXssBranchStripsHtmlDangerCharacters()
    {
        $output = $this->sanitizer->sanitasi('<a href="x">click</a>', 'xss');

        foreach (['<', '>', '&', ';', '"', "'", '/', '=', ' '] as $char) {
            $this->assertStringNotContainsString($char, $output);
        }
    }

    public function testXssBranchPreservesSettingNamesWithUnderscores()
    {
        // Setting names are the main production caller (ConfigurationDao).
        $this->assertSame(
            'writing_scheduled_post_enabled',
            $this->sanitizer->sanitasi('writing_scheduled_post_enabled', 'xss')
        );
        $this->assertSame('lang_default', $this->sanitizer->sanitasi('lang_default', 'xss'));
    }

    public function testXssBranchCollapsesHyphenatedSlugs()
    {
        // Documents existing behaviour: \W strips hyphens, so a slug lookup
        // receives the de-hyphenated form. Not changed by the F4 fix.
        $this->assertSame('helloworld', $this->sanitizer->sanitasi('hello-world', 'xss'));
    }

    public function testRemovedHtmLawedPassDidNotChangeOutput()
    {
        // Reference implementation of the old pipeline (with the trailing
        // prevent_injection) applied to the pure-word intermediate value.
        $inputs = [
            '1', 'php', '202607', 'category', 'script', 'html', 'body',
            'writing_scheduled_post_enabled', 'ABCdef123', str_repeat('a', 500),
        ];

        foreach ($inputs as $input) {
            $expected = $this->referenceXssSanitize($input);
            $actual = $this->sanitizer->sanitasi($input, 'xss');

            $this->assertSame(
                $expected,
                $actual,
                'Removing the redundant htmLawed pass must not change output for ' . var_export($input, true)
            );
        }
    }

    public function testSqlBranchReturnsInteger()
    {
        $this->assertSame(42, $this->sanitizer->sanitasi('42', 'sql'));
        $this->assertSame(0, $this->sanitizer->sanitasi('abc', 'sql'));
    }

    public function testSanitizeAliasMatchesSanitasi()
    {
        $this->assertSame(
            $this->sanitizer->sanitasi('a-b_c', 'xss'),
            $this->sanitizer->sanitize('a-b_c', 'xss')
        );
    }

    /**
     * Reference pipeline for the 'xss' branch including the removed call.
     *
     * @param string $str Input value
     * @return string
     */
    private function referenceXssSanitize($str)
    {
        $d = array('\\', '#', ';', '\'', '"', '[', ']', '{', '}', ')', '(', '|', '`', '~', '!', '%', '$', '^', '&', '*', '=', '?', '+');
        $str = str_replace($d, '', $str);
        $str = stripcslashes($str);
        $str = htmlspecialchars($str, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401);
        $str = preg_replace('/[\W]/', '', $str);

        return function_exists('prevent_injection') ? prevent_injection($str) : $str;
    }
}
