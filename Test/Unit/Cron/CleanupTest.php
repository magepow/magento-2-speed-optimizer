<?php
/**
 * Copyright © Magepow. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace Magepow\SpeedOptimizer\Test\Unit\Cron;

use Magepow\SpeedOptimizer\Cron\Cleanup;
use Magepow\SpeedOptimizer\Model\Cleaner;
use Magepow\SpeedOptimizer\Model\Config;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Unit tests for the scheduled cleanup cron job.
 */
class CleanupTest extends TestCase
{
    /**
     * Verify that the cron job does nothing when it is disabled.
     *
     * @return void
     */
    public function testExecuteDoesNothingWhenDisabled(): void
    {
        $config = $this->createMock(Config::class);
        $config->expects($this->once())->method('isCleanupCronEnabled')->willReturn(false);

        $cleaner = $this->createMock(Cleaner::class);
        $cleaner->expects($this->never())->method('execute');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('info');

        (new Cleanup($config, $cleaner, $logger))->execute();
    }

    /**
     * Verify that the cron job runs the shared cleanup service.
     *
     * @return void
     */
    public function testExecuteRunsCleanerWhenEnabled(): void
    {
        $config = $this->createMock(Config::class);
        $config->method('isCleanupCronEnabled')->willReturn(true);

        $cleaner = $this->createMock(Cleaner::class);
        $cleaner->expects($this->once())
            ->method('execute')
            ->willReturn(
                [
                    'tables' => [
                        'truncated' => ['cron_schedule'],
                        'skipped' => [],
                        'failed' => [],
                    ],
                    'directories' => [
                        'cleared' => ['var/log'],
                        'skipped' => [],
                        'failed' => [],
                    ],
                ]
            );

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info');

        (new Cleanup($config, $cleaner, $logger))->execute();
    }

    /**
     * Verify that unexpected errors are logged instead of being propagated.
     *
     * @return void
     */
    public function testExecuteLogsUnexpectedErrors(): void
    {
        $config = $this->createMock(Config::class);
        $config->method('isCleanupCronEnabled')->willReturn(true);

        $cleaner = $this->createMock(Cleaner::class);
        $cleaner->method('execute')->willThrowException(new RuntimeException('boom'));

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error');
        $logger->expects($this->never())->method('info');

        (new Cleanup($config, $cleaner, $logger))->execute();
    }
}
