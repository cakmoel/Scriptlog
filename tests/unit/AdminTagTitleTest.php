<?php
/**
 * AdminTagTitleTest
 *
 * Unit tests for admin_tag_title() (lib/utility/admin-tag-title.php), the
 * admin page-title builder. Every switch branch is driven, including the
 * privilege-dependent "users" branch and the default branch's path-traversal,
 * stream-wrapper and unknown-page guards. The default branch calls
 * http_response_code(), which cannot run after PHPUnit output in CLI, so it is
 * exercised in a child process.
 *
 * @category Tests
 */

use PHPUnit\Framework\TestCase;

class AdminTagTitleTest extends TestCase
{
    /**
     * Drop the session value set by the privilege test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        unset($_SESSION['scriptlog_session_level']);
    }

    /**
     * Assert a title contains the label and the standard suffix.
     *
     * @param string $expectedLabel Human-readable label
     * @param string $value         Route key
     * @return void
     */
    private function assertTitled(string $expectedLabel, string $value): void
    {
        $title = admin_tag_title($value);

        $this->assertStringContainsString($expectedLabel, $title);
        $this->assertStringContainsString(APP_TITLE, $title);
        $this->assertStringContainsString(APP_CODENAME, $title);
        $this->assertStringContainsString('&raquo;', $title);
    }

    /**
     * Every plain route key renders ucfirst(key) with the site suffix.
     *
     * @return void
     */
    public function testPlainRouteKeys(): void
    {
        foreach (array('posts', 'medialib', 'comments', 'downloads', 'menu', 'pages',
            'plugins', 'import', 'export', 'templates', 'languages',
            'translations', 'dashboard') as $key) {
            $this->assertTitled(ucfirst($key), $key);
        }
    }

    /**
     * Keys whose label differs from the route key.
     *
     * @return void
     */
    public function testRelabelledRouteKeys(): void
    {
        $this->assertTitled('Privacy settings', 'privacy');
        $this->assertTitled('Privacy policy', 'privacy-policy');
        $this->assertTitled('Categories', 'topics');
        $this->assertTitled('General settings', 'option-general');
        $this->assertTitled('Permalink settings', 'option-permalink');
        $this->assertTitled('Reading settings', 'option-reading');
        $this->assertTitled('Timezone settings', 'option-timezone');
        $this->assertTitled('Membership settings', 'option-memberships');
        $this->assertTitled('Language configuration', 'option-language');
        $this->assertTitled('Mail settings', 'option-mail');
        $this->assertTitled('Download settings', 'option-downloads');
        $this->assertTitled('API settings', 'option-api');
    }

    /**
     * Administrators see "Users"; everyone else sees "Profile".
     *
     * @return void
     */
    public function testUsersTitleDependsOnPrivilege(): void
    {
        $_SESSION['scriptlog_session_level'] = 'administrator';
        $this->assertTitled('Users', 'users');

        $_SESSION['scriptlog_session_level'] = 'editor';
        $this->assertTitled('Profile', 'users');
    }

    /**
     * Path-traversal and stream-wrapper input is rejected in the default
     * branch, and unknown keys get a 404 title.
     *
     * @return void
     */
    public function testDefaultBranchGuards(): void
    {
        $values = array('../etc/passwd', 'foo..bar', 'file:///etc/passwd',
            'php://filter', 'zip://archive', 'does-not-exist', '');

        $probe = tempnam(sys_get_temp_dir(), 'tagtitle');
        file_put_contents($probe, '<?php
require ' . var_export(dirname(__DIR__) . '/bootstrap.php', true) . ';
// http_response_code() warns in CLI because the bootstrap has already sent
// headers; the returned strings still contain the intended labels.
error_reporting(0);
ini_set("display_errors", "0");
$out = array();
foreach (' . var_export($values, true) . ' as $value) {
    $out[$value] = admin_tag_title($value);
}
echo json_encode($out);
');

        $output = array();
        $exitCode = 0;
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($probe) . ' 2>&1', $output, $exitCode);
        unlink($probe);

        $raw = trim(implode("\n", $output));
        $this->assertSame(0, $exitCode, $raw);
        $result = json_decode($raw, true);
        $this->assertIsArray($result, 'Unexpected probe output: ' . $raw);

        $this->assertStringContainsString('Bad Request', $result['../etc/passwd']);
        $this->assertStringContainsString('Bad Request', $result['foo..bar']);
        $this->assertStringContainsString('Bad Request', $result['file:///etc/passwd']);
        $this->assertStringContainsString('Method Not Allowed', $result['php://filter']);
        $this->assertStringContainsString('Method Not Allowed', $result['zip://archive']);
        $this->assertStringContainsString('Page Not Found', $result['does-not-exist']);
        $this->assertStringContainsString('Page Not Found', $result['']);
    }
}
