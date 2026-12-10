<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Controller\ImportController;
use Scriptlog\Core\Sanitize;
use Scriptlog\Dao\UserDao;
use Scriptlog\Service\MigrationService;

/**
 * Unit tests for ImportController.
 *
 * MigrationService is final, so a real service is built over a mocked UserDao.
 * Uploaded files are simulated with real temporary files. Covers the import
 * page, every request-validation branch of import()/preview(), a real
 * WordPress preview, and the handled failure paths.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Controller\ImportController
 */
class ImportControllerTest extends TestCase
{
    /**
     * Post snapshot.
     *
     * @var array
     */
    private $postSnapshot;

    /**
     * Files snapshot.
     *
     * @var array
     */
    private $filesSnapshot;

    /**
     * Temporary files created by the test.
     *
     * @var array
     */
    private $tempFiles = array();

    /**
     * Mocked user DAO.
     *
     * @var UserDao&\PHPUnit\Framework\MockObject\MockObject
     */
    private $userDao;

    /**
     * Controller under test.
     *
     * @var ImportController
     */
    private $controller;

    /**
     * Minimal WordPress WXR document.
     *
     * @var string
     */
    private $wxr = '<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0" xmlns:wp="http://wordpress.org/export/1.2/" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:dc="http://purl.org/dc/elements/1.1/">
  <channel>
    <title>Import Blog</title>
    <wp:wxr_version>1.2</wp:wxr_version>
    <item>
      <title>Imported Post</title>
      <content:encoded><![CDATA[<p>Body</p>]]></content:encoded>
      <wp:post_id>201</wp:post_id>
      <wp:post_name>imported-post</wp:post_name>
      <wp:status>publish</wp:status>
      <wp:post_type>post</wp:post_type>
    </item>
  </channel>
</rss>';

    /**
     * Prepare globals and collaborators.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (!defined('SCRIPTLOG')) {
            define('SCRIPTLOG', 'test');
        }

        $this->postSnapshot = $_POST;
        $this->filesSnapshot = $_FILES;

        $_POST = array();
        $_FILES = array();

        $this->userDao = $this->createMock(UserDao::class);
        $service = new MigrationService($this->createMock(Sanitize::class), $this->userDao);
        $this->controller = new ImportController($service);
    }

    /**
     * Restore globals and clean up temporary files.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $_POST = $this->postSnapshot;
        $_FILES = $this->filesSnapshot;

        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        $this->tempFiles = array();
    }

    /**
     * Run a callable and capture its echoed output.
     *
     * @param callable $call Callable to run
     * @return string
     */
    private function capture(callable $call): string
    {
        ob_start();

        try {
            $call();
        } finally {
            $output = ob_get_clean();
        }

        return (string) $output;
    }

    /**
     * Register a simulated upload.
     *
     * @param string $name Client file name
     * @param string $content File content
     * @param int $error Upload error code
     * @return void
     */
    private function upload(string $name, string $content, int $error = UPLOAD_ERR_OK): void
    {
        $dir = is_dir('/tmp/opencode') ? '/tmp/opencode' : sys_get_temp_dir();
        $tmp = tempnam($dir, 'scriptlog-import-');
        file_put_contents($tmp, $content);
        $this->tempFiles[] = $tmp;

        $_FILES['import_file'] = array(
            'name' => $name,
            'tmp_name' => $tmp,
            'size' => strlen($content),
            'error' => $error,
        );
    }

    /**
     * Provide a valid CSRF pair for the controller's checks.
     *
     * @return void
     */
    private function validCsrf(): void
    {
        $_POST['csrf_token'] = 'present';
        $_POST['csrfToken'] = csrf_generate_token('csrfToken');
    }

    /**
     * The import page renders with the author list.
     *
     * @return void
     */
    public function testIndexRendersImportPage(): void
    {
        $this->userDao->method('getUsers')->willReturn(array(
            array('ID' => 1, 'user_fullname' => 'Admin', 'user_login' => 'admin', 'user_level' => 'administrator'),
        ));

        $output = $this->capture(function (): void {
            $this->controller->index();
        });

        $this->assertStringContainsString('Import Content', $output);
        $this->assertStringContainsString('Admin', $output);
    }

    /**
     * The CRUD aliases all render the import page.
     *
     * @return void
     */
    public function testCrudAliasesRenderIndex(): void
    {
        $this->userDao->method('getUsers')->willReturn(array());

        $output = $this->capture(function (): void {
            $this->controller->insert();
            $this->controller->update();
            $this->controller->remove();
        });

        $this->assertGreaterThanOrEqual(3, substr_count($output, 'Import Content'));
    }

    /**
     * A request without the import flag renders the page.
     *
     * @return void
     */
    public function testImportWithoutSubmitRendersIndex(): void
    {
        $this->userDao->method('getUsers')->willReturn(array());

        $output = $this->capture(function (): void {
            $this->controller->import();
        });

        $this->assertStringContainsString('Import Content', $output);
    }

    /**
     * A missing CSRF field is reported.
     *
     * @return void
     */
    public function testImportRejectsMissingCsrfField(): void
    {
        $this->userDao->method('getUsers')->willReturn(array());
        $_POST['importSubmit'] = '1';

        $output = $this->capture(function (): void {
            $this->controller->import();
        });

        $this->assertStringContainsString('Invalid security token', $output);
    }

    /**
     * An invalid CSRF token is reported.
     *
     * @return void
     */
    public function testImportRejectsInvalidCsrfToken(): void
    {
        $this->userDao->method('getUsers')->willReturn(array());
        $_POST['importSubmit'] = '1';
        $_POST['csrf_token'] = 'present';

        $output = $this->capture(function (): void {
            $this->controller->import();
        });

        $this->assertStringContainsString('Invalid security token', $output);
    }

    /**
     * A missing source is reported.
     *
     * @return void
     */
    public function testImportRejectsMissingSource(): void
    {
        $this->userDao->method('getUsers')->willReturn(array());
        $_POST['importSubmit'] = '1';
        $this->validCsrf();

        $output = $this->capture(function (): void {
            $this->controller->import();
        });

        $this->assertStringContainsString('Please select a source platform', $output);
    }

    /**
     * An unknown source is reported.
     *
     * @return void
     */
    public function testImportRejectsUnknownSource(): void
    {
        $this->userDao->method('getUsers')->willReturn(array());
        $_POST['importSubmit'] = '1';
        $this->validCsrf();
        $_POST['source'] = 'medium';

        $output = $this->capture(function (): void {
            $this->controller->import();
        });

        $this->assertStringContainsString('Invalid source platform', $output);
    }

    /**
     * A missing upload is reported.
     *
     * @return void
     */
    public function testImportRejectsMissingUpload(): void
    {
        $this->userDao->method('getUsers')->willReturn(array());
        $_POST['importSubmit'] = '1';
        $this->validCsrf();
        $_POST['source'] = 'wordpress';

        $output = $this->capture(function (): void {
            $this->controller->import();
        });

        $this->assertStringContainsString('Please upload a valid import file', $output);
    }

    /**
     * An unsupported extension is reported.
     *
     * @return void
     */
    public function testImportRejectsInvalidExtension(): void
    {
        $this->userDao->method('getUsers')->willReturn(array());
        $_POST['importSubmit'] = '1';
        $this->validCsrf();
        $_POST['source'] = 'wordpress';
        $this->upload('import.txt', 'content');

        $output = $this->capture(function (): void {
            $this->controller->import();
        });

        $this->assertStringContainsString('Invalid file type', $output);
    }

    /**
     * An empty upload is reported.
     *
     * @return void
     */
    public function testImportRejectsEmptyFile(): void
    {
        $this->userDao->method('getUsers')->willReturn(array());
        $_POST['importSubmit'] = '1';
        $this->validCsrf();
        $_POST['source'] = 'wordpress';
        $this->upload('import.xml', '');

        $output = $this->capture(function (): void {
            $this->controller->import();
        });

        $this->assertStringContainsString('empty or could not be read', $output);
    }

    /**
     * A real import without a database is caught and reported.
     *
     * @return void
     */
    public function testImportReportsRuntimeFailure(): void
    {
        $this->userDao->method('getUsers')->willReturn(array());
        $_POST['importSubmit'] = '1';
        $this->validCsrf();
        $_POST['source'] = 'wordpress';
        $_POST['author_id'] = '1';
        $this->upload('import.xml', $this->wxr);

        $output = $this->capture(function (): void {
            $this->controller->import();
        });

        $this->assertStringContainsString('Import completed successfully', $output);
        $this->assertStringContainsString('Error importing post', $output);
    }

    /**
     * A request without the preview flag renders the import page.
     *
     * @return void
     */
    public function testPreviewWithoutSubmitRendersIndex(): void
    {
        $this->userDao->method('getUsers')->willReturn(array());

        $output = $this->capture(function (): void {
            $this->controller->preview();
        });

        $this->assertStringContainsString('Import Content', $output);
    }

    /**
     * A preview request without CSRF is rejected.
     *
     * @return void
     */
    public function testPreviewRejectsMissingCsrf(): void
    {
        $this->userDao->method('getUsers')->willReturn(array());
        $_POST['previewSubmit'] = '1';

        $output = $this->capture(function (): void {
            $this->controller->preview();
        });

        $this->assertStringContainsString('Invalid security token', $output);
    }

    /**
     * A preview request without a source is rejected.
     *
     * @return void
     */
    public function testPreviewRejectsMissingSource(): void
    {
        $this->userDao->method('getUsers')->willReturn(array());
        $_POST['previewSubmit'] = '1';
        $this->validCsrf();

        $output = $this->capture(function (): void {
            $this->controller->preview();
        });

        $this->assertStringContainsString('Please select a source platform', $output);
    }

    /**
     * A preview request without an upload is rejected.
     *
     * @return void
     */
    public function testPreviewRejectsMissingUpload(): void
    {
        $this->userDao->method('getUsers')->willReturn(array());
        $_POST['previewSubmit'] = '1';
        $this->validCsrf();
        $_POST['source'] = 'wordpress';

        $output = $this->capture(function (): void {
            $this->controller->preview();
        });

        $this->assertStringContainsString('Please upload a valid import file', $output);
    }

    /**
     * A real WordPress preview renders the preview view.
     *
     * @return void
     */
    public function testPreviewRendersPreviewView(): void
    {
        $_POST['previewSubmit'] = '1';
        $this->validCsrf();
        $_POST['source'] = 'wordpress';
        $this->upload('import.xml', $this->wxr);

        $output = $this->capture(function (): void {
            $this->controller->preview();
        });

        $this->assertStringContainsString('Import Preview', $output);
        $this->assertStringContainsString('Import Blog', $output);
        $this->assertStringContainsString('Wordpress', $output);
    }

    /**
     * A preview of an unknown source reports the parser error.
     *
     * @return void
     */
    public function testPreviewReportsServiceFailure(): void
    {
        $this->userDao->method('getUsers')->willReturn(array());
        $_POST['previewSubmit'] = '1';
        $this->validCsrf();
        $_POST['source'] = 'medium';
        $this->upload('import.xml', '<rss/>');

        $output = $this->capture(function (): void {
            $this->controller->preview();
        });

        $this->assertStringContainsString('Unknown source', $output);
    }
}
