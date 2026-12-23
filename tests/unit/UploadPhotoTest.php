<?php
/**
 * UploadPhotoTest
 *
 * Unit tests for lib/utility/upload-photo.php using real GD-generated image
 * fixtures and a writable temporary directory. The full upload_photo() flow
 * writes into the public picture directories; it runs only when those
 * directories are writable by the test user (they may be owned by the web
 * server) and is skipped with a reason otherwise.
 *
 * @category Tests
 */

use PHPUnit\Framework\TestCase;

class UploadPhotoTest extends TestCase
{
    /**
     * Writable scratch directory.
     *
     * @var string
     */
    private $workDir;

    /**
     * Skip when GD cannot create fixtures; create the scratch directory.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (!extension_loaded('gd') || !function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD extension is required');
        }

        $this->workDir = sys_get_temp_dir() . '/upload_photo_' . uniqid('', true);
        mkdir($this->workDir, 0777, true);
    }

    /**
     * Remove the scratch directory and everything in it.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        if ($this->workDir === null || !is_dir($this->workDir)) {
            return;
        }

        foreach (glob($this->workDir . '/*') ?: array() as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        rmdir($this->workDir);
    }

    /**
     * Create a real image file with GD.
     *
     * @param int    $width  Width
     * @param int    $height Height
     * @param string $format jpeg|png|gif
     * @return string Path
     */
    private function makeImage($width, $height, $format = 'jpeg')
    {
        $image = imagecreatetruecolor($width, $height);
        $color = imagecolorallocate($image, 20, 120, 200);
        imagefilledrectangle($image, 0, 0, $width, $height, $color);

        $path = $this->workDir . '/source_' . uniqid() . '.' . ($format === 'jpeg' ? 'jpg' : $format);
        if ($format === 'png') {
            imagepng($image, $path);
        } elseif ($format === 'gif') {
            imagegif($image, $path);
        } else {
            imagejpeg($image, $path);
        }
        imagedestroy($image);

        return $path;
    }

    /**
     * The three raster variants are written next to the source with the
     * expected prefixes and dimensions.
     *
     * @return void
     */
    public function testRegularMediumAndSmallVariants(): void
    {
        $source = $this->makeImage(900, 500);

        $this->assertTrue(set_regular_photo(900, 500, $source, $this->workDir . '/', 'pic.jpg', 'image/jpeg'));
        $this->assertTrue(set_medium_photo(900, 500, $source, $this->workDir . '/', 'pic.jpg', 'image/jpeg'));
        $this->assertTrue(set_small_photo(900, 500, $source, $this->workDir . '/', 'pic.jpg', 'image/jpeg'));

        foreach (array('large_pic.jpg', 'medium_pic.jpg', 'small_pic.jpg') as $expected) {
            $this->assertFileExists($this->workDir . '/' . $expected);
        }

        // The large variant is capped at 770 on its longest side.
        $size = getimagesize($this->workDir . '/large_pic.jpg');
        $this->assertSame(770, $size[0]);
    }

    /**
     * The WebP variants are written with the expected names.
     *
     * @return void
     */
    public function testWebpVariants(): void
    {
        $source = $this->makeImage(900, 500);

        $this->assertTrue(set_webp_regular(900, 500, $source, $this->workDir . '/', 'pic.jpg'));
        $this->assertTrue(set_webp_medium(900, 500, $source, $this->workDir . '/', 'pic.jpg'));
        $this->assertTrue(set_webp_small(900, 500, $source, $this->workDir . '/', 'pic.jpg'));

        foreach (array('large_pic.webp', 'medium_pic.webp', 'small_pic.webp') as $expected) {
            $this->assertFileExists($this->workDir . '/' . $expected);
        }
    }

    /**
     * set_webp_origin re-encodes the origin and stores its WebP copy.
     *
     * @return void
     */
    public function testWebpOrigin(): void
    {
        $source = $this->makeImage(600, 400);
        $origin = $this->workDir . '/origin.jpg';

        $this->assertTrue(set_webp_origin(600, 400, $source, filesize($source), $origin, $this->workDir . '/', 'pic.jpg'));

        $this->assertFileExists($origin);
        $this->assertFileExists($this->workDir . '/pic.webp');
    }

    /**
     * set_webp_origin refuses a file whose size does not match.
     *
     * @return void
     */
    public function testWebpOriginRejectsSizeMismatch(): void
    {
        $source = $this->makeImage(600, 400);

        $this->assertFalse(set_webp_origin(600, 400, $source, filesize($source) + 1,
            $this->workDir . '/origin.jpg', $this->workDir . '/', 'pic.jpg'));
    }

    /**
     * Every resize helper rejects non-positive dimensions.
     *
     * @return void
     */
    public function testResizeHelpersRejectEmptyDimensions(): void
    {
        $this->assertFalse(set_origin_photo(0, 10, 'a', 1, 'b'));
        $this->assertFalse(set_webp_origin(0, 10, 'a', 1, 'b', 'c', 'd.jpg'));
        $this->assertFalse(set_webp_regular(10, 0, 'a', 'b', 'c.jpg'));
        $this->assertFalse(set_webp_medium(0, 10, 'a', 'b', 'c.jpg'));
        $this->assertFalse(set_webp_small(0, 10, 'a', 'b', 'c.jpg'));
        $this->assertFalse(set_regular_photo(0, 10, 'a', 'b', 'c.jpg', 'image/jpeg'));
        $this->assertFalse(set_medium_photo(0, 10, 'a', 'b', 'c.jpg', 'image/jpeg'));
        $this->assertFalse(set_small_photo(0, 10, 'a', 'b', 'c.jpg', 'image/jpeg'));
    }

    /**
     * Unknown formats make the raster helpers return false.
     *
     * @return void
     */
    public function testRasterHelpersRejectUnknownFormat(): void
    {
        $source = $this->makeImage(100, 100);

        $this->assertFalse(set_regular_photo(100, 100, $source, $this->workDir . '/', 'x.bin', 'application/pdf'));
        $this->assertFalse(set_medium_photo(100, 100, $source, $this->workDir . '/', 'x.bin', 'application/pdf'));
        $this->assertFalse(set_small_photo(100, 100, $source, $this->workDir . '/', 'x.bin', 'application/pdf'));
    }

    /**
     * An unsupported MIME type is rejected before any file is written.
     *
     * @return void
     */
    public function testUploadRejectsUnsupportedType(): void
    {
        $source = $this->makeImage(100, 100);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported File!');

        upload_photo($source, filesize($source), 'application/pdf', 'doc.pdf');
    }

    /**
     * The full upload writes origin, variants and WebP copies. Skipped when
     * the picture directories are not writable by the test user.
     *
     * @return void
     */
    public function testFullUpload(): void
    {
        $directories = array(APP_IMAGE, APP_IMAGE_LARGE, APP_IMAGE_MEDIUM, APP_IMAGE_SMALL);
        foreach ($directories as $directory) {
            if (!is_writable(__DIR__ . '/../../' . $directory)) {
                $this->markTestSkipped('Picture directory is not writable by the test user: ' . $directory);
            }
        }

        $source = $this->makeImage(900, 500);
        $file_name = 'stage1_' . uniqid() . '.jpg';
        $base = pathinfo($file_name, PATHINFO_FILENAME);

        $created = array(__DIR__ . '/../../' . APP_IMAGE . $file_name);
        $created[] = __DIR__ . '/../../' . APP_IMAGE . $base . '.webp';
        foreach (array('large' => APP_IMAGE_LARGE, 'medium' => APP_IMAGE_MEDIUM, 'small' => APP_IMAGE_SMALL) as $prefix => $dir) {
            $created[] = __DIR__ . '/../../' . $dir . $prefix . '_' . $file_name;
            $created[] = __DIR__ . '/../../' . $dir . $prefix . '_' . $base . '.webp';
        }

        try {
            upload_photo($source, filesize($source), 'image/jpeg', $file_name);

            $this->assertFileExists(__DIR__ . '/../../' . APP_IMAGE . $file_name);
            $this->assertFileExists(__DIR__ . '/../../' . APP_IMAGE_LARGE . 'large_' . $file_name);
        } finally {
            foreach ($created as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    /**
     * The Intervention manager is constructed with the GD driver.
     *
     * @return void
     */
    public function testPhotoInstanceReturnsImageManager(): void
    {
        $this->assertInstanceOf(\Intervention\Image\ImageManager::class, photo_instance());
    }
}
