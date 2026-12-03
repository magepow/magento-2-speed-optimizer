<?php
/**
 * Copyright © Magepow. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace Magepow\SpeedOptimizer\Console\Command;

use Magento\Framework\Console\Cli;
use Magento\Framework\Phrase;
use Magepow\SpeedOptimizer\Model\Cleaner;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Truncates configured temporary and log tables and clears runtime directories.
 */
class MagicClean extends Command
{
    /**
     * Command name.
     */
    private const COMMAND_NAME = 'magic:clean';

    /**
     * @var Cleaner
     */
    private $cleaner;

    /**
     * @param Cleaner $cleaner
     */
    public function __construct(Cleaner $cleaner)
    {
        $this->cleaner = $cleaner;
        parent::__construct();
    }

    /**
     * @inheritdoc
     */
    protected function configure(): void
    {
        $this->setName(self::COMMAND_NAME)
            ->setDescription(
                (string)__(
                    'Truncates configured temporary and log tables and clears the configured runtime directories.'
                )
            );
        parent::configure();
    }

    /**
     * @inheritdoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $result = $this->cleaner->execute();
        $tables = $result['tables'];
        $directories = $result['directories'];

        foreach ($tables['truncated'] as $table) {
            $output->writeln('<info>' . __('Truncated table "%1".', $table) . '</info>');
        }

        foreach ($tables['skipped'] as $item) {
            $output->writeln('<comment>' . $this->getTableSkipMessage($item['name'], $item['reason']) . '</comment>');
        }

        foreach ($tables['failed'] as $item) {
            $output->writeln(
                '<error>' . __('Unable to truncate table "%1": %2', $item['name'], $item['message']) . '</error>'
            );
        }

        foreach ($directories['cleared'] as $directory) {
            $output->writeln('<info>' . __('Cleared directory "%1".', $directory) . '</info>');
        }

        foreach ($directories['skipped'] as $item) {
            $output->writeln('<comment>' . __('Skipped "%1": directory does not exist.', $item['name']) . '</comment>');
        }

        foreach ($directories['failed'] as $item) {
            $output->writeln('<error>' . __('Unable to clear directory "%1".', $item['name']) . '</error>');
        }

        $output->writeln(
            (string)__(
                'Tables: %1 truncated, %2 skipped, %3 failed.',
                count($tables['truncated']),
                count($tables['skipped']),
                count($tables['failed'])
            )
        );
        $output->writeln(
            (string)__(
                'Directories: %1 cleared, %2 skipped, %3 failed.',
                count($directories['cleared']),
                count($directories['skipped']),
                count($directories['failed'])
            )
        );

        return $tables['failed'] === [] && $directories['failed'] === []
            ? Cli::RETURN_SUCCESS
            : Cli::RETURN_FAILURE;
    }

    /**
     * Build the translated message for a skipped table.
     *
     * @param string $name
     * @param string $reason
     * @return Phrase
     */
    private function getTableSkipMessage(string $name, string $reason): Phrase
    {
        return match ($reason) {
            Cleaner::REASON_INVALID => __('Skipped "%1": invalid table name.', $name),
            Cleaner::REASON_PROTECTED => __('Skipped "%1": protected system table.', $name),
            default => __('Skipped "%1": table does not exist.', $name),
        };
    }
}
