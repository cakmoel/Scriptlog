<?php

namespace Scriptlog\Console\Command\Translations;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\Contract\TranslationGateway;
use Scriptlog\Console\Exception\UsageException;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * @psalm-api
 * Exports translations for a language as JSON.
 *
 * @category Console
 * @package  Scriptlog\Console\Command\Translations
 * @license  MIT
 * @version  1.0
 */
final class ExportCommand extends AbstractCommand
{
    /** @var TranslationGateway */
    private $translations;

    /**
     * @param TranslationGateway $translations Translation port
     */
    public function __construct(TranslationGateway $translations)
    {
        $this->translations = $translations;
    }

    public function description(): string
    {
        return 'Export translations for a language';
    }

    public function usage(): string
    {
        return 'translations:export <code> [--output=] [--json]';
    }

    /**
     * @return int
     */
    protected function handle(Input $input, Output $output): int
    {
        $code = $input->argument(0);
        if ($code === null || $code === '') {
            throw new UsageException('A language code is required.');
        }

        $data = $this->translations->export($code);

        if ($input->wantsJson()) {
            $output->json(array(
                'schema' => 'scriptlog-cli/1',
                'command' => 'translations:export',
                'data' => array('code' => $code, 'translations' => $data),
                'errors' => array(),
            ));

            return ExitCode::SUCCESS;
        }

        $output->success('Exported ' . count($data) . ' translation(s) for ' . $code);
        foreach ($data as $key => $value) {
            $output->line('  ' . $key . ' = ' . $value);
        }

        return ExitCode::SUCCESS;
    }
}
