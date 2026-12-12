<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Adapter\ServiceUserWriter;
use Scriptlog\Service\UserService;

/**
 * Tests for the UserService CLI adapter.
 *
 * @category Test
 * @package  Scriptlog\Console
 * @license  MIT
 */
final class ServiceUserWriterTest extends TestCase
{
    /**
     * @return void
     */
    public function testListUsersMapsRows(): void
    {
        $service = $this->createMock(UserService::class);
        $service->expects($this->once())
            ->method('grabUsers')
            ->with('ID')
            ->willReturn(array(
                array('ID' => 1, 'user_login' => 'admin', 'user_email' => 'a@example.com', 'user_level' => 'administrator', 'user_banned' => 0),
            ));

        $writer = new ServiceUserWriter($service);
        $rows = $writer->listUsers('ID');

        $this->assertCount(1, $rows);
        $this->assertSame('admin', $rows[0]['login']);
        $this->assertSame('administrator', $rows[0]['level']);
    }

    /**
     * @return void
     */
    public function testCreateUserCallsSettersAndAdd(): void
    {
        $service = $this->createMock(UserService::class);
        $service->expects($this->once())->method('setUserLogin')->with('alice');
        $service->expects($this->once())->method('setUserEmail')->with('alice@example.com');
        $service->expects($this->once())->method('setUserPass')->with('secret');
        $service->expects($this->once())->method('setUserLevel')->with('editor');
        $service->expects($this->once())->method('setUserFullname')->with('Alice');
        $service->expects($this->once())->method('addUser')->willReturn(42);

        $writer = new ServiceUserWriter($service);
        $this->assertSame(42, $writer->createUser('alice', 'alice@example.com', 'secret', 'editor', 'Alice'));
    }

    /**
     * @return void
     */
    public function testResetPasswordUsesModifyUser(): void
    {
        $service = $this->createMock(UserService::class);
        $service->expects($this->once())->method('setUserId')->with(5);
        $service->expects($this->once())->method('setUserPass')->with('new-pass');
        $service->expects($this->once())->method('modifyUser');

        $writer = new ServiceUserWriter($service);
        $writer->resetPassword(5, 'new-pass');
    }

    /**
     * @return void
     */
    public function testBanUserSetsFlag(): void
    {
        $service = $this->createMock(UserService::class);
        $service->expects($this->once())->method('setUserId')->with(5);
        $service->expects($this->once())->method('setUserBanned')->with(1);
        $service->expects($this->once())->method('modifyUser');

        $writer = new ServiceUserWriter($service);
        $writer->banUser(5, true);
    }

    /**
     * @return void
     */
    public function testDeleteUserCallsRemove(): void
    {
        $service = $this->createMock(UserService::class);
        $service->expects($this->once())->method('setUserId')->with(9);
        $service->expects($this->once())->method('removeUser');

        $writer = new ServiceUserWriter($service);
        $writer->deleteUser(9);
    }

    /**
     * @return void
     */
    public function testAnonymizeUserCallsRemoveWithAnonymization(): void
    {
        $service = $this->createMock(UserService::class);
        $service->expects($this->once())->method('removeUserWithAnonymization')->with(9, null);

        $writer = new ServiceUserWriter($service);
        $writer->anonymizeUser(9);
    }
}
