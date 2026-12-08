<?php
/**
 * Unit tests for ReplyService.
 *
 * Covers reply retrieval delegation, reply creation/update validation
 * and happy paths, reply removal, dropdown lookup and reply counters
 * through mocked DAO dependencies - no database access required.
 *
 * @category Tests
 * @version 1.0
 * @since    1.0
 */

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\AppException;
use Scriptlog\Core\FormValidator;
use Scriptlog\Core\Sanitize;
use Scriptlog\Dao\ReplyDao;
use Scriptlog\Service\ReplyService;

class ReplyServiceTest extends TestCase
{
    /**
     * Mocked ReplyDao instance.
     *
     * @var ReplyDao&\PHPUnit\Framework\MockObject\MockObject
     */
    private $replyDao;

    /**
     * Mocked FormValidator instance.
     *
     * @var FormValidator&\PHPUnit\Framework\MockObject\MockObject
     */
    private $validator;

    /**
     * Mocked Sanitize instance.
     *
     * @var Sanitize&\PHPUnit\Framework\MockObject\MockObject
     */
    private $sanitize;

    /**
     * Service under test.
     *
     * @var ReplyService
     */
    private $service;

    /**
     * Set up a fresh service with mocked collaborators for every test.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (!defined('SCRIPTLOG')) {
            define('SCRIPTLOG', 'test');
        }

        $this->replyDao = $this->createMock(ReplyDao::class);
        $this->validator = $this->createMock(FormValidator::class);
        $this->sanitize = $this->createMock(Sanitize::class);
        $this->service = new ReplyService($this->replyDao, $this->validator, $this->sanitize);
    }

    /**
     * Test that grabReplies() delegates to the DAO with the parent id and order.
     *
     * @return void
     */
    public function testGrabRepliesDelegatesToDao(): void
    {
        $replies = [['ID' => 2, 'comment_parent_id' => 1]];

        $this->replyDao->expects($this->once())
            ->method('findReplies')
            ->with(1, 'ID')
            ->willReturn($replies);

        $this->assertSame($replies, $this->service->grabReplies(1));
    }

    /**
     * Test that grabReply() delegates to the DAO for a single reply.
     *
     * @return void
     */
    public function testGrabReplyDelegatesToDao(): void
    {
        $reply = ['ID' => 2, 'comment_parent_id' => 1];

        $this->replyDao->expects($this->once())
            ->method('findReply')
            ->with(2, $this->sanitize)
            ->willReturn($reply);

        $this->assertSame($reply, $this->service->grabReply(2));
    }

    /**
     * Test that grabParentComment() delegates to the DAO for a parent comment.
     *
     * @return void
     */
    public function testGrabParentCommentDelegatesToDao(): void
    {
        $comment = ['ID' => 1, 'comment_author_name' => 'Parent'];

        $this->replyDao->expects($this->once())
            ->method('getParentComment')
            ->with(1, $this->sanitize)
            ->willReturn($comment);

        $this->assertSame($comment, $this->service->grabParentComment(1));
    }

    /**
     * Test that addReply() creates a pending reply when no status is set.
     *
     * @return void
     */
    public function testAddReplyCreatesReplyWithPendingStatusByDefault(): void
    {
        $this->validator->method('sanitize')->willReturn(true);
        $this->replyDao->expects($this->once())
            ->method('createReply')
            ->willReturn(42);

        $this->service->setPostId(7);
        $this->service->setParentId(3);
        $this->service->setAuthorName('John Doe');
        $this->service->setAuthorIP('127.0.0.1');
        $this->service->setAuthorEmail('john@example.com');
        $this->service->setReplyContent('<p>Hello</p>');
        $this->service->setReplyStatus('');

        $this->assertSame(42, $this->service->addReply());
    }

    /**
     * Test that addReply() throws when the author name is missing.
     *
     * @return void
     */
    public function testAddReplyRequiresAuthorName(): void
    {
        $this->expectException(AppException::class);
        $this->expectExceptionMessage('Author name is required');

        $this->service->setPostId(7);
        $this->service->setParentId(3);
        $this->service->setAuthorName('');
        $this->service->setReplyContent('<p>Hello</p>');
        $this->service->setReplyStatus('pending');

        $this->service->addReply();
    }

    /**
     * Test that addReply() throws when the reply content is missing.
     *
     * @return void
     */
    public function testAddReplyRequiresContent(): void
    {
        $this->expectException(AppException::class);
        $this->expectExceptionMessage('Reply content is required');

        $this->service->setPostId(7);
        $this->service->setParentId(3);
        $this->service->setAuthorName('John Doe');
        $this->service->setReplyContent('');
        $this->service->setReplyStatus('pending');

        $this->service->addReply();
    }

    /**
     * Test that modifyReply() updates an existing reply.
     *
     * @return void
     */
    public function testModifyReplyUpdatesReply(): void
    {
        $this->validator->method('sanitize')->willReturn(true);
        $this->replyDao->expects($this->once())
            ->method('updateReply')
            ->willReturn(true);

        $this->service->setReplyId(9);
        $this->service->setAuthorName('Jane Doe');
        $this->service->setReplyContent('<p>Updated</p>');
        $this->service->setReplyStatus('approved');

        $this->assertTrue($this->service->modifyReply());
    }

    /**
     * Test that modifyReply() throws when the author name is missing.
     *
     * @return void
     */
    public function testModifyReplyRequiresAuthorName(): void
    {
        $this->expectException(AppException::class);
        $this->expectExceptionMessage('Author name is required');

        $this->service->setReplyId(9);
        $this->service->setAuthorName('');
        $this->service->setReplyContent('<p>Updated</p>');
        $this->service->setReplyStatus('approved');

        $this->service->modifyReply();
    }

    /**
     * Test that removeReply() deletes the reply when it exists.
     *
     * @return void
     */
    public function testRemoveReplyDeletesReplyWhenFound(): void
    {
        $this->validator->method('sanitize')->willReturn(true);
        $this->replyDao->expects($this->once())
            ->method('checkReplyId')
            ->with(9, $this->sanitize)
            ->willReturn(true);
        $this->replyDao->expects($this->once())
            ->method('deleteReply')
            ->with(9, $this->sanitize)
            ->willReturn(true);

        $this->service->setReplyId(9);

        $this->assertTrue($this->service->removeReply());
    }

    /**
     * Test that replyStatementDropDown() delegates to the DAO.
     *
     * @return void
     */
    public function testReplyStatementDropDownDelegatesToDao(): void
    {
        $this->replyDao->expects($this->once())
            ->method('dropDownReplyStatement')
            ->with('')
            ->willReturn('pending,approved,spam');

        $this->assertSame('pending,approved,spam', $this->service->replyStatementDropDown(''));
    }

    /**
     * Test that checkReplyExists() delegates to the DAO.
     *
     * @return void
     */
    public function testCheckReplyExistsDelegatesToDao(): void
    {
        $this->replyDao->expects($this->once())
            ->method('checkReplyId')
            ->with(4, $this->sanitize)
            ->willReturn(true);

        $this->assertTrue($this->service->checkReplyExists(4));
    }

    /**
     * Test that totalReplies() delegates to the DAO with counters.
     *
     * @return void
     */
    public function testTotalRepliesDelegatesToDao(): void
    {
        $this->replyDao->expects($this->once())
            ->method('totalReplyRecords')
            ->with(null, null)
            ->willReturn(3);

        $this->assertSame(3, $this->service->totalReplies());
    }
}
