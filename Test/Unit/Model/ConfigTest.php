<?php
/**
 * Copyright © Magepow. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace Magepow\SpeedOptimizer\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magepow\SpeedOptimizer\Model\Config;
use Magepow\SpeedOptimizer\Model\Config\Source\CronSchedule;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the cleanup table configuration parsing.
 */
class ConfigTest extends TestCase
{
    /**
     * Verify that new lines, commas, quotes and duplicates are handled.
     *
     * @return void
     */
    public function testGetCleanupTablesParsesAndDeduplicates(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('getValue')
            ->with(Config::XML_PATH_CLEANUP_TABLES, ScopeConfigInterface::SCOPE_TYPE_DEFAULT)
            ->willReturn("cron_schedule\nreport_event, cron_schedule\r\n\n# comment\n 'customer_log' ");

        $config = new Config($scopeConfig);

        $this->assertSame(
            ['cron_schedule', 'report_event', 'customer_log'],
            $config->getCleanupTables()
        );
    }

    /**
     * Verify that a blank configuration value yields an empty list.
     *
     * @return void
     */
    public function testGetCleanupTablesReturnsEmptyArrayForBlankValue(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('getValue')
            ->with(Config::XML_PATH_CLEANUP_TABLES, ScopeConfigInterface::SCOPE_TYPE_DEFAULT)
            ->willReturn("  \n\n ");

        $config = new Config($scopeConfig);

        $this->assertSame([], $config->getCleanupTables());
    }

    /**
     * Verify that comment-only configuration values yield an empty list.
     *
     * @return void
     */
    public function testGetCleanupTablesIgnoresComments(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')
            ->with(Config::XML_PATH_CLEANUP_TABLES, ScopeConfigInterface::SCOPE_TYPE_DEFAULT)
            ->willReturn("# cron_schedule\n#report_event");

        $config = new Config($scopeConfig);

        $this->assertSame([], $config->getCleanupTables());
    }

    /**
     * Verify that only directories inside var are accepted.
     *
     * @return void
     */
    public function testGetCleanupDirectoriesFiltersInvalidPaths(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('getValue')
            ->with(Config::XML_PATH_CLEANUP_DIRECTORIES, ScopeConfigInterface::SCOPE_TYPE_DEFAULT)
            ->willReturn(
                "var/log\nvar/report, var/session\r\n# comment,var/cache\n/absolute/path\n"
                . "../app/etc\nvar/../secret\nvar//cache\nvar/cache\nvar\\log"
            );

        $config = new Config($scopeConfig);

        $this->assertSame(
            ['var/log', 'var/report', 'var/session', 'var/cache'],
            $config->getCleanupDirectories()
        );
    }

    /**
     * Verify that the scheduled cleanup flag uses isSetFlag.
     *
     * @return void
     */
    public function testIsCleanupCronEnabledUsesIsSetFlag(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('isSetFlag')
            ->with(Config::XML_PATH_CLEANUP_CRON_ENABLED, ScopeConfigInterface::SCOPE_TYPE_DEFAULT)
            ->willReturn(true);

        $config = new Config($scopeConfig);

        $this->assertTrue($config->isCleanupCronEnabled());
    }

    /**
     * Verify that the default cron expression is used when the value is empty.
     *
     * @return void
     */
    public function testGetCleanupCronScheduleFallsBackToDefault(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('getValue')
            ->with(Config::XML_PATH_CLEANUP_CRON_SCHEDULE, ScopeConfigInterface::SCOPE_TYPE_DEFAULT)
            ->willReturn('  ');

        $config = new Config($scopeConfig);

        $this->assertSame('0 3 1 * *', $config->getCleanupCronSchedule());
    }

    /**
     * Verify that the fallback schedule matches the monthly admin option.
     *
     * @return void
     */
    public function testDefaultCronScheduleIsMonthly(): void
    {
        $this->assertSame(CronSchedule::MONTHLY, Config::DEFAULT_CRON_SCHEDULE);
    }

    /**
     * Verify that a configured cron expression is returned unchanged.
     *
     * @return void
     */
    public function testGetCleanupCronScheduleReturnsConfiguredValue(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('getValue')
            ->with(Config::XML_PATH_CLEANUP_CRON_SCHEDULE, ScopeConfigInterface::SCOPE_TYPE_DEFAULT)
            ->willReturn(' 0 3 * * 0 ');

        $config = new Config($scopeConfig);

        $this->assertSame('0 3 * * 0', $config->getCleanupCronSchedule());
    }
}
