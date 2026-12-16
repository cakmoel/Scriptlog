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
 * Imports translations for a language from a JSON file.
 *
 * @category Console
 * @package  Scriptlog\Console\Command\Translations
 * @license  MIT
 * @version  1.0
 */
final class ImportCommand extends AbstractCommand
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
        return 'Import translations for a language';
    }

    public function usage(): string
    {
        return 'translations:import <code> <file> [--dry-run] [--json]';
    }

    /**
     * @return int
     */
    protected function handle(Input $input, Output $output): int
    {
        $code = $input->argument(0);
        $file = $input->argument(1);
        if ($code === null || $code === '' || $file === null || $file === '') {
            throw new UsageException('A language code and a JSON file are required.');
        }

        if (!is_file($file)) {
            throw new UsageException('Translation file not found: ' . $file);
        }

        $content = file_get_contents($file);
        if ($content === false) {
            throw new UsageException('Unable to read translation file: ' . $file);
        }

        $translations = json_decode($content, true);
        if (!is_array($translations)) {
            throw new UsageException('Invalid JSON in translation file: ' . $file);
        }

        $dryRun = $input->hasOption('dry-run');
        $count = $dryRun ? count($translations) : $this->translations->import($code, $translations);

        if ($input->wantsJson()) {
            $output->json(array(
                'schema' => 'scriptlog-cli/1',
                'command' => 'translations:import',
                'data' => array('code' => $code, 'file' => $file, 'dry_run' => $dryRun, 'imported' => $count),
                'errors' => array(),
            ));

            return ExitCode::SUCCESS;
        }

        $verb = $dryRun ? 'Would import' : 'Imported';
        $output->success($verb . ' ' . $count . ' translation(s) for ' . $code);

        return ExitCode::SUCCESS;
    }
}
