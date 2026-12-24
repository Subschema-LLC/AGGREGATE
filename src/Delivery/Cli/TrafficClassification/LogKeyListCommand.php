<?php

declare(strict_types=1);

namespace App\Delivery\Cli\TrafficClassification;

use App\Features\TrafficClassification\LogIngestKeys\LogIngestKeys;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Lists configured log ingestion keys without showing any secrets or hashes.
 */
#[AsCommand(
    name: 'app:traffic:log-key:list',
    description: 'List write-only HTTPS log ingestion keys',
)]
final class LogKeyListCommand
{
    public function __construct(
        private readonly LogIngestKeys $keys,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $rows = $this->keys->list($now);
        if ($rows === []) {
            $io->note('No log ingestion keys configured.');

            return Command::SUCCESS;
        }
        $table = [];
        foreach ($rows as $row) {
            $table[] = [
                $row['id'],
                $row['website_token'],
                $row['name'],
                $row['created_at'],
                $row['expires_at'] ?? 'never',
                $row['expired'] ? 'expired' : 'active',
            ];
        }
        $io->table(['ID', 'Website', 'Name', 'Created', 'Expires', 'Status'], $table);

        return Command::SUCCESS;
    }
}
