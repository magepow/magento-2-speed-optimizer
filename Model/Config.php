<?php
/**
 * Copyright © Magepow. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace Magepow\SpeedOptimizer\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Typed accessors for the Speed Optimizer system configuration.
 */
class Config
{
    /**
     * Path to the table list truncated by the cleanup command and cron job.
     */
    public const XML_PATH_CLEANUP_TABLES = 'magepow_speedoptimizer/cleanup/tables';

    /**
     * Path to the directory list cleared by the cleanup command and cron job.
     */
    public const XML_PATH_CLEANUP_DIRECTORIES = 'magepow_speedoptimizer/cleanup/directories';

    /**
     * Path to the scheduled cleanup flag.
     */
    public const XML_PATH_CLEANUP_CRON_ENABLED = 'magepow_speedoptimizer/cleanup/cron_enabled';

    /**
     * Path to the scheduled cleanup expression.
     */
    public const XML_PATH_CLEANUP_CRON_SCHEDULE = 'magepow_speedoptimizer/cleanup/cron_schedule';

    /**
     * Cron expression used when the configuration value is empty.
     *
     * Monthly on the first day at 03:00.
     */
    public const DEFAULT_CRON_SCHEDULE = '0 3 1 * *';

    /**
     * Only directories below the Magento var directory may be cleared.
     */
    private const ALLOWED_DIRECTORY_PREFIX = 'var/';

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * Retrieve the list of tables configured for truncation.
     *
     * @return string[]
     */
    public function getCleanupTables(): array
    {
        return $this->parseList($this->getConfigValue(self::XML_PATH_CLEANUP_TABLES));
    }

    /**
     * Retrieve the list of directories configured for removal.
     *
     * Only relative paths below the Magento var directory are returned.
     *
     * @return string[]
     */
    public function getCleanupDirectories(): array
    {
        $directories = [];
        foreach ($this->parseList($this->getConfigValue(self::XML_PATH_CLEANUP_DIRECTORIES)) as $directory) {
            $directory = str_replace('\\', '/', $directory);
            $directory = rtrim(trim($directory), '/');
            if (!str_starts_with($directory, self::ALLOWED_DIRECTORY_PREFIX)) {
                continue;
            }

            $segments = explode('/', $directory);
            if (in_array('', $segments, true)
                || in_array('.', $segments, true)
                || in_array('..', $segments, true)
            ) {
                continue;
            }

            $directories[$directory] = $directory;
        }

        return array_values($directories);
    }

    /**
     * Check whether the scheduled cleanup is enabled.
     *
     * @return bool
     */
    public function isCleanupCronEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_CLEANUP_CRON_ENABLED,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
    }

    /**
     * Retrieve the scheduled cleanup cron expression.
     *
     * @return string
     */
    public function getCleanupCronSchedule(): string
    {
        $schedule = trim($this->getConfigValue(self::XML_PATH_CLEANUP_CRON_SCHEDULE));

        return $schedule !== '' ? $schedule : self::DEFAULT_CRON_SCHEDULE;
    }

    /**
     * Retrieve a default scope configuration value as a string.
     *
     * @param string $path
     * @return string
     */
    private function getConfigValue(string $path): string
    {
        return (string)$this->scopeConfig->getValue($path, ScopeConfigInterface::SCOPE_TYPE_DEFAULT);
    }

    /**
     * Parse a new line or comma separated configuration list.
     *
     * Empty lines, lines starting with "#" and duplicate entries are removed.
     *
     * @param string $value
     * @return string[]
     */
    private function parseList(string $value): array
    {
        if (trim($value) === '') {
            return [];
        }

        $items = [];
        foreach (preg_split('/[\r\n]+/', $value) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            foreach (explode(',', $line) as $entry) {
                $item = trim($entry, " \t\n\r\0\x0B\"'");
                if ($item !== '') {
                    $items[$item] = $item;
                }
            }
        }

        return array_values($items);
    }
}
