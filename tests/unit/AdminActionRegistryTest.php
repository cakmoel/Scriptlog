<?php
/**
 * AdminActionRegistryTest
 *
 * Covers the lazy command registration added for the frontend bootstrap
 * (plan/DYNAMIC_PATH_OPTIMIZATION_NOV2026.md): the registry now stores class
 * names and instantiates commands only when an admin action is dispatched.
 *
 * Behaviour that must not change:
 *  - an action whose command class is missing is reported as "not registered";
 *  - executing an unregistered action throws RuntimeException;
 *  - a registered instance is reused across execute() calls.
 */

use PHPUnit\Framework\TestCase;
use Scriptlog\Handler\AdminActionCommand;
use Scriptlog\Handler\AdminActionRegistry;

if (!class_exists('AdminActionRegistry')) {
    require_once dirname(__DIR__, 2) . '/lib/handler/AdminActionCommand.php';
    require_once dirname(__DIR__, 2) . '/lib/handler/AdminActionRegistry.php';
}

/**
 * Minimal command used to observe dispatch.
 */
class AdminActionRegistrySpyCommand implements AdminActionCommand
{
    /** @var int Number of times execute() was called. */
    public int $calls = 0;

    /** @var int Number of instantiations. */
    public static int $instances = 0;

    /** @var array|null Last context received. */
    public ?array $context = null;

    public function __construct()
    {
        self::$instances++;
    }

    /**
     * @param array $context
     * @return void
     */
    public function execute(array $context): void
    {
        $this->calls++;
        $this->context = $context;
    }
}

class AdminActionRegistryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!class_exists('AdminActionRegistry')) {
            $this->markTestSkipped('AdminActionRegistry class not available');
        }

        AdminActionRegistrySpyCommand::$instances = 0;
    }

    public function testRegisterAndExecuteEagerCommand(): void
    {
        $registry = new AdminActionRegistry();
        $command = new AdminActionRegistrySpyCommand();

        $registry->register('edit', $command);

        $this->assertTrue($registry->has('edit'));

        $registry->execute('edit', ['id' => 7]);

        $this->assertSame(1, $command->calls);
        $this->assertSame(['id' => 7], $command->context);
    }

    public function testHasReturnsFalseForUnknownAction(): void
    {
        $registry = new AdminActionRegistry();

        $this->assertFalse($registry->has('does-not-exist'));
    }

    public function testRegisterClassDefersInstantiationUntilExecute(): void
    {
        $registry = new AdminActionRegistry();
        $registry->registerClass('create', AdminActionRegistrySpyCommand::class);

        $this->assertSame(0, AdminActionRegistrySpyCommand::$instances, 'registerClass() must not construct the command');
        $this->assertTrue($registry->has('create'));

        $registry->execute('create', ['id' => 1]);

        $this->assertSame(1, AdminActionRegistrySpyCommand::$instances);
    }

    public function testLazilyCreatedCommandIsReused(): void
    {
        $registry = new AdminActionRegistry();
        $registry->registerClass('list', AdminActionRegistrySpyCommand::class);

        $registry->execute('list', []);
        $registry->execute('list', []);

        $this->assertSame(1, AdminActionRegistrySpyCommand::$instances, 'The command must be built once and reused');
    }

    public function testMissingCommandClassIsReportedAsNotRegistered(): void
    {
        $registry = new AdminActionRegistry();
        $registry->registerClass('broken', 'ThisCommandClassDoesNotExist');

        $this->assertFalse(
            $registry->has('broken'),
            'A lazily registered action whose class is missing must behave like the old eager class_exists() guard'
        );
    }

    public function testExecuteThrowsForUnregisteredAction(): void
    {
        $registry = new AdminActionRegistry();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('No command registered for action: nope');

        $registry->execute('nope', []);
    }

    public function testExecuteThrowsForMissingCommandClass(): void
    {
        $registry = new AdminActionRegistry();
        $registry->registerClass('broken', 'ThisCommandClassDoesNotExist');

        $this->expectException(\RuntimeException::class);

        $registry->execute('broken', []);
    }
}
