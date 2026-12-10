<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\Html;

/**
 * Unit tests for Html.
 *
 * Covers the pure escaping/decoding helpers and the DOM-based node cleaner.
 * The full filter() pipeline additionally needs ext-tidy, so that test is
 * skipped when tidy_repair_string() is unavailable.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Core\Html
 */
class HtmlTest extends TestCase
{
    /**
     * Invoke a non-public method.
     *
     * @param object $object Instance
     * @param string $method Method name
     * @param array $args Arguments
     * @return mixed
     */
    private function invoke($object, string $method, array $args = array())
    {
        $ref = new ReflectionMethod(Html::class, $method);
        if (PHP_VERSION_ID < 80100) {
            $ref->setAccessible(true);
        }

        return $ref->invokeArgs($object, $args);
    }

    /**
     * Entities are encoded without touching quotes.
     *
     * @return void
     */
    public function testEntitiesEncodesMarkupButNotQuotes(): void
    {
        $this->assertSame('&lt;b&gt;"x"&lt;/b&gt;', Html::entities('<b>"x"</b>'));
    }

    /**
     * URL and unicode escapes are decoded.
     *
     * @return void
     */
    public function testUtfdecode(): void
    {
        $this->assertSame('a b', Html::utfdecode('a%20b'));
        $this->assertSame('é', Html::utfdecode('%u00e9'));
        $this->assertSame('hello', Html::utfdecode('hello'));
    }

    /**
     * Harmless strings pass the scrubber.
     *
     * @return void
     */
    public function testDecodeScrubAcceptsHarmlessValues(): void
    {
        $this->assertTrue(Html::decodeScrub(''));
        $this->assertTrue(Html::decodeScrub('hello'));
        $this->assertTrue(Html::decodeScrub('a/b'));
    }

    /**
     * Script and javascript payloads are rejected.
     *
     * @return void
     */
    public function testDecodeScrubRejectsUnsafeValues(): void
    {
        $this->assertFalse(Html::decodeScrub('<script>alert(1)</script>'));
        $this->assertFalse(Html::decodeScrub('%3Cscript%3E'));
    }

    /**
     * A javascript: scheme is not flagged by the scrubber itself, but the URL
     * filter still rejects it before it can reach an attribute.
     *
     * @return void
     */
    public function testJavascriptSchemeIsRejectedByUrlFilter(): void
    {
        $this->assertTrue(Html::decodeScrub('javascript:alert(1)'));
        $this->assertFalse(Html::urlFilter('javascript:alert(1)'));
    }

    /**
     * Valid http(s) URLs are accepted.
     *
     * @return void
     */
    public function testUrlFilterAcceptsHttpUrls(): void
    {
        $this->assertTrue(Html::urlFilter('http://example.com'));
        $this->assertTrue(Html::urlFilter('https://example.com/path/to/page'));
    }

    /**
     * Non-URLs and script URLs are rejected.
     *
     * @return void
     */
    public function testUrlFilterRejectsUnsafeValues(): void
    {
        $this->assertFalse(Html::urlFilter('not a url'));
        $this->assertFalse(Html::urlFilter('javascript:alert(1)'));
    }

    /**
     * Code blocks are entity-encoded and wrapped in code tags.
     *
     * @return void
     */
    public function testEscapeCodeEncodesMatch(): void
    {
        $html = new Html();

        $this->assertSame('<code>&lt;b&gt;</code>', $this->invoke($html, 'escapeCode', array(array('', '<b>'))));
        $this->assertNull($this->invoke($html, 'escapeCode', array('plain')));
    }

    /**
     * Newlines become line breaks and the block becomes a paragraph.
     *
     * @return void
     */
    public function testMakeParagraphsWrapsText(): void
    {
        $html = new Html();
        $result = $this->invoke($html, 'makeParagraphs', array("first\nsecond"));

        $this->assertStringStartsWith('<p>', $result);
        $this->assertStringEndsWith('</p>', $result);
        $this->assertStringContainsString('first<br', $result);
        $this->assertStringContainsString('second', $result);
    }

    /**
     * Whitelisted attributes survive, dangerous ones are stripped, and
     * non-whitelisted tags are collected for removal.
     *
     * @return void
     */
    public function testCleanNodesFiltersTagsAndAttributes(): void
    {
        $html = new Html();
        $dom = new DOMDocument();
        $dom->loadHTML(
            '<html><body><p class="ok" onclick="evil()">Hi'
            . '<script>bad()</script>'
            . '<a href="https://example.com/page" onclick="evil()">link</a>'
            . '</p></body></html>'
        );
        $body = $dom->getElementsByTagName('body')->item(0);

        $badTags = array();
        $args = array($body, &$badTags);
        $this->invoke($html, 'cleanNodes', $args);

        $paragraph = $dom->getElementsByTagName('p')->item(0);
        $this->assertSame('ok', $paragraph->getAttribute('class'));
        $this->assertFalse($paragraph->hasAttribute('onclick'));

        $anchor = $dom->getElementsByTagName('a')->item(0);
        $this->assertSame('https://example.com/page', $anchor->getAttribute('href'));
        $this->assertSame('nofollow', $anchor->getAttribute('rel'));
        $this->assertStringContainsString('example.com', $anchor->getAttribute('title'));
        $this->assertFalse($anchor->hasAttribute('onclick'));

        $names = array_map(function (DOMNode $node): string {
            return $node->nodeName;
        }, $badTags);
        $this->assertContains('script', $names);
    }

    /**
     * javascript: hrefs are removed by the attribute cleaner.
     *
     * @return void
     */
    public function testCleanNodesRemovesUnsafeHref(): void
    {
        $html = new Html();
        $dom = new DOMDocument();
        $dom->loadHTML('<html><body><a href="javascript:alert(1)">x</a></body></html>');
        $body = $dom->getElementsByTagName('body')->item(0);

        $badTags = array();
        $args = array($body, &$badTags);
        $this->invoke($html, 'cleanNodes', $args);

        $this->assertFalse($dom->getElementsByTagName('a')->item(0)->hasAttribute('href'));
    }

    /**
     * Link attributes are left untouched when nofollow is disabled.
     *
     * @return void
     */
    public function testLinkAttributesRespectsNofollowOption(): void
    {
        $previous = Html::$options['nofollow'];
        Html::$options['nofollow'] = false;

        try {
            $dom = new DOMDocument();
            $anchor = $dom->createElement('a');
            $anchor->setAttribute('href', 'https://example.com/page');

            $ref = new ReflectionMethod(Html::class, 'linkAttributes');
            if (PHP_VERSION_ID < 80100) {
                $ref->setAccessible(true);
            }
            $ref->invokeArgs(null, array(&$anchor, 'https://example.com/page'));

            $this->assertFalse($anchor->hasAttribute('rel'));
            $this->assertFalse($anchor->hasAttribute('title'));
        } finally {
            Html::$options['nofollow'] = $previous;
        }
    }

    /**
     * The full filter pipeline needs ext-tidy.
     *
     * @return void
     */
    public function testFilterSanitizesMarkup(): void
    {
        if (!function_exists('tidy_repair_string')) {
            $this->markTestSkipped('ext-tidy is not available');
        }

        $html = new Html();
        $result = $html->filter('<p onclick="evil()">Hello<script>bad()</script></p>');

        $this->assertStringContainsString('Hello', $result);
        $this->assertStringNotContainsString('<script', $result);
        $this->assertStringNotContainsString('onclick', $result);
    }

    /**
     * Empty input is returned unchanged.
     *
     * @return void
     */
    public function testFilterReturnsEmptyStringForEmptyInput(): void
    {
        $html = new Html();

        $this->assertSame('', $html->filter(''));
    }
}
