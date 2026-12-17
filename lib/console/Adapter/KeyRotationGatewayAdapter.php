<?php

namespace Scriptlog\Console\Adapter;

defined('SCRIPTLOG') || die('Direct access not permitted');

use Scriptlog\Console\Contract\KeyRotationGateway;
use Scriptlog\Console\Service\KeyRotationService;

/**
 * Adapter exposing KeyRotationService through the CLI port.
 *
 * @psalm-api
 * @category Console
 * @package  Scriptlog\Console\Adapter
 * @license  MIT
 * @version  1.0
 */
final class KeyRotationGatewayAdapter implements KeyRotationGateway
{
    /** @var KeyRotationService */
    private $service;

    /**
     * @param KeyRotationService $service Key rotation service
     */
    public function __construct(KeyRotationService $service)
    {
        $this->service = $service;
    }

    /**
     * @return array{protected_posts:int,key_path_configured:bool}
     */
    public function preview(): array
    {
        return $this->service->preview();
    }

    /**
     * @return array{protected_posts:int,re_encrypted:int}
     */
    public function rotate(): array
    {
        return $this->service->rotate();
    }
}
