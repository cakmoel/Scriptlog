<?php

namespace Scriptlog\Console\Command\Lang;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\Contract\LanguageGateway;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * @psalm-api
 * Lists active languages.
 *
 * @category Console
 * @package  Scriptlog\Console\Command\Lang
 * @license  MIT
 * @version  1.0
 */
final class ListCommand extends AbstractCommand
{
    /** @var LanguageGateway */
    private $languages;

    /**
     * @param LanguageGateway $languages Language port
     */
    public function __construct(LanguageGateway $languages)
    {
        $this->languages = $languages;
    }

    public function description(): string
    {
        return 'List languages';
    }

    public function usage(): string
    {
        return 'lang:list [--json]';
    }

    /**
     * @return int
     */
    protected function handle(Input $input, Output $output): int
    {
        $items = $this->languages->list();

        if ($input->wantsJson()) {
            $output->json(array(
                'schema' => 'scriptlog-cli/1',
                'command' => 'lang:list',
                'data' => array('items' => $items),
                'errors' => array(),
            ));

            return ExitCode::SUCCESS;
        }

        $table = array();
        foreach ($items as $item) {
            $table[] = array(
                (string) $item['code'],
                (string) $item['name'],
                (string) $item['native'],
                (string) $item['direction'],
                (string) $item['is_default'],
                (string) $item['is_active'],
            );
        }

        $output->table(array('Code', 'Name', 'Native', 'Direction', 'Default', 'Active'), $table);

        return ExitCode::SUCCESS;
    }
}
