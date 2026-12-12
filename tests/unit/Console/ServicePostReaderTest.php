<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Adapter\ServicePostReader;
use Scriptlog\Service\PostService;

/**
 * Tests for the PostService adapter.
 *
 * @category Test
 * @package  Scriptlog\Console
 * @license  MIT
 */
final class ServicePostReaderTest extends TestCase
{
    /**
     * @return void
     */
    public function testMapsPaginatedRowsToStableCliShape(): void
    {
        $service = $this->createMock(PostService::class);
        $service->expects($this->once())
            ->method('getPublishedPostsApi')
            ->with(2, 5, 'ID', 'DESC', 7)
            ->willReturn(array(
                array('ID' => 11, 'post_title' => 'First', 'post_status' => 'publish', 'post_slug' => 'first'),
                array('ID' => 12, 'post_title' => 'Second', 'post_status' => 'publish', 'post_slug' => 'second'),
            ));
        $service->expects($this->once())
            ->method('countPublishedPostsApi')
            ->with(7)
            ->willReturn(25);

        $result = (new ServicePostReader($service))->page(5, 2, 7);

        $this->assertSame(25, $result['total']);
        $this->assertCount(2, $result['items']);
        $this->assertSame(array(
            'id' => 11,
            'title' => 'First',
            'status' => 'publish',
            'slug' => 'first',
        ), $result['items'][0]);
    }

    /**
     * @return void
     */
    public function testEmptyResultReturnsEmptyItems(): void
    {
        $service = $this->createMock(PostService::class);
        $service->method('getPublishedPostsApi')->willReturn(array());
        $service->method('countPublishedPostsApi')->willReturn(0);

        $result = (new ServicePostReader($service))->page(20, 1);

        $this->assertSame(array(), $result['items']);
        $this->assertSame(0, $result['total']);
    }
}
