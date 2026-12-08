<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../lib/utility/download-handler.php';
require_once __DIR__ . '/../../lib/utility/download-settings.php';

class DownloadGrantBindingTest extends TestCase
{
    private $downloadModel;
    private $mediaDao;
    private $downloadService;

    protected function setUp(): void
    {
        $this->downloadModel = $this->createMock(DownloadModel::class);
        $this->mediaDao = $this->createMock(MediaDao::class);
        $this->downloadService = new DownloadService($this->downloadModel, $this->mediaDao);
    }

    public function testGrantWithMatchingIpIsAllowed(): void
    {
        $uuid = '550e8400-e29b-41d4-a716-446655440000';
        $ipAddress = '203.0.113.10';

        $this->downloadModel->method('getMediaDownloadURL')->willReturn([
            'media_id' => 1,
            'media_identifier' => $uuid,
            'before_expired' => time() + 3600,
            'ip_address' => $ipAddress,
        ]);

        $result = $this->downloadService->isDownloadIpAllowed($uuid, $ipAddress);
        $this->assertTrue($result);
        $this->assertFalse($this->downloadService->isDownloadExpired($uuid));
    }

    public function testGrantWithDifferentIpIsDenied(): void
    {
        $uuid = '550e8400-e29b-41d4-a716-446655440000';

        $this->downloadModel->method('getMediaDownloadURL')->willReturn([
            'media_id' => 1,
            'media_identifier' => $uuid,
            'before_expired' => time() + 3600,
            'ip_address' => '203.0.113.10',
        ]);

        $result = $this->downloadService->isDownloadIpAllowed($uuid, '198.51.100.20');
        $this->assertFalse($result);
    }

    public function testExpiredGrantIsDenied(): void
    {
        $uuid = '550e8400-e29b-41d4-a716-446655440000';

        $this->downloadModel->method('getMediaDownloadURL')->willReturn([
            'media_id' => 1,
            'media_identifier' => $uuid,
            'before_expired' => time() - 3600,
            'ip_address' => '203.0.113.10',
        ]);

        $this->assertTrue($this->downloadService->isDownloadExpired($uuid));
    }

    public function testMediaMadePrivateAfterGrantIsDenied(): void
    {
        $media = [
            'ID' => 5,
            'media_id' => 5,
            'media_filename' => 'test.pdf',
            'media_type' => 'application/pdf',
            'media_access' => 'private',
            'media_status' => 1,
        ];

        $result = $this->downloadService->isMediaDownloadable($media);
        $this->assertFalse($result);
    }
}
