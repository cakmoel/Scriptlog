<?php

namespace Scriptlog\Console;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\Exception\ConsoleException;
use Scriptlog\Console\Guard\ConfirmationGuard;
use Scriptlog\Console\Guard\GuardInterface;

/**
 * Template Method base class for all commands.
 *
 * The lifecycle (guards, timing, exception mapping) is fixed; subclasses only
 * implement handle(). GuardFactory attaches the whole chain: read-only commands
 * receive SAPI and audit guards, while mutating commands add environment,
 * permission, dry-run and (when destructive) confirmation guards.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console
 * @license  MIT
 * @version  1.0
 */
abstract class AbstractCommand implements Command
{
    /** @var array<int, GuardInterface> Safety guards. */
    private $guards = array();

    /**
     * Add safety guards to this command.
     *
     * @param GuardInterface ...$guards Guards in execution order
     * @return void
     */
    public function setGuards(GuardInterface ...$guards): void
    {
        $this->guards = $guards;
    }

    /**
     * Run the fixed command lifecycle.
     *
     * @param Input $input Parsed command line
     * @param Output $output Presenter
     * @return int One of the ExitCode constants
     */
    final public function execute(Input $input, Output $output): int
    {
        $started = microtime(true);

        try {
            foreach ($this->guards as $guard) {
                if ($guard instanceof Guard\AuditGuard) {
                    continue;
                }
                if (!$guard->passes($input, $output)) {
                    $code = $guard->exitCode();
                    $this->recordAudit($input, $code);
                    return $code;
                }
            }

            $code = $this->handle($input, $output);
        } catch (ConsoleException $exception) {
            $this->reportFailure($input, $output, $exception->errorType(), $exception->getMessage());
            $code = $exception->exitCode();
        } catch (\InvalidArgumentException $exception) {
            $this->reportFailure($input, $output, 'usage', $exception->getMessage());
            $code = ExitCode::USAGE;
        } catch (\Throwable $exception) {
            $this->reportFailure($input, $output, 'runtime', $exception->getMessage());
            $output->debug(get_class($exception) . ' at ' . $exception->getFile() . ':' . $exception->getLine());
            $output->debug($exception->getTraceAsString());
            $code = ExitCode::FAILURE;
        } finally {
            $output->debug(sprintf('Finished in %.3fs', microtime(true) - $started));
        }

        $this->recordAudit($input, $code);

        return $code;
    }

    /**
     * Whether a destructive action was explicitly confirmed.
     *
     * Returns true for --force or when an attached ConfirmationGuard accepted
     * an interactive "yes". Without a guard, only --force confirms the action.
     *
     * @param Input $input Parsed command line
     * @return bool
     */
    protected function isConfirmed(Input $input): bool
    {
        if ($input->hasOption('force')) {
            return true;
        }

        foreach ($this->guards as $guard) {
            if ($guard instanceof ConfirmationGuard && $guard->hasConfirmed()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Record audit events after command execution.
     *
     * @param Input $input Parsed command line
     * @param int $exitCode Exit code
     * @return void
     */
    private function recordAudit(Input $input, int $exitCode): void
    {
        foreach ($this->guards as $guard) {
            if ($guard instanceof Guard\AuditGuard) {
                try {
                    $guard->record($input, $exitCode);
                } catch (\Throwable $exception) {
                    // Audit logging must not mask the command result.
                }
            }
        }
    }

    /**
     * Report a failure on the stream chosen by the output mode.
     *
     * @param Input $input Parsed command line
     * @param Output $output Presenter
     * @param string $type Stable error type slug
     * @param string $message Human-readable message
     * @return void
     */
    private function reportFailure(Input $input, Output $output, string $type, string $message): void
    {
        if ($input->wantsJson()) {
            $output->jsonError($input->command(), $type, $message);

            return;
        }

        $output->error($message);
    }

    /**
     * Command-specific work.
     *
     * @param Input $input Parsed command line
     * @param Output $output Presenter
     * @return int One of the ExitCode constants
     */
    abstract protected function handle(Input $input, Output $output): int;
}
