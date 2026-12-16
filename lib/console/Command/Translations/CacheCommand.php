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
 * Regenerates the translation cache for a language.
 *
 * @category Console
 * @package  Scriptlog\Console\Command\Translations
 * @license  MIT
 * @version  1.0
 */
final class CacheCommand extends AbstractCommand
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
        return 'Regenerate translation cache';
    }

    public function usage(): string
    {
        return 'translations:cache <code> [--json]';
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

        $this->translations->cache($code);

        if ($input->wantsJson()) {
            $output->json(array(
                'schema' => 'scriptlog-cli/1',
                'command' => 'translations:cache',
                'data' => array('code' => $code, 'cached' => true),
                'errors' => array(),
            ));

            return ExitCode::SUCCESS;
        }

        $output->success('Translation cache regenerated for ' . $code);

        return ExitCode::SUCCESS;
    }
}
