<?php
/**
 * List ETag Sort Test
 *
 * Regression tests for conditional GET on list endpoints. An ETag identifies
 * a representation, so two different sort orders must never share a validator:
 * a cached response from one ordering must not be reused for another.
 *
 * These tests run against the local `php -S` server because ApiResponse::send()
 * emits real headers only through HTTP.
 *
 * @package Scriptlog\Tests
 */

require_once __DIR__ . '/../ApiTestCase.php';

class ListEtagSortTest extends ApiTestCase
{
    /**
     * Posts list ETags distinguish sort order.
     *
     * @return void
     */
    public function testPostsEtagIncludesSortParameters()
    {
        $this->assertDistinctEtags('/posts?sort_by=ID&sort_order=DESC', '/posts?sort_by=post_title&sort_order=ASC');
    }

    /**
     * A posts ETag from one sort is not valid for another sort.
     *
     * @return void
     */
    public function testPostsConditionalRequestDoesNotReuseEtagAcrossSorts()
    {
        $this->assertEtagNotReusedAcrossSorts('/posts?sort_by=ID&sort_order=DESC', '/posts?sort_by=post_title&sort_order=ASC');
    }

    /**
     * An unchanged posts list still answers 304 to its own ETag.
     *
     * @return void
     */
    public function testPostsConditionalRequestStillReturns304ForSameSort()
    {
        $this->assertEtagReusedForSameSort('/posts?sort_by=post_title&sort_order=ASC');
    }

    /**
     * Comments list ETags distinguish sort order.
     *
     * @return void
     */
    public function testCommentsEtagIncludesSortParameters()
    {
        $this->assertDistinctEtags('/comments?sort_by=ID&sort_order=DESC', '/comments?sort_by=comment_date&sort_order=ASC');
    }

    /**
     * A comments ETag from one sort is not valid for another sort.
     *
     * @return void
     */
    public function testCommentsConditionalRequestDoesNotReuseEtagAcrossSorts()
    {
        $this->assertEtagNotReusedAcrossSorts('/comments?sort_by=ID&sort_order=DESC', '/comments?sort_by=comment_date&sort_order=ASC');
    }

    /**
     * Categories list ETags distinguish sort order.
     *
     * @return void
     */
    public function testCategoriesEtagIncludesSortParameters()
    {
        $this->assertDistinctEtags('/categories?sort_by=ID&sort_order=DESC', '/categories?sort_by=topic_title&sort_order=ASC');
    }

    /**
     * A categories ETag from one sort is not valid for another sort.
     *
     * @return void
     */
    public function testCategoriesConditionalRequestDoesNotReuseEtagAcrossSorts()
    {
        $this->assertEtagNotReusedAcrossSorts('/categories?sort_by=ID&sort_order=DESC', '/categories?sort_by=topic_title&sort_order=ASC');
    }

    /**
     * Assert that two sorted representations carry different ETags.
     *
     * @param string $firstPath First query path
     * @param string $secondPath Second query path
     * @return void
     */
    private function assertDistinctEtags($firstPath, $secondPath)
    {
        $first = $this->httpRequest('GET', $firstPath);
        $second = $this->httpRequest('GET', $secondPath);

        $this->assertSame(200, $first['code'], 'First list request failed');
        $this->assertSame(200, $second['code'], 'Second list request failed');

        $firstEtag = $first['headers']['etag'] ?? null;
        $secondEtag = $second['headers']['etag'] ?? null;

        $this->assertNotEmpty($firstEtag, 'First list response has no ETag');
        $this->assertNotEmpty($secondEtag, 'Second list response has no ETag');
        $this->assertNotSame($firstEtag, $secondEtag, 'Different sort orders must have different ETags');
    }

    /**
     * Assert that an ETag from another sort order is not a cache hit.
     *
     * @param string $firstPath Path used to obtain the ETag
     * @param string $secondPath Different sort order under test
     * @return void
     */
    private function assertEtagNotReusedAcrossSorts($firstPath, $secondPath)
    {
        $first = $this->httpRequest('GET', $firstPath);
        $etag = $first['headers']['etag'] ?? '';

        $this->assertSame(200, $first['code']);
        $this->assertNotEmpty($etag, 'First list response has no ETag');

        $second = $this->httpRequest('GET', $secondPath, ['If-None-Match' => $etag]);

        $this->assertSame(200, $second['code'], 'A stale ETag must not yield 304 for a different sort');
    }

    /**
     * Assert that repeating the same query still answers 304.
     *
     * @param string $path Query path under test
     * @return void
     */
    private function assertEtagReusedForSameSort($path)
    {
        $first = $this->httpRequest('GET', $path);
        $etag = $first['headers']['etag'] ?? '';

        $this->assertSame(200, $first['code']);
        $this->assertNotEmpty($etag, 'First list response has no ETag');

        $second = $this->httpRequest('GET', $path, ['If-None-Match' => $etag]);

        $this->assertSame(304, $second['code'], 'Repeated query must yield 304 for its own ETag');
    }
}
