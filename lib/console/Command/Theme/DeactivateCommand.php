<?php

namespace Scriptlog\Console\Command\Theme;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\Contract\ThemeGateway;
use Scriptlog\Console\Exception\UsageException;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * @psalm-api
 * Deactivates a theme by title.
 *
 * @category Console
 * @package  Scriptlog\Console\Command\Theme
 * @license  MIT
 * @version  1.0
 */
final class DeactivateCommand extends AbstractCommand
{
    /** @var ThemeGateway */
    private $themes;

    /**
     * @param ThemeGateway $themes Theme port
     */
    public function __construct(ThemeGateway $themes)
    {
        $this->themes = $themes;
    }

    public function description(): string
    {
        return 'Deactivate a theme';
    }

    public function usage(): string
    {
        return 'theme:deactivate <title>';
    }

    /**
     * @return int
     */
    protected function handle(Input $input, Output $output): int
    {
        $title = $input->argument(0);
        if ($title === null || $title === '') {
            throw new UsageException('A theme title is required.');
        }

        $deactivated = $this->themes->deactivate($title);

        if ($deactivated === true) {
            $output->success('Theme deactivated: ' . $title);

            return ExitCode::SUCCESS;
        }

        $output->error('Theme not found or could not be deactivated: ' . $title);

        return ExitCode::FAILURE;
    }
}
