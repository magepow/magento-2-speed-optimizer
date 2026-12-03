<?php
/**
 * Copyright © Magepow. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace Magepow\SpeedOptimizer\Model;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Filesystem\Io\File as FileIo;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Truncates temporary tables and removes runtime directories.
 *
 * The service is shared by the manual CLI command and the scheduled cron job.
 */
class Cleaner
{
    /**
     * Reason code for an invalid table or directory name.
     */
    public const REASON_INVALID = 'invalid';

    /**
     * Reason code for a protected system table.
     */
    public const REASON_PROTECTED = 'protected';

    /**
     * Reason code for a missing table or directory.
     */
    public const REASON_MISSING = 'missing';

    /**
     * Allowed database table name format.
     */
    private const TABLE_NAME_PATTERN = '/^[A-Za-z0-9_]+$/';

    /**
     * Core tables that must never be truncated by this module.
     */
    private const PROTECTED_TABLES = [
        'admin_role',
        'admin_user',
        'authorization_role',
        'authorization_rule',
        'core_config_data',
        'setup_module',
        'setup_module_version',
        'store',
        'store_group',
        'store_website',
    ];

    /**
     * Prefix shared by every configured directory.
     */
    private const DIRECTORY_PREFIX = 'var/';

    /**
     * @var ResourceConnection
     */
    private $resourceConnection;

    /**
     * @var Config
     */
    private $config;

    /**
     * @var DirectoryList
     */
    private $directoryList;

    /**
     * @var FileIo
     */
    private $fileIo;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @param ResourceConnection $resourceConnection
     * @param Config $config
     * @param DirectoryList $directoryList
     * @param FileIo $fileIo
     * @param LoggerInterface $logger
     */
    public function __construct(
        ResourceConnection $resourceConnection,
        Config $config,
        DirectoryList $directoryList,
        FileIo $fileIo,
        LoggerInterface $logger
    ) {
        $this->resourceConnection = $resourceConnection;
        $this->config = $config;
        $this->directoryList = $directoryList;
        $this->fileIo = $fileIo;
        $this->logger = $logger;
    }

    /**
     * Run the configured cleanup.
     *
     * @return array{
     *     tables: array{truncated: string[], skipped: array<int, array{name: string, reason: string}>, failed: array<int, array{name: string, message: string}>},
     *     directories: array{cleared: string[], skipped: array<int, array{name: string, reason: string}>, failed: array<int, array{name: string, message: string}>}
     * }
     */
    public function execute(): array
    {
        return [
            'tables' => $this->cleanTables(),
            'directories' => $this->cleanDirectories(),
        ];
    }

    /**
     * Truncate the configured tables.
     *
     * @return array{truncated: string[], skipped: array<int, array{name: string, reason: string}>, failed: array<int, array{name: string, message: string}>}
     */
    private function cleanTables(): array
    {
        $connection = $this->resourceConnection->getConnection();
        $tablePrefix = $this->resourceConnection->getTablePrefix();
        $result = [
            'truncated' => [],
            'skipped' => [],
            'failed' => [],
        ];

        foreach ($this->config->getCleanupTables() as $table) {
            if (!preg_match(self::TABLE_NAME_PATTERN, $table)) {
                $result['skipped'][] = ['name' => $table, 'reason' => self::REASON_INVALID];
                continue;
            }

            if (in_array($table, self::PROTECTED_TABLES, true)) {
                $result['skipped'][] = ['name' => $table, 'reason' => self::REASON_PROTECTED];
                continue;
            }

            $tableName = $tablePrefix . $table;
            if (!$connection->isTableExists($tableName)) {
                $result['skipped'][] = ['name' => $tableName, 'reason' => self::REASON_MISSING];
                continue;
            }

            try {
                $connection->truncateTable($tableName);
                $result['truncated'][] = $tableName;
            } catch (Throwable $exception) {
                $this->logger->error(
                    sprintf('Unable to truncate table "%s": %s', $tableName, $exception->getMessage())
                );
                $result['failed'][] = ['name' => $tableName, 'message' => $exception->getMessage()];
            }
        }

        return $result;
    }

    /**
     * Remove the configured runtime directories.
     *
     * @return array{cleared: string[], skipped: array<int, array{name: string, reason: string}>, failed: array<int, array{name: string, message: string}>}
     */
    private function cleanDirectories(): array
    {
        $varPath = $this->directoryList->getPath(DirectoryList::VAR_DIR);
        $result = [
            'cleared' => [],
            'skipped' => [],
            'failed' => [],
        ];

        foreach ($this->config->getCleanupDirectories() as $directory) {
            $relativePath = substr($directory, strlen(self::DIRECTORY_PREFIX));
            $path = $varPath . '/' . $relativePath;

            if (!$this->fileIo->fileExists($path, false)) {
                $result['skipped'][] = ['name' => $directory, 'reason' => self::REASON_MISSING];
                continue;
            }

            if ($this->fileIo->rmdir($path, true)) {
                $result['cleared'][] = $directory;
                continue;
            }

            $this->logger->error(sprintf('Unable to clear directory "%s".', $path));
            $result['failed'][] = ['name' => $directory, 'message' => 'Unable to remove the directory.'];
        }

        return $result;
    }
}
