<?php
/**
 * Copyright © Magepow. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace Magepow\SpeedOptimizer\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Provides the supported scheduled cleanup frequencies.
 */
class CronSchedule implements OptionSourceInterface
{
    /**
     * Every day at 03:00.
     */
    public const DAILY = '0 3 * * *';

    /**
     * Every Sunday at 03:00.
     */
    public const WEEKLY = '0 3 * * 0';

    /**
     * The first day of every month at 03:00.
     */
    public const MONTHLY = '0 3 1 * *';

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::DAILY, 'label' => __('Daily at 3:00 AM')],
            ['value' => self::WEEKLY, 'label' => __('Weekly on Sunday at 3:00 AM')],
            ['value' => self::MONTHLY, 'label' => __('Monthly on the first day at 3:00 AM')],
        ];
    }
}
