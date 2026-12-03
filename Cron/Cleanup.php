<?php
/**
 * Copyright © Magepow. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace Magepow\SpeedOptimizer\Cron;

use Magepow\SpeedOptimizer\Model\Cleaner;
use Magepow\SpeedOptimizer\Model\Config;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs the configured cleanup on a schedule.
 */
class Cleanup
{
    /**
     * @var Config
     */
    private $config;

    /**
     * @var Cleaner
     */
    private $cleaner;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @param Config $config
     * @param Cleaner $cleaner
     * @param LoggerInterface $logger
     */
    public function __construct(
        Config $config,
        Cleaner $cleaner,
        LoggerInterface $logger
    ) {
        $this->config = $config;
        $this->cleaner = $cleaner;
        $this->logger = $logger;
    }

    /**
     * Execute the scheduled cleanup.
     *
     * @return void
     */
    public function execute(): void
    {
        if (!$this->config->isCleanupCronEnabled()) {
            return;
        }

        try {
            $result = $this->cleaner->execute();
        } catch (Throwable $exception) {
            $this->logger->error(
                sprintf('Speed Optimizer scheduled cleanup failed: %s', $exception->getMessage())
            );

            return;
        }

        $this->logger->info(
            sprintf(
                'Speed Optimizer scheduled cleanup finished: %d tables truncated, %d skipped, %d failed; '
                . '%d directories cleared, %d skipped, %d failed.',
                count($result['tables']['truncated']),
                count($result['tables']['skipped']),
                count($result['tables']['failed']),
                count($result['directories']['cleared']),
                count($result['directories']['skipped']),
                count($result['directories']['failed'])
            )
        );
    }
}
