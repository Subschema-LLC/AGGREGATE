<?php

declare(strict_types=1);

namespace App\Delivery\Cli\McpActivity;

use App\Features\McpActivity\ActivityKeys\ActivityKeys;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Lists MCP activity keys with the hour each last sent, without secrets or hashes. */
#[AsCommand(
    name: 'app:mcp-activity:key:list',
    description: 'List MCP activity keys and when each last sent activity',
)]
final class ActivityKeyListCommand
{
    public function __construct(
        private readonly ActivityKeys $keys,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $rows = $this->keys->list($now);
        if ($rows === []) {
            $io->note('No MCP activity keys yet.');

            return Command::SUCCESS;
        }
        $table = [];
        foreach ($rows as $row) {
            $table[] = [
                $row['id'],
                $row['website_token'],
                $row['name'],
                $row['expires_at'] ?? 'never',
                $row['expired'] ? 'expired' : 'active',
                $row['last_received_hour'] ?? 'nothing yet',
            ];
        }
        $io->table(
            ['ID', 'Website', 'Name', 'Expires', 'Status', 'Last received (hour, UTC)'],
            $table,
        );

        return Command::SUCCESS;
    }
}
