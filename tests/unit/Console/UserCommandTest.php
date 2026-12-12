<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Command\User\ListUsersCommand;
use Scriptlog\Console\Command\User\CreateUserCommand;
use Scriptlog\Console\Command\User\DeleteUserCommand;
use Scriptlog\Console\Command\User\ResetPasswordCommand;
use Scriptlog\Console\Command\User\BanUserCommand;
use Scriptlog\Console\Command\User\AnonymizeUserCommand;
use Scriptlog\Console\Contract\UserWriter;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * Tests for user CLI commands.
 *
 * @category Test
 * @package  Scriptlog\Console
 * @license  MIT
 */
final class UserCommandTest extends TestCase
{
    /**
     * @return void
     */
    public function testListUsersRendersTable(): void
    {
        $writer = $this->fakeWriter();
        $writer->users = array(array('id' => 1, 'login' => 'admin', 'email' => 'a@example.com', 'level' => 'administrator', 'banned' => 0));

        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $command = new ListUsersCommand($writer);
        $code = $command->execute($this->input(array('scriptlog', 'user:list')), new Output($out, $err, false, 1));
        rewind($out);

        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertStringContainsString('admin', stream_get_contents($out));
    }

    /**
     * @return void
     */
    public function testCreateUserReadsPasswordFile(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'pw');
        file_put_contents($file, "secret\n");
        $writer = $this->fakeWriter();

        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $command = new CreateUserCommand($writer);
        $code = $command->execute($this->input(array('scriptlog', 'user:create', '--login=alice', '--email=alice@example.com', '--level=editor', '--fullname=Alice', '--password-file=' . $file)), new Output($out, $err, false, 1));

        @unlink($file);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame('alice', $writer->created['login']);
        $this->assertSame('secret', $writer->created['password']);
    }

    /**
     * @return void
     */
    public function testCreateUserRejectsMissingPassword(): void
    {
        $writer = $this->fakeWriter();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $command = new CreateUserCommand($writer);
        $code = $command->execute($this->input(array('scriptlog', 'user:create', '--login=alice', '--email=alice@example.com', '--level=editor')), new Output($out, $err, false, 1));
        rewind($err);

        $this->assertSame(ExitCode::USAGE, $code);
        $this->assertStringContainsString('password', strtolower(stream_get_contents($err)));
    }

    /**
     * @return void
     */
    public function testDeleteUserDryRunDoesNotDelete(): void
    {
        $writer = $this->fakeWriter();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $command = new DeleteUserCommand($writer);
        $code = $command->execute($this->input(array('scriptlog', 'user:delete', '5', '--dry-run')), new Output($out, $err, false, 1));

        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertNull($writer->deletedId);
    }

    /**
     * @return void
     */
    public function testDeleteUserRequiresId(): void
    {
        $writer = $this->fakeWriter();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $command = new DeleteUserCommand($writer);
        $code = $command->execute($this->input(array('scriptlog', 'user:delete')), new Output($out, $err, false, 1));

        $this->assertSame(ExitCode::USAGE, $code);
    }

    /**
     * @return void
     */
    public function testResetPasswordReadsPasswordFile(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'pw');
        file_put_contents($file, "new-pass\n");
        $writer = $this->fakeWriter();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $command = new ResetPasswordCommand($writer);
        $code = $command->execute($this->input(array('scriptlog', 'user:reset-password', '5', '--password-file=' . $file)), new Output($out, $err, false, 1));
        @unlink($file);

        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame(5, $writer->resetId);
        $this->assertSame('new-pass', $writer->resetPassword);
    }

    /**
     * @return void
     */
    public function testBanUserSetsState(): void
    {
        $writer = $this->fakeWriter();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $command = new BanUserCommand($writer);
        $code = $command->execute($this->input(array('scriptlog', 'user:ban', '5', '--on', '--force')), new Output($out, $err, false, 1));

        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame(5, $writer->banId);
        $this->assertTrue($writer->banState);
    }

    /**
     * @return void
     */
    public function testAnonymizeUserCallsPort(): void
    {
        $writer = $this->fakeWriter();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $command = new AnonymizeUserCommand($writer);
        $code = $command->execute($this->input(array('scriptlog', 'user:anonymize', '7', '--force')), new Output($out, $err, false, 1));

        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame(7, $writer->anonymizedId);
    }

    /**
     * @param array<int,string> $argv
     * @return Input
     */
    private function input(array $argv): Input
    {
        return Input::fromArgv($argv);
    }

    /**
     * @return object
     */
    private function fakeWriter(): object
    {
        return new class implements UserWriter {
            /** @var array<int, array{id:int,login:string,email:string,level:string,banned:int}> */
            public $users = array();
            /** @var array<string,mixed>|null */
            public $created = null;
            /** @var int|null */
            public $deletedId = null;
            /** @var int|null */
            public $resetId = null;
            /** @var string|null */
            public $resetPassword = null;
            /** @var int|null */
            public $banId = null;
            /** @var bool|null */
            public $banState = null;
            /** @var int|null */
            public $anonymizedId = null;

            public function listUsers(string $orderBy = 'ID'): array { return $this->users; }
            public function createUser(string $login, string $email, string $password, string $level, string $fullname): int { $this->created = compact('login','email','password','level','fullname'); return 42; }
            public function resetPassword(int $userId, string $password): void { $this->resetId = $userId; $this->resetPassword = $password; }
            public function banUser(int $userId, bool $banned): void { $this->banId = $userId; $this->banState = $banned; }
            public function deleteUser(int $userId): void { $this->deletedId = $userId; }
            public function anonymizeUser(int $userId): void { $this->anonymizedId = $userId; }
        };
    }
}
