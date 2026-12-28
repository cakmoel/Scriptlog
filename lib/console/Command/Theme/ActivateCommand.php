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
 * Activates a theme by title.
 *
 * @category Console
 * @package  Scriptlog\Console\Command\Theme
 * @license  MIT
 * @version  1.0
 */
final class ActivateCommand extends AbstractCommand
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
        return 'Activate a theme';
    }

    public function usage(): string
    {
        return 'theme:activate <title>';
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

        $result = $this->themes->activate($title);

        if (isset($result['success']) && $result['success'] === true) {
            $output->success('Theme activated: ' . $title);

            return ExitCode::SUCCESS;
        }

        $output->error(isset($result['message']) ? (string) $result['message'] : 'Unable to activate theme: ' . $title);

        return ExitCode::FAILURE;
    }
}
