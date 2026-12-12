<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Console\Command\Post\CreatePostCommand;
use Scriptlog\Console\Command\Post\DeletePostCommand;
use Scriptlog\Console\Command\Post\ShowCommand;
use Scriptlog\Console\Command\Post\UpdatePostCommand;
use Scriptlog\Console\Contract\PostWriter;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * Tests for post CLI commands.
 */
final class PostCommandTest extends TestCase
{
    public function testShowRendersJson(): void
    {
        $writer = $this->fakeWriter();
        $writer->post = array('id' => 1, 'title' => 'Hello', 'slug' => 'hello', 'status' => 'publish', 'type' => 'blog', 'author' => 1, 'content' => 'Body');
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new ShowCommand($writer))->execute(Input::fromArgv(array('scriptlog', 'post:show', '1', '--json')), new Output($out, $err, false, 1));
        rewind($out);
        $payload = json_decode(stream_get_contents($out), true);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame('Hello', $payload['data']['title']);
    }

    public function testDeleteRequiresForce(): void
    {
        $writer = $this->fakeWriter();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new DeletePostCommand($writer))->execute(Input::fromArgv(array('scriptlog', 'post:delete', '2')), new Output($out, $err, false, 1));
        $this->assertSame(ExitCode::USAGE, $code);
    }

    public function testDeleteDryRun(): void
    {
        $writer = $this->fakeWriter();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new DeletePostCommand($writer))->execute(Input::fromArgv(array('scriptlog', 'post:delete', '2', '--dry-run')), new Output($out, $err, false, 1));
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertNull($writer->deleted);
    }

    public function testCreateReadsContentFile(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'post');
        file_put_contents($file, "Hello world");
        $writer = $this->fakeWriter();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new CreatePostCommand($writer))->execute(Input::fromArgv(array('scriptlog', 'post:create', '--title=Hi', '--content-file=' . $file, '--json')), new Output($out, $err, false, 1));
        @unlink($file);
        $this->assertSame(ExitCode::SUCCESS, $code);
        $this->assertSame('Hi', $writer->created['title']);
    }

    public function testUpdateRequiresFields(): void
    {
        $writer = $this->fakeWriter();
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        $code = (new UpdatePostCommand($writer))->execute(Input::fromArgv(array('scriptlog', 'post:update', '2')), new Output($out, $err, false, 1));
        $this->assertSame(ExitCode::USAGE, $code);
    }

    private function fakeWriter(): object
    {
        return new class implements PostWriter {
            public $post = null;
            public $created = null;
            public $updated = null;
            public $deleted = null;
            public function find(int $id): ?array { return $this->post; }
            public function create(array $data): int { $this->created = $data; return 99; }
            public function update(int $id, array $data): void { $this->updated = array('id' => $id, 'data' => $data); }
            public function delete(int $id): void { $this->deleted = $id; }
        };
    }
}
