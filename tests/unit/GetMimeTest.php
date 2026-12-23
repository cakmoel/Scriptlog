<?php
/**
 * GetMimeTest
 *
 * Unit tests for get_mime() (lib/utility/get-mime.php): real file inspection
 * in mode 0 and the extension map in mode 1.
 *
 * @category Tests
 */

use PHPUnit\Framework\TestCase;

class GetMimeTest extends TestCase
{
    /**
     * Temporary files created by the test.
     *
     * @var array
     */
    private $files = array();

    /**
     * Remove temporary files.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    /**
     * Write a temporary file.
     *
     * @param string $name     Filename
     * @param string $contents Contents
     * @return string Path
     */
    private function writeFile($name, $contents)
    {
        $path = sys_get_temp_dir() . '/' . uniqid('mime_', true) . '_' . $name;
        file_put_contents($path, $contents);
        $this->files[] = $path;

        return $path;
    }

    /**
     * Mode 0 inspects the real file content.
     *
     * @return void
     */
    public function testModeZeroInspectsFile(): void
    {
        $jpeg = $this->writeFile('photo.jpg', "\xFF\xD8\xFF\xE0" . str_repeat("\x00", 64));

        $this->assertSame('image/jpeg', get_mime($jpeg));
    }

    /**
     * Mode 1 maps the extension without touching the filesystem.
     *
     * @return void
     */
    public function testModeOneMapsExtensions(): void
    {
        $this->assertSame('image/png', get_mime('picture.png', 1));
        $this->assertSame('image/jpeg', get_mime('picture.jpeg', 1));
        $this->assertSame('application/pdf', get_mime('document.pdf', 1));
        $this->assertSame('video/mp4', get_mime('clip.mp4', 1));
        $this->assertSame('application/vnd.oasis.opendocument.text', get_mime('notes.odt', 1));
    }

    /**
     * Unknown or missing extensions fall back to the binary stream type.
     *
     * @return void
     */
    public function testModeOneFallsBack(): void
    {
        $this->assertSame('application/octet-stream', get_mime('file.unknown', 1));
        $this->assertSame('application/octet-stream', get_mime('no-extension', 1));
    }
}
