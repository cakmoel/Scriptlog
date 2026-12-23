<?php
/**
 * CreateThumbnailTest
 *
 * Unit tests for resize_image() and crop_image() in
 * lib/utility/create-thumbnail.php using real GD fixtures and a temporary
 * directory.
 *
 * @category Tests
 */

use PHPUnit\Framework\TestCase;

class CreateThumbnailTest extends TestCase
{
    /**
     * Scratch directory.
     *
     * @var string
     */
    private $workDir;

    /**
     * Skip without GD and create the scratch directory.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (!extension_loaded('gd')) {
            $this->markTestSkipped('GD extension is required');
        }

        $this->workDir = sys_get_temp_dir() . '/thumbnail_' . uniqid('', true);
        mkdir($this->workDir, 0777, true);
    }

    /**
     * Remove the scratch directory.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        if (is_dir($this->workDir)) {
            foreach (glob($this->workDir . '/*') ?: array() as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            rmdir($this->workDir);
        }
    }

    /**
     * Create a source image.
     *
     * @param int $width  Width
     * @param int $height Height
     * @return GdImage|resource
     */
    private function source($width, $height)
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocate($image, 10, 100, 200));

        return $image;
    }

    /**
     * Resizing writes the destination in each supported format and scales
     * the longest side to the maximum size.
     *
     * @return void
     */
    public function testResizeImageFormats(): void
    {
        foreach (array('image/png' => 'png', 'image/gif' => 'gif',
            'image/jpeg' => 'jpg', 'image/webp' => 'webp') as $type => $extension) {
            $destination = $this->workDir . '/resized.' . $extension;

            $this->assertTrue(resize_image(800, 400, 320, $destination, $this->source(800, 400), 80, $type), $type);
            $this->assertFileExists($destination, $type);

            $size = getimagesize($destination);
            $this->assertSame(320, $size[0], $type);
        }
    }

    /**
     * Invalid dimensions and unknown formats are rejected.
     *
     * @return void
     */
    public function testResizeImageRejectsInvalidInput(): void
    {
        $this->assertFalse(resize_image(0, 10, 100, $this->workDir . '/x.jpg', $this->source(10, 10), 80, 'image/jpeg'));
        $this->assertFalse(resize_image(10, 10, 100, $this->workDir . '/x.bin', $this->source(10, 10), 80, 'application/pdf'));
    }

    /**
     * Cropping produces a square in each supported format, for both
     * landscape and portrait sources.
     *
     * @return void
     */
    public function testCropImageFormats(): void
    {
        foreach (array(array(800, 400), array(400, 800)) as $dimensions) {
            foreach (array('image/png' => 'png', 'image/gif' => 'gif',
                'image/jpeg' => 'jpg', 'image/webp' => 'webp') as $type => $extension) {
                $destination = $this->workDir . '/cropped_' . $dimensions[0] . '.' . $extension;

                $this->assertTrue(crop_image($dimensions[0], $dimensions[1], 200, $destination,
                    $this->source($dimensions[0], $dimensions[1]), 80, $type), $type);

                $size = getimagesize($destination);
                $this->assertSame(200, $size[0], $type);
                $this->assertSame(200, $size[1], $type);
            }
        }
    }

    /**
     * Invalid dimensions and unknown formats are rejected by crop_image().
     *
     * @return void
     */
    public function testCropImageRejectsInvalidInput(): void
    {
        $this->assertFalse(crop_image(0, 10, 100, $this->workDir . '/x.jpg', $this->source(10, 10), 80, 'image/jpeg'));
        $this->assertFalse(crop_image(10, 10, 100, $this->workDir . '/x.bin', $this->source(10, 10), 80, 'application/pdf'));
    }
}
