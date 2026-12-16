<?php

namespace Scriptlog\Console\Command\Theme;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\Contract\ThemeGateway;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * @psalm-api
 * Lists registered themes.
 *
 * @category Console
 * @package  Scriptlog\Console\Command\Theme
 * @license  MIT
 * @version  1.0
 */
final class ListCommand extends AbstractCommand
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
        return 'List themes';
    }

    public function usage(): string
    {
        return 'theme:list [--json]';
    }

    /**
     * @return int
     */
    protected function handle(Input $input, Output $output): int
    {
        $items = $this->themes->list();

        if ($input->wantsJson()) {
            $output->json(array(
                'schema' => 'scriptlog-cli/1',
                'command' => 'theme:list',
                'data' => array('items' => $items),
                'errors' => array(),
            ));

            return ExitCode::SUCCESS;
        }

        $table = array();
        foreach ($items as $item) {
            $table[] = array(
                (string) $item['id'],
                (string) $item['title'],
                (string) $item['directory'],
                (string) $item['type'],
                (string) $item['status'],
            );
        }

        $output->table(array('ID', 'Title', 'Directory', 'Type', 'Status'), $table);

        return ExitCode::SUCCESS;
    }
}
