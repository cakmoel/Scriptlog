<?php

namespace Scriptlog\Console;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\Exception\ConsoleException;
use Scriptlog\Console\Exception\UsageException;

/**
 * CLI kernel: parse, resolve, execute, and map failures to exit codes.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console
 * @license  MIT
 * @version  1.0
 */
final class Application
{
    /** @var Output Presenter. */
    private $output;

    /** @var string Application name. */
    private $name;

    /** @var string Application version. */
    private $version;

    /** @var CommandRegistry Command registry. */
    private $commands;

    /**
     * @param Output $output Presenter
     * @param string $name Application name
     * @param string $version Application version
     * @param CommandRegistry|null $commands Command registry
     */
    public function __construct(Output $output, string $name, string $version, ?CommandRegistry $commands = null)
    {
        $this->output = $output;
        $this->name = $name;
        $this->version = $version;
        $this->commands = $commands ?? new CommandRegistry();
    }

    /**
     * Replace the command registry.
     *
     * @param CommandRegistry $registry Command registry
     * @return void
     */
    public function registerCommands(CommandRegistry $registry): void
    {
        $this->commands = $registry;
    }

    /**
     * Run one command.
     *
     * @param array<int, string> $argv Raw argv
     * @return int One of the ExitCode constants
     */
    public function run(array $argv): int
    {
        $input = null;

        try {
            $input = Input::fromArgv($argv);
            $this->validateGlobalOptions($input);

            if ($input->hasOption('version')) {
                $this->output->line($this->name . ' ' . $this->version);

                return ExitCode::SUCCESS;
            }

            $name = $input->command();
            if ($name === 'list') {
                $name = 'help';
            }

            if ($name === '' || $name === 'help' || $input->hasOption('h', 'help')) {
                $requested = $name === 'help' ? (string) $input->argument(0, '') : $name;

                return $this->renderHelp($requested);
            }

            if (!$this->commands->has($name)) {
                return $this->unknownCommand($name);
            }

            $command = $this->commands->make($name);
            if ($command === null) {
                $this->output->error('Command could not be created: ' . $name);

                return ExitCode::FAILURE;
            }

            return $command->execute($input, $this->output);
        } catch (ConsoleException $exception) {
            $this->reportFailure($input, $exception->errorType(), $exception->getMessage());
            $this->output->debug(get_class($exception));

            return $exception->exitCode();
        } catch (\InvalidArgumentException $exception) {
            $this->reportFailure($input, 'usage', $exception->getMessage());

            return ExitCode::USAGE;
        } catch (\Throwable $exception) {
            $this->reportFailure($input, 'runtime', $exception->getMessage());
            $this->output->debug(get_class($exception) . ' at ' . $exception->getFile() . ':' . $exception->getLine());

            return ExitCode::FAILURE;
        }
    }

    /**
     * Report a failure on the stream chosen by the output mode.
     *
     * With --json the failure stays on STDOUT inside the versioned document;
     * otherwise it goes to STDERR so pipelines can separate data from errors.
     *
     * @param Input|null $input Parsed command line, if parsing succeeded
     * @param string $type Stable error type slug
     * @param string $message Human-readable message
     * @return void
     */
    private function reportFailure(?Input $input, string $type, string $message): void
    {
        if ($input !== null && $input->wantsJson()) {
            $this->output->jsonError($input->command(), $type, $message);

            return;
        }

        $this->output->error($message);
    }

    /**
     * Reject conflicting or unknown global output options.
     *
     * @param Input $input Parsed command line
     * @return void
     * @throws UsageException When an output option is invalid
     */
    private function validateGlobalOptions(Input $input): void
    {
        $format = $input->option('format');
        if ($format === null) {
            return;
        }

        // `export --format=<destination>` selects the export format; only the
        // generic output formats are handled as global flags for that command.
        if ($input->command() === 'export' && !in_array($format, array('text', 'plain', 'json'), true)) {
            return;
        }

        if (!in_array($format, array('text', 'plain', 'json'), true)) {
            throw new UsageException("--format must be 'text', 'plain' or 'json'.");
        }

        if ($format !== 'json' && $input->hasOption('json')) {
            throw new UsageException('--json conflicts with --format=' . $format . '.');
        }
    }

    /**
     * Print the command list.
     *
     * @param string $requested Optional command name for command-specific help
     * @return int One of the ExitCode constants
     */
    private function renderHelp(string $requested): int
    {
        if ($requested !== '' && $requested !== 'help' && $this->commands->has($requested)) {
            $command = $this->commands->make($requested);
            if ($command !== null) {
                $this->output->line($command->description());
                $this->output->line('Usage: ' . $command->usage());

                return ExitCode::SUCCESS;
            }
        }

        $this->output->line($this->styleTitle($this->name . ' ' . $this->version));
        $this->output->line();
        $this->output->line('Available commands:');

        $pad = 0;
        foreach (array_keys($this->commands->all()) as $name) {
            $pad = max($pad, strlen($name));
        }
        $pad += 2;

        foreach ($this->commands->all() as $name => $description) {
            $this->output->line('  ' . str_pad($name, $pad) . $description);
        }
        $this->output->line();
        $this->output->line('Global flags: --help, --version, --json, --format=text|plain|json, --no-ansi, --plain, --no-interaction, -q, -v, --dry-run, --force');
        $this->output->line('Exit codes: 0 success, 1 failure, 2 usage, 3 refused, 69 unavailable');

        return ExitCode::SUCCESS;
    }

    /**
     * Report an unknown command with a suggestion.
     *
     * @param string $name Unknown command name
     * @return int One of the ExitCode constants
     */
    private function unknownCommand(string $name): int
    {
        $this->output->error("Unknown command '{$name}'.");

        $best = null;
        $bestDistance = 3;
        foreach (array_keys($this->commands->all()) as $candidate) {
            $distance = levenshtein($name, $candidate);
            if ($distance < $bestDistance) {
                $best = $candidate;
                $bestDistance = $distance;
            }
        }

        if ($best !== null) {
            $this->output->info("Did you mean '{$best}'?");
        }

        return ExitCode::USAGE;
    }

    /**
     * Style the help title when decoration is enabled.
     *
     * @param string $text Title text
     * @return string
     */
    private function styleTitle(string $text): string
    {
        return $this->output->style('bold', $text);
    }
}
