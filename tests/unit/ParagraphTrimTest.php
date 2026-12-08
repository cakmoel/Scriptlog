<?php
/**
 * ParagraphTrimTest
 *
 * Covers paragraph_trim() excerpt generation:
 * - the excerpt is cut before HTMLPurifier runs, so the purifier never sees
 *   the full post body;
 * - markup and entity-encoded markup are removed from the returned text;
 * - a literal "<" still reaches the purifier and is entity-encoded.
 *
 * @category UnitTests
 * @license  MIT
 */

use PHPUnit\Framework\TestCase;

/**
 * @covers ::paragraph_trim
 */
class ParagraphTrimTest extends TestCase
{
    /**
     * A cut excerpt is capped at the limit, ends at a word boundary and ends
     * with an ellipsis.
     *
     * @return void
     */
    public function testLongContentIsCutToWordBoundary(): void
    {
        $excerpt = paragraph_trim(str_repeat('word ', 500));

        $this->assertLessThanOrEqual(203, strlen($excerpt));
        $this->assertMatchesRegularExpression('/word\.\.\.$/', $excerpt);
    }

    /**
     * HTML tags are stripped from the excerpt.
     *
     * @return void
     */
    public function testMarkupIsStripped(): void
    {
        $excerpt = paragraph_trim('<p>Hello <b>world</b> and more</p>');

        $this->assertSame('Hello world and more', $excerpt);
        $this->assertStringNotContainsString('<', $excerpt);
        $this->assertStringNotContainsString('>', $excerpt);
    }

    /**
     * Entity-encoded markup is decoded and then stripped, so it cannot reach
     * the template as a tag.
     *
     * @return void
     */
    public function testEncodedMarkupIsRemoved(): void
    {
        $excerpt = paragraph_trim('Encoded &lt;script&gt;alert(1)&lt;/script&gt; text');

        $this->assertSame('Encoded alert(1) text', $excerpt);
        $this->assertStringNotContainsString('<', $excerpt);
    }

    /**
     * The two-line cut keeps the configured number of line separators.
     *
     * @return void
     */
    public function testContentIsCutAfterConfiguredLineSeparators(): void
    {
        $this->assertSame("First\nSecond...", paragraph_trim("First\nSecond\nThird"));
    }

    /**
     * A literal "<" that survives strip_tags() still goes through the
     * purifier and comes back entity-encoded.
     *
     * @return void
     */
    public function testLiteralLessThanIsEncoded(): void
    {
        $excerpt = paragraph_trim('Five is < than ten');

        $this->assertStringContainsString('&lt;', $excerpt);
        $this->assertStringNotContainsString(' < ', $excerpt);
    }

    /**
     * Plain text keeps its ampersands, because callers escape the excerpt
     * for output with safe_html() and that path must not double-encode.
     *
     * @return void
     */
    public function testPlainAmpersandIsLeftForCallerEscaping(): void
    {
        $this->assertSame('Tom & Jerry & friends', paragraph_trim('Tom & Jerry &amp; friends'));
    }

    /**
     * No excerpt may return an angle bracket, whatever the input shape.
     *
     * @dataProvider riskyContentProvider
     * @param string $content Raw post content
     * @return void
     */
    public function testExcerptContainsNoAngleBrackets(string $content): void
    {
        $excerpt = paragraph_trim($content);

        $this->assertStringNotContainsString('<', $excerpt);
        $this->assertStringNotContainsString('>', $excerpt);
    }

    /**
     * Risky content shapes.
     *
     * @return array<string, array{0: string}>
     */
    public function riskyContentProvider(): array
    {
        return [
            'script tag' => ['<script>alert(1)</script>'],
            'encoded script' => ['&lt;script&gt;alert(1)&lt;/script&gt;'],
            'image onerror' => ['<img src=x onerror="alert(1)">'],
            'nested tags' => ['<div><p>text</p><span>more</span></div>'],
            'broken tag' => ['<b>unclosed'],
        ];
    }
}
