<?php

declare(strict_types=1);

namespace App\Delivery\Cli\TrafficClassification;

use App\Features\TrafficClassification\MeasureLog\MeasureLog;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:traffic:measure-log',
    description: 'Read an access log file and count AI agents, fetchers, crawlers and '
        .'automation; nothing is stored',
)]
final class MeasureLogCommand
{
    public function __construct(private readonly MeasureLog $measureLog)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        OutputInterface $output,
        #[Argument('Path to the access log file (Combined, Caddy JSON, or Logpush JSON)')]
        string $file,
        #[Option('Maximum number of top automated pages to show')]
        int $top = 20,
        #[Option('Print the summary as JSON')]
        bool $json = false,
    ): int {
        if (!is_file($file) || !is_readable($file)) {
            $io->error(sprintf('Log file is missing or unreadable: %s', $file));

            return Command::INVALID;
        }
        $handle = fopen($file, 'rb');
        if ($handle === false) {
            $io->error(sprintf('Could not open log file: %s', $file));

            return Command::INVALID;
        }
        try {
            $summary = $this->measureLog->measure(self::readLines($handle), $top);
        } finally {
            fclose($handle);
        }
        if ($json) {
            $flags = JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES;
            $output->writeln(json_encode($summary, $flags));

            return Command::SUCCESS;
        }
        $this->renderSummary($io, $summary);

        return Command::SUCCESS;
    }

    /**
     * @param resource $handle
     *
     * @return \Generator<string>
     */
    private static function readLines($handle): \Generator
    {
        while (($line = fgets($handle)) !== false) {
            yield $line;
        }
    }

    /**
     * @param array{
     *     total_lines: int,
     *     malformed_lines: int,
     *     skipped_lines: int,
     *     skipped_no_user_agent: int,
     *     measured_requests: int,
     *     human_requests: int,
     *     automated_requests: int,
     *     automated_share: float,
     *     by_class: array<string, int>,
     *     by_confidence: array<string, int>,
     *     by_operator: array<string, int>,
     *     top_pages: list<array{path: string, count: int}>
     * } $summary
     */
    private function renderSummary(SymfonyStyle $io, array $summary): void
    {
        $io->definitionList(
            ['Lines read' => $summary['total_lines']],
            ['Malformed lines' => $summary['malformed_lines']],
            ['Skipped requests' => $summary['skipped_lines']],
            ['Skipped, no User-Agent in the log' => $summary['skipped_no_user_agent']],
            ['Measured page requests' => $summary['measured_requests']],
            ['Human requests' => $summary['human_requests']],
            ['Automated requests' => sprintf(
                '%d (%.2f%%)',
                $summary['automated_requests'],
                $summary['automated_share'],
            )],
        );
        $io->section('By class');
        $io->table(['Class', 'Requests'], self::mapRows($summary['by_class']));
        $io->section('By confidence');
        $io->table(['Confidence', 'Requests'], self::mapRows($summary['by_confidence']));
        if ($summary['by_operator'] !== []) {
            $io->section('By operator (automated)');
            $io->table(['Operator', 'Requests'], self::mapRows($summary['by_operator']));
        }
        if ($summary['top_pages'] !== []) {
            $io->section('Top pages (automated)');
            $io->table(['Path', 'Requests'], array_map(
                static fn (array $row): array => [$row['path'], $row['count']],
                $summary['top_pages'],
            ));
        }
        $io->text('Nothing was stored. Addresses, User-Agents and query strings were discarded.');
    }

    /**
     * @param array<string, int> $map
     *
     * @return list<array{string, int}>
     */
    private static function mapRows(array $map): array
    {
        $rows = [];
        foreach ($map as $key => $count) {
            $rows[] = [$key, $count];
        }

        return $rows;
    }
}
