<?php

namespace Scriptlog\Console\Command\Translations;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\Contract\TranslationGateway;
use Scriptlog\Console\Exception\ConsoleException;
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
        return 'translations:export <code> [--output=PATH] [--json]';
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

        $outputPath = $input->option('output');
        $data = $this->translations->export($code);

        if ($outputPath !== null && $outputPath !== '') {
            $path = $this->safeOutputPath($outputPath);
            $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if (!is_string($json)) {
                throw new ConsoleException('Failed to encode translations as JSON.');
            }
            $payload = $json . PHP_EOL;
            if (@file_put_contents($path, $payload, LOCK_EX) === false) {
                throw new ConsoleException('Failed to write translations file: ' . $path);
            }

            if ($input->wantsJson()) {
                $output->json(array(
                    'schema' => 'scriptlog-cli/1',
                    'command' => 'translations:export',
                    'data' => array('code' => $code, 'translations' => $data, 'output' => $path, 'bytes' => strlen($payload)),
                    'errors' => array(),
                ));

                return ExitCode::SUCCESS;
            }

            $output->success('Exported ' . count($data) . ' translation(s) for ' . $code . ' to ' . $path);

            return ExitCode::SUCCESS;
        }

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

    /**
     * Validate the output path before writing.
     *
     * @param string $path Requested output path
     * @return string Validated path
     * @throws UsageException When the path is invalid or its directory is missing
     */
    private function safeOutputPath(string $path): string
    {
        if (strpos($path, "\0") !== false) {
            throw new UsageException('Invalid output path.');
        }
        if (is_dir($path)) {
            throw new UsageException('Output path is a directory: ' . $path);
        }
        $dir = dirname($path);
        if (!is_dir($dir)) {
            throw new UsageException('Output directory does not exist: ' . $dir);
        }

        return $path;
    }
}
