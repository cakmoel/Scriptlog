<?php

namespace Scriptlog\Console;

defined('SCRIPTLOG') || die('Direct access not permitted');

/**
 * Lazy registry of CLI commands.
 *
 * Descriptions are stored at registration time so --help never instantiates a
 * command, and factories are called only for the command being run.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console
 * @license  MIT
 * @version  1.0
 */
final class CommandRegistry
{
    /** @var array<string, array{description:string,factory:callable}> Command definitions. */
    private $commands = array();

    /**
     * Register a command factory.
     *
     * @param string $name Command name
     * @param string $description One-line description
     * @param callable $factory Factory returning a Command instance
     * @return void
     */
    public function register(string $name, string $description, callable $factory): void
    {
        $this->commands[$name] = array('description' => $description, 'factory' => $factory);
    }

    /**
     * Whether a command is registered.
     *
     * @param string $name Command name
     * @return bool
     */
    public function has(string $name): bool
    {
        return isset($this->commands[$name]);
    }

    /**
     * Build a command instance from its factory.
     *
     * @param string $name Command name
     * @return Command|null
     */
    public function make(string $name): ?Command
    {
        if (!$this->has($name)) {
            return null;
        }

        $command = call_user_func($this->commands[$name]['factory']);

        return $command instanceof Command ? $command : null;
    }

    /**
     * Return all command names and descriptions, sorted by name.
     *
     * @return array<string, string>
     */
    public function all(): array
    {
        $names = array_keys($this->commands);
        sort($names, SORT_STRING);

        $result = array();
        foreach ($names as $name) {
            $result[$name] = $this->commands[$name]['description'];
        }

        return $result;
    }
}
