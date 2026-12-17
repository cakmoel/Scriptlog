<?php

namespace Scriptlog\Console\Command\Key;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\Contract\KeyRotationGateway;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * Rotates the Defuse key and re-encrypts protected post content.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Command\Key
 * @license  MIT
 * @version  1.0
 */
final class RotateCommand extends AbstractCommand
{
    /** @var KeyRotationGateway */
    private $gateway;

    /**
     * @param KeyRotationGateway $gateway Key rotation port
     */
    public function __construct(KeyRotationGateway $gateway)
    {
        $this->gateway = $gateway;
    }

    /**
     * @return string
     */
    public function description(): string
    {
        return 'Rotate Defuse key and re-encrypt protected posts';
    }

    /**
     * @return string
     */
    public function usage(): string
    {
        return 'key:rotate [--dry-run] [--force] [--json]';
    }

    /**
     * @param Input $input Parsed command line
     * @param Output $output Presenter
     * @return int
     */
    protected function handle(Input $input, Output $output): int
    {
        $dryRun = $input->hasOption('dry-run') || !$input->hasOption('force');

        if ($dryRun) {
            $preview = $this->gateway->preview();
            if ($input->wantsJson()) {
                $output->json(array(
                    'schema' => 'scriptlog-cli/1',
                    'command' => 'key:rotate',
                    'data' => array(
                        'dry_run' => true,
                        'protected_posts' => (int) ($preview['protected_posts'] ?? 0),
                        'key_path_configured' => (bool) ($preview['key_path_configured'] ?? false),
                    ),
                    'errors' => array(),
                ));
                return ExitCode::SUCCESS;
            }

            $output->line('Dry run: would rotate the Defuse key and re-encrypt protected posts.');
            $output->line('Protected posts: ' . (int) ($preview['protected_posts'] ?? 0));
            $output->line('Key path configured: ' . (((bool) ($preview['key_path_configured'] ?? false)) ? 'yes' : 'no'));
            $output->line('No files or database rows were changed. Re-run with --force to apply.');
            return ExitCode::SUCCESS;
        }

        $result = $this->gateway->rotate();
        if ($input->wantsJson()) {
            $output->json(array(
                'schema' => 'scriptlog-cli/1',
                'command' => 'key:rotate',
                'data' => array(
                    'dry_run' => false,
                    'protected_posts' => (int) ($result['protected_posts'] ?? 0),
                    're_encrypted' => (int) ($result['re_encrypted'] ?? 0),
                ),
                'errors' => array(),
            ));
            return ExitCode::SUCCESS;
        }

        $output->success('Defuse key rotated.');
        $output->line('Protected posts re-encrypted: ' . (int) ($result['re_encrypted'] ?? 0));
        return ExitCode::SUCCESS;
    }
}
