<?php

declare(strict_types=1);

namespace App\Delivery\Cli\TrafficClassification;

use App\Features\TrafficClassification\ImportLog\ImportLog;
use App\Service\Operations\ProcessingTasks;
use App\Service\Operations\TaskTrigger;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Imports a finished server or CDN access log file for one website.
 *
 * The import runs as one "log_import" job in processing_tasks (with an audit
 * entry). Each batch is recorded as a "log_batch" row in the same transaction
 * as its anonymous events, so re-running the command skips batches already saved.
 * Batches are recognized by their exact lines, so their size is not an option:
 * another size would count the same file again.
 */
#[AsCommand(
    name: 'app:traffic:import-log',
    description: 'Import automated requests from an access log file using deduplicated batches',
)]
final class ImportLogCommand
{
    public const TASK_TYPE = 'log_import';

    public function __construct(
        private readonly ImportLog $importLog,
        private readonly ProcessingTasks $tasks,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        OutputInterface $output,
        #[Argument('Path to the access log file')]
        string $file,
        #[Option('Website token', shortcut: 'w')]
        string $website = '',
        #[Option('Classify without storing')]
        bool $dryRun = false,
        #[Option('Output the summary as JSON')]
        bool $json = false,
    ): int {
        $website = trim($website);

        if ($website === '') {
            $io->error('Specify --website=<token>.');

            return Command::FAILURE;
        }
        $rejection = $this->importLog->rejectionReason($website);
        if ($rejection !== null) {
            $io->error($rejection);

            return Command::FAILURE;
        }
        if (!is_file($file) || !is_readable($file)) {
            $io->error(sprintf('Log file is missing or not readable: %s', $file));

            return Command::FAILURE;
        }
        $handle = fopen($file, 'rb');
        if ($handle === false) {
            $io->error(sprintf('Could not open log file: %s', $file));

            return Command::FAILURE;
        }

        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $taskId = $dryRun
            ? null
            : $this->tasks->start(self::TASK_TYPE, $website, TaskTrigger::command(), $now);
        try {
            $summary = $this->importLog->import(
                $website,
                self::lines($handle),
                $now,
                $dryRun,
            );
            if ($taskId !== null) {
                $details = sprintf(
                    'Saved %d events in %d batches (%d duplicates, %d humans discarded).',
                    $summary['events_saved'],
                    $summary['batches_saved'],
                    $summary['batches_duplicate'],
                    $summary['human_requests'],
                );
                $finished = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
                $this->tasks->succeed($taskId, $finished, $summary['events_saved'], $details);
            }
        } catch (\Throwable $e) {
            if ($taskId !== null) {
                $finished = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
                // A database message can quote the values of the row it refused.
                $this->tasks->fail($taskId, $finished, 'Log import failed: '.$e::class.'.');
            }
            $io->error('Log import failed: '.$e->getMessage());

            return Command::FAILURE;
        } finally {
            fclose($handle);
        }

        if ($json) {
            $output->writeln(json_encode($summary, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

            return Command::SUCCESS;
        }

        $io->title($dryRun ? 'Log Import (Dry Run)' : 'Log Import Summary');
        $io->table(['Metric', 'Count'], [
            ['Total lines', (string) $summary['total_lines']],
            ['Malformed lines', (string) $summary['malformed_lines']],
            ['Skipped (non-page, status or excluded path)', (string) $summary['skipped_lines']],
            ['Skipped (another website\'s host)', (string) $summary['skipped_other_host']],
            ['Skipped (log has no User-Agent)', (string) $summary['skipped_no_user_agent']],
            ['Skipped (missing timestamp)', (string) $summary['skipped_timestamp']],
            ['Skipped (too old)', (string) $summary['skipped_old']],
            ['Skipped (future)', (string) $summary['skipped_future']],
            ['Human requests (discarded)', (string) $summary['human_requests']],
            ['Automated requests', (string) $summary['automated_requests']],
            ['Batches saved', (string) $summary['batches_saved']],
            ['Duplicate batches skipped', (string) $summary['batches_duplicate']],
            ['Events saved', (string) $summary['events_saved']],
        ]);

        return Command::SUCCESS;
    }

    /**
     * @param resource $handle
     *
     * @return \Generator<int, string>
     */
    private static function lines($handle): \Generator
    {
        while (($line = fgets($handle)) !== false) {
            yield $line;
        }
    }
}
