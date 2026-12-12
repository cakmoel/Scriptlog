<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\SyntaxHighlight;

/**
 * Unit tests for SyntaxHighlight.
 *
 * The highlighter is a pure function: escaping, token protection, and the
 * comment/string/number/keyword/variable spans are all verified on the output.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Core\SyntaxHighlight
 */
class SyntaxHighlightTest extends TestCase
{
    /**
     * The output is always wrapped in a pre element.
     *
     * @return void
     */
    public function testOutputIsWrappedInPre(): void
    {
        $this->assertStringStartsWith('<pre>', SyntaxHighlight::process('echo 1;'));
        $this->assertStringEndsWith('</pre>', SyntaxHighlight::process('echo 1;'));
    }

    /**
     * HTML special characters are escaped before highlighting.
     *
     * @return void
     */
    public function testHtmlIsEscaped(): void
    {
        $result = SyntaxHighlight::process('<div class="x">&</div>');

        $this->assertStringContainsString('&lt;div', $result);
        $this->assertStringContainsString('&amp;', $result);
        $this->assertStringNotContainsString('<div', $result);
    }

    /**
     * Language keywords are wrapped in a K span.
     *
     * @return void
     */
    public function testKeywordsAreHighlighted(): void
    {
        $result = SyntaxHighlight::process('if ($x) { return true; }');

        $this->assertStringContainsString('<span class="K">if</span>', $result);
        $this->assertStringContainsString('<span class="K">return</span>', $result);
        $this->assertStringContainsString('<span class="K">true</span>', $result);
    }

    /**
     * Numbers, including hexadecimal, are wrapped in an N span.
     *
     * @return void
     */
    public function testNumbersAreHighlighted(): void
    {
        $result = SyntaxHighlight::process('42 0xFF');

        $this->assertStringContainsString('<span class="N">42</span>', $result);
        $this->assertStringContainsString('<span class="N">0xFF</span>', $result);
    }

    /**
     * All-uppercase words are treated as constants.
     *
     * @return void
     */
    public function testUppercaseWordsAreHighlighted(): void
    {
        $this->assertStringContainsString('<span class="D">MAX_SIZE</span>', SyntaxHighlight::process('MAX_SIZE'));
    }

    /**
     * PHP-style variables are wrapped in a V span.
     *
     * @return void
     */
    public function testVariablesAreHighlighted(): void
    {
        $result = SyntaxHighlight::process('$foo = 1;');

        $this->assertStringContainsString('<span class="V">$foo</span>', $result);
    }

    /**
     * Line comments are wrapped in a C span.
     *
     * @return void
     */
    public function testLineCommentsAreHighlighted(): void
    {
        $result = SyntaxHighlight::process("// a comment\n\$x = 1;");

        $this->assertStringContainsString('<span class="C">// a comment', $result);
    }

    /**
     * Hash comments are wrapped in a C span.
     *
     * @return void
     */
    public function testHashCommentsAreHighlighted(): void
    {
        $result = SyntaxHighlight::process("# hash comment\n");

        $this->assertStringContainsString('<span class="C"># hash comment', $result);
    }

    /**
     * Block comments are wrapped in a C span.
     *
     * @return void
     */
    public function testBlockCommentsAreHighlighted(): void
    {
        $result = SyntaxHighlight::process('/* block */ $x = 1;');

        $this->assertStringContainsString('<span class="C">/* block */</span>', $result);
    }

    /**
     * Double-quoted strings are wrapped in an S span.
     *
     * @return void
     */
    public function testDoubleQuotedStringsAreHighlighted(): void
    {
        $result = SyntaxHighlight::process('"hello"');

        $this->assertStringContainsString('<span class="S">&quot;hello&quot;</span>', $result);
    }

    /**
     * Single-quoted strings are wrapped in an S span.
     *
     * @return void
     */
    public function testSingleQuotedStringsAreHighlighted(): void
    {
        $result = SyntaxHighlight::process("'hello'");

        $this->assertStringContainsString('<span class="S">&#039;hello&#039;</span>', $result);
    }

    /**
     * Keywords inside strings are not highlighted a second time.
     *
     * @return void
     */
    public function testKeywordsInsideStringsAreNotHighlighted(): void
    {
        $result = SyntaxHighlight::process('"if return"');

        $this->assertStringNotContainsString('class="K"', $result);
    }

    /**
     * Tabs are expanded to four spaces.
     *
     * @return void
     */
    public function testTabsAreExpanded(): void
    {
        $this->assertStringContainsString('    echo', SyntaxHighlight::process("\techo"));
    }

    /**
     * The escaped-backslash workaround token never leaks into the output.
     *
     * @return void
     */
    public function testEscapedBackslashWorkaroundIsRemoved(): void
    {
        $this->assertStringNotContainsString('<e>', SyntaxHighlight::process('\\\\'));
    }
}
