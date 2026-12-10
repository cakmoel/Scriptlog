<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\AppException;
use Scriptlog\Core\FormValidator;
use Scriptlog\Core\Sanitize;
use Scriptlog\Dao\ReplyDao;
use Scriptlog\Service\ReplyService;

/**
 * Unit tests for ReplyService.
 *
 * Covers DAO delegation, reply creation defaults, and validation failures.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Service\ReplyService
 */
class ReplyServiceRegressionTest extends TestCase
{
    /**
     * Mocked reply DAO.
     *
     * @var ReplyDao&\PHPUnit\Framework\MockObject\MockObject
     */
    private $replyDao;

    /**
     * Mocked form validator.
     *
     * @var FormValidator&\PHPUnit\Framework\MockObject\MockObject
     */
    private $validator;

    /**
     * Mocked sanitizer.
     *
     * @var Sanitize&\PHPUnit\Framework\MockObject\MockObject
     */
    private $sanitizer;

    /**
     * Service under test.
     *
     * @var ReplyService
     */
    private $service;

    /**
     * Build the service with mocked collaborators.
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
        $this->sanitizer = $this->createMock(Sanitize::class);

        $this->service = new ReplyService($this->replyDao, $this->validator, $this->sanitizer);
    }

    /**
     * grabReplies() forwards the parent ID and sort column to the DAO.
     *
     * @return void
     */
    public function testGrabRepliesDelegatesToDao(): void
    {
        $rows = array(array('ID' => 1), array('ID' => 2));

        $this->replyDao->expects($this->once())
            ->method('findReplies')
            ->with(7, 'ID')
            ->willReturn($rows);

        $this->assertSame($rows, $this->service->grabReplies(7));
    }

    /**
     * grabReply() passes the injected sanitizer to the DAO.
     *
     * @return void
     */
    public function testGrabReplyPassesSanitizerToDao(): void
    {
        $this->replyDao->expects($this->once())
            ->method('findReply')
            ->with(3, $this->sanitizer)
            ->willReturn(array('ID' => 3));

        $this->assertSame(array('ID' => 3), $this->service->grabReply(3));
    }

    /**
     * grabParentComment() delegates to the DAO with the sanitizer.
     *
     * @return void
     */
    public function testGrabParentCommentDelegatesToDao(): void
    {
        $this->replyDao->expects($this->once())
            ->method('getParentComment')
            ->with(11, $this->sanitizer)
            ->willReturn(array('ID' => 11));

        $this->assertSame(array('ID' => 11), $this->service->grabParentComment(11));
    }

    /**
     * addReply() persists a pending reply by default and returns the new ID.
     *
     * @return void
     */
    public function testAddReplyPersistsPendingReplyAndReturnsId(): void
    {
        $this->service->setPostId(5);
        $this->service->setParentId(2);
        $this->service->setAuthorName('Alice');
        $this->service->setAuthorIP('127.0.0.1');
        $this->service->setAuthorEmail('alice@example.com');
        $this->service->setReplyContent('Hello there');

        $this->replyDao->expects($this->once())
            ->method('createReply')
            ->with($this->callback(function (array $bind): bool {
                return $bind['comment_post_id'] === 5
                    && $bind['comment_parent_id'] === 2
                    && $bind['comment_author_name'] === 'Alice'
                    && $bind['comment_author_ip'] === '127.0.0.1'
                    && $bind['comment_author_email'] === 'alice@example.com'
                    && $bind['comment_status'] === 'pending'
                    && strpos($bind['comment_content'], 'Hello there') !== false;
            }))
            ->willReturn(21);

        $this->assertSame(21, $this->service->addReply());
    }

    /**
     * addReply() keeps an explicitly provided status.
     *
     * @return void
     */
    public function testAddReplyKeepsExplicitStatus(): void
    {
        $this->service->setAuthorName('Bob');
        $this->service->setReplyContent('Approved reply');
        $this->service->setReplyStatus('approved');

        $this->replyDao->expects($this->once())
            ->method('createReply')
            ->with($this->callback(function (array $bind): bool {
                return $bind['comment_status'] === 'approved';
            }))
            ->willReturn(22);

        $this->assertSame(22, $this->service->addReply());
    }

    /**
     * addReply() rejects an empty author name.
     *
     * @return void
     */
    public function testAddReplyThrowsWhenAuthorNameMissing(): void
    {
        $this->service->setReplyContent('Content without author');

        $this->expectException(AppException::class);

        $this->service->addReply();
    }

    /**
     * addReply() rejects empty content.
     *
     * @return void
     */
    public function testAddReplyThrowsWhenContentMissing(): void
    {
        $this->service->setAuthorName('Alice');

        $this->expectException(AppException::class);

        $this->service->addReply();
    }

    /**
     * modifyReply() forwards the update payload to the DAO.
     *
     * @return void
     */
    public function testModifyReplyDelegatesToDao(): void
    {
        $this->service->setReplyId(9);
        $this->service->setAuthorName('Carol');
        $this->service->setReplyContent('Edited reply');
        $this->service->setReplyStatus('approved');

        $this->replyDao->expects($this->once())
            ->method('updateReply')
            ->with(
                $this->sanitizer,
                $this->callback(function (array $bind): bool {
                    return $bind['comment_author_name'] === 'Carol'
                        && $bind['comment_status'] === 'approved'
                        && strpos($bind['comment_content'], 'Edited reply') !== false;
                }),
                9
            )
            ->willReturn(true);

        $this->assertTrue($this->service->modifyReply());
    }

    /**
     * modifyReply() rejects an empty author name.
     *
     * @return void
     */
    public function testModifyReplyThrowsWhenAuthorNameMissing(): void
    {
        $this->service->setReplyContent('Only content');

        $this->expectException(AppException::class);

        $this->service->modifyReply();
    }

    /**
     * modifyReply() rejects empty content.
     *
     * @return void
     */
    public function testModifyReplyThrowsWhenContentMissing(): void
    {
        $this->service->setAuthorName('Carol');

        $this->expectException(AppException::class);

        $this->service->modifyReply();
    }

    /**
     * removeReply() deletes an existing reply.
     *
     * @return void
     */
    public function testRemoveReplyDeletesExistingReply(): void
    {
        $this->service->setReplyId(4);

        $this->replyDao->expects($this->once())
            ->method('checkReplyId')
            ->with(4, $this->sanitizer)
            ->willReturn(true);

        $this->replyDao->expects($this->once())
            ->method('deleteReply')
            ->with(4, $this->sanitizer)
            ->willReturn(true);

        $this->assertTrue($this->service->removeReply());
    }

    /**
     * replyStatementDropDown() delegates to the DAO.
     *
     * @return void
     */
    public function testReplyStatementDropDownDelegatesToDao(): void
    {
        $this->replyDao->expects($this->once())
            ->method('dropDownReplyStatement')
            ->with('approved')
            ->willReturn('<select></select>');

        $this->assertSame('<select></select>', $this->service->replyStatementDropDown('approved'));
    }

    /**
     * checkReplyExists() delegates to the DAO.
     *
     * @return void
     */
    public function testCheckReplyExistsDelegatesToDao(): void
    {
        $this->replyDao->expects($this->once())
            ->method('checkReplyId')
            ->with(8, $this->sanitizer)
            ->willReturn(false);

        $this->assertFalse($this->service->checkReplyExists(8));
    }

    /**
     * totalReplies() forwards its filters to the DAO.
     *
     * @return void
     */
    public function testTotalRepliesDelegatesToDao(): void
    {
        $this->replyDao->expects($this->once())
            ->method('totalReplyRecords')
            ->with(null, 5)
            ->willReturn(3);

        $this->assertSame(3, $this->service->totalReplies(null, 5));
    }
}
