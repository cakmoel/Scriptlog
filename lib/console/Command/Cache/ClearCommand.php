<?php

namespace Scriptlog\Console\Command\Cache;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\AbstractCommand;
use Scriptlog\Console\Contract\CacheGateway;
use Scriptlog\Console\Exception\UsageException;
use Scriptlog\Console\ExitCode;
use Scriptlog\Console\Input;
use Scriptlog\Console\Output;

/**
 * @psalm-api
 * Clears cache families without touching the log directory.
 *
 * @category Console
 * @package  Scriptlog\Console\Command\Cache
 * @license  MIT
 * @version  1.0
 */
final class ClearCommand extends AbstractCommand
{
    /** @var CacheGateway */
    private $cache;

    /**
     * @param CacheGateway $cache Cache port
     */
    public function __construct(CacheGateway $cache)
    {
        $this->cache = $cache;
    }

    public function description(): string
    {
        return 'Clear cache files';
    }

    public function usage(): string
    {
        return 'cache:clear [--cache=all|page|translation|scheduled|rate-limit] [--dry-run] [--json]';
    }

    /**
     * @return int
     */
    protected function handle(Input $input, Output $output): int
    {
        $family = $input->option('cache');
        if ($family === null) {
            $family = 'all';
        }
        $family = strtolower($family);

        $allowed = array('all', 'page', 'translation', 'scheduled', 'rate-limit');
        if (!in_array($family, $allowed, true)) {
            throw new UsageException('Unknown cache family: ' . $family . '. Use: ' . implode(', ', $allowed));
        }

        $dryRun = $input->hasOption('dry-run');
        $cleared = $dryRun ? $this->cache->dryRun($family) : $this->cache->clear($family);

        if ($input->wantsJson()) {
            $output->json(array(
                'schema' => 'scriptlog-cli/1',
                'command' => 'cache:clear',
                'data' => array('family' => $family, 'dry_run' => $dryRun, 'cleared' => $cleared),
                'errors' => array(),
            ));

            return ExitCode::SUCCESS;
        }

        $verb = $dryRun ? 'Would clear' : 'Cleared';
        $output->success($verb . ' ' . count($cleared) . ' file(s) in the "' . $family . '" cache.');
        foreach ($cleared as $path) {
            $output->line('  ' . $path);
        }

        return ExitCode::SUCCESS;
    }
}
