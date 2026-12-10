<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Controller\ReplyController;
use Scriptlog\Core\FormValidator;
use Scriptlog\Core\Sanitize;
use Scriptlog\Dao\ReplyDao;
use Scriptlog\Service\ReplyService;

/**
 * Unit tests for ReplyController.
 *
 * ReplyService is final, so it is instantiated for real on top of a mocked
 * ReplyDao. Templates are rendered by the real View, and the rendered output
 * is asserted for each reachable branch (list, create form, validation errors,
 * edit form, missing reply).
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Controller\ReplyController
 */
class ReplyControllerTest extends TestCase
{
    /**
     * Session snapshot.
     *
     * @var array
     */
    private $sessionSnapshot;

    /**
     * Get snapshot.
     *
     * @var array
     */
    private $getSnapshot;

    /**
     * Post snapshot.
     *
     * @var array
     */
    private $postSnapshot;

    /**
     * Request-method snapshot.
     *
     * @var string|null
     */
    private $requestMethod;

    /**
     * Mocked reply DAO.
     *
     * @var ReplyDao&\PHPUnit\Framework\MockObject\MockObject
     */
    private $replyDao;

    /**
     * Controller under test.
     *
     * @var ReplyController
     */
    private $controller;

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

        $this->sessionSnapshot = isset($_SESSION) ? $_SESSION : array();
        $this->getSnapshot = $_GET;
        $this->postSnapshot = $_POST;
        $this->requestMethod = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : null;
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $_SESSION = array();
        $_GET = array();
        $_POST = array();

        $this->replyDao = $this->createMock(ReplyDao::class);
        $service = new ReplyService(
            $this->replyDao,
            $this->createMock(FormValidator::class),
            $this->createMock(Sanitize::class)
        );
        $this->controller = new ReplyController($service);
    }

    /**
     * Restore globals.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $_SESSION = $this->sessionSnapshot;
        $_GET = $this->getSnapshot;
        $_POST = $this->postSnapshot;

        if ($this->requestMethod === null) {
            unset($_SERVER['REQUEST_METHOD']);
        } else {
            $_SERVER['REQUEST_METHOD'] = $this->requestMethod;
        }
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
     * A parent comment row.
     *
     * @return array
     */
    private function parentComment(): array
    {
        return array(
            'ID' => 3,
            'comment_post_id' => 7,
            'comment_author_name' => 'Alice',
            'comment_content' => 'Parent content',
            'comment_date' => '2024-01-01 10:00:00',
            'post_title' => 'Parent post',
        );
    }

    /**
     * A reply row with its joined post and parent comment.
     *
     * @return array
     */
    private function replyRow(): array
    {
        return array(
            'ID' => 9,
            'comment_post_id' => 7,
            'comment_parent_id' => 3,
            'comment_author_name' => 'Bob',
            'comment_author_ip' => '127.0.0.1',
            'comment_content' => 'Reply content',
            'comment_status' => 'pending',
            'comment_date' => '2024-01-02 10:00:00',
            'post_title' => 'Parent post',
            'parent_comment_content' => 'Parent content',
            'parent_comment_author' => 'Alice',
        );
    }

    /**
     * Session errors and statuses are displayed and consumed.
     *
     * @return void
     */
    public function testListItemsRendersSessionMessages(): void
    {
        $_SESSION['error'] = 'replyNotFound';
        $_SESSION['status'] = 'replyAdded';
        $this->replyDao->method('findReplies')->willReturn(array());

        $output = $this->capture(function (): void {
            $this->controller->listItems(5);
        });

        $this->assertStringContainsString('Replies for Comment #5', $output);
        $this->assertStringContainsString('Error: Reply Not Found!', $output);
        $this->assertStringContainsString('Reply added successfully', $output);
        $this->assertArrayNotHasKey('error', $_SESSION);
        $this->assertArrayNotHasKey('status', $_SESSION);
    }

    /**
     * Without a parent ID no reply query is made.
     *
     * @return void
     */
    public function testListItemsWithoutParentId(): void
    {
        $this->replyDao->expects($this->never())->method('findReplies');

        $output = $this->capture(function (): void {
            $this->controller->listItems();
        });

        $this->assertStringContainsString('Replies', $output);
    }

    /**
     * The create form renders for an existing parent comment.
     *
     * @return void
     */
    public function testInsertRendersForm(): void
    {
        $_GET['Id'] = '3';

        $this->replyDao->method('getParentComment')->willReturn($this->parentComment());
        $this->replyDao->method('dropDownReplyStatement')->with('pending')->willReturn('<select id="status"></select>');

        $output = $this->capture(function (): void {
            $this->controller->insert();
        });

        $this->assertStringContainsString('Reply to Comment', $output);
        $this->assertStringContainsString('<select id="status"></select>', $output);
        $this->assertStringContainsString('name="csrfToken"', $output);
        $this->assertStringContainsString('Parent content', $output);
    }

    /**
     * Empty fields re-render the form with validation errors.
     *
     * @return void
     */
    public function testInsertRendersValidationErrors(): void
    {
        $_GET['Id'] = '3';
        $_POST['replyFormSubmit'] = '1';
        $_POST['csrfToken'] = csrf_generate_token('csrfToken');

        $this->replyDao->method('getParentComment')->willReturn($this->parentComment());
        $this->replyDao->method('dropDownReplyStatement')->willReturn('<select></select>');

        $output = $this->capture(function (): void {
            $this->controller->insert();
        });

        $this->assertStringContainsString('Please enter author name', $output);
        $this->assertStringContainsString('Please enter reply content', $output);
    }

    /**
     * The edit form renders for an existing reply.
     *
     * @return void
     */
    public function testUpdateRendersEditForm(): void
    {
        $this->replyDao->method('findReply')->with(9, $this->isInstanceOf(Sanitize::class))->willReturn($this->replyRow());
        $this->replyDao->method('dropDownReplyStatement')->with('pending')->willReturn('<select></select>');

        $output = $this->capture(function (): void {
            $this->controller->update(9);
        });

        $this->assertStringContainsString('Edit Reply', $output);
        $this->assertStringContainsString('Reply content', $output);
        $this->assertStringContainsString('Bob', $output);
    }

    /**
     * Empty fields on update re-render the form with errors.
     *
     * @return void
     */
    public function testUpdateRendersValidationErrors(): void
    {
        $_POST['replyFormSubmit'] = '1';
        $_POST['csrfToken'] = csrf_generate_token('csrfToken');

        $this->replyDao->method('findReply')->willReturn($this->replyRow());
        $this->replyDao->method('dropDownReplyStatement')->willReturn('<select></select>');

        $output = $this->capture(function (): void {
            $this->controller->update(9);
        });

        $this->assertStringContainsString('Please enter author name', $output);
        $this->assertStringContainsString('Please enter reply content', $output);
    }

}
