<?php
/**
 * Copyright © Magepow. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace Magepow\SpeedOptimizer\Test\Unit\Model;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Filesystem\Io\File as FileIo;
use Magepow\SpeedOptimizer\Model\Cleaner;
use Magepow\SpeedOptimizer\Model\Config;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Unit tests for the shared cleanup service.
 */
class CleanerTest extends TestCase
{
    /**
     * Verify that valid items are processed and invalid items are skipped.
     *
     * @return void
     */
    public function testExecuteProcessesValidItemsAndSkipsOthers(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('isTableExists')
            ->willReturnCallback(
                static function (string $tableName): bool {
                    return $tableName === 'pfx_cron_schedule';
                }
            );
        $connection->expects($this->once())
            ->method('truncateTable')
            ->with('pfx_cron_schedule');

        $resourceConnection = $this->createMock(ResourceConnection::class);
        $resourceConnection->method('getConnection')->willReturn($connection);
        $resourceConnection->method('getTablePrefix')->willReturn('pfx_');

        $config = $this->createMock(Config::class);
        $config->method('getCleanupTables')
            ->willReturn(['cron_schedule', 'core_config_data', 'missing_table', 'bad name']);
        $config->method('getCleanupDirectories')->willReturn(['var/log', 'var/report']);

        $directoryList = $this->createMock(DirectoryList::class);
        $directoryList->method('getPath')
            ->with(DirectoryList::VAR_DIR)
            ->willReturn('/srv/magento/var');

        $fileIo = $this->createMock(FileIo::class);
        $fileIo->method('fileExists')
            ->willReturnCallback(
                static function (string $path): bool {
                    return $path === '/srv/magento/var/log';
                }
            );
        $fileIo->expects($this->once())
            ->method('rmdir')
            ->with('/srv/magento/var/log', true)
            ->willReturn(true);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('error');

        $cleaner = new Cleaner($resourceConnection, $config, $directoryList, $fileIo, $logger);
        $result = $cleaner->execute();

        $this->assertSame(['pfx_cron_schedule'], $result['tables']['truncated']);
        $this->assertSame(
            [
                ['name' => 'core_config_data', 'reason' => Cleaner::REASON_PROTECTED],
                ['name' => 'pfx_missing_table', 'reason' => Cleaner::REASON_MISSING],
                ['name' => 'bad name', 'reason' => Cleaner::REASON_INVALID],
            ],
            $result['tables']['skipped']
        );
        $this->assertSame([], $result['tables']['failed']);
        $this->assertSame(['var/log'], $result['directories']['cleared']);
        $this->assertSame(
            [['name' => 'var/report', 'reason' => Cleaner::REASON_MISSING]],
            $result['directories']['skipped']
        );
        $this->assertSame([], $result['directories']['failed']);
    }

    /**
     * Verify that truncate and directory failures are reported.
     *
     * @return void
     */
    public function testExecuteReportsFailures(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('isTableExists')->willReturn(true);
        $connection->method('truncateTable')->willThrowException(new RuntimeException('boom'));

        $resourceConnection = $this->createMock(ResourceConnection::class);
        $resourceConnection->method('getConnection')->willReturn($connection);
        $resourceConnection->method('getTablePrefix')->willReturn('pfx_');

        $config = $this->createMock(Config::class);
        $config->method('getCleanupTables')->willReturn(['cron_schedule']);
        $config->method('getCleanupDirectories')->willReturn(['var/log']);

        $directoryList = $this->createMock(DirectoryList::class);
        $directoryList->method('getPath')->willReturn('/srv/magento/var');

        $fileIo = $this->createMock(FileIo::class);
        $fileIo->method('fileExists')->willReturn(true);
        $fileIo->method('rmdir')->willReturn(false);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->exactly(2))->method('error');

        $cleaner = new Cleaner($resourceConnection, $config, $directoryList, $fileIo, $logger);
        $result = $cleaner->execute();

        $this->assertSame([], $result['tables']['truncated']);
        $this->assertSame(
            [['name' => 'pfx_cron_schedule', 'message' => 'boom']],
            $result['tables']['failed']
        );
        $this->assertSame([], $result['directories']['cleared']);
        $this->assertSame(
            [['name' => 'var/log', 'message' => 'Unable to remove the directory.']],
            $result['directories']['failed']
        );
    }
}
