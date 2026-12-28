<?php

declare(strict_types=1);

namespace App\Delivery\Cli\McpActivity;

use App\Features\McpActivity\ActivityKeys\ActivityKeys;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Creates a write-only MCP activity key for one website and prints it once. */
#[AsCommand(
    name: 'app:mcp-activity:key:create',
    description: 'Create a write-only key for a website\'s MCP server to send activity with',
)]
final class ActivityKeyCreateCommand
{
    public function __construct(
        private readonly ActivityKeys $keys,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        OutputInterface $output,
        #[Option('Website token', shortcut: 'w')]
        string $website = '',
        #[Option('Short label for this key')]
        string $name = 'MCP server',
        #[Option('Expiry date/time (e.g. 2027-12-31T00:00:00Z); omit for none')]
        string $expires = '',
        #[Option('Output as JSON')]
        bool $json = false,
    ): int {
        $website = trim($website);
        if ($website === '') {
            $io->error('Specify --website=<token>.');

            return Command::FAILURE;
        }
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        try {
            $expiresAt = trim($expires) === '' ? null : new \DateTimeImmutable($expires);
        } catch (\Exception) {
            $io->error('Invalid --expires value.');

            return Command::FAILURE;
        }
        try {
            $created = $this->keys->create($website, $name, $now, $expiresAt);
        } catch (\InvalidArgumentException|\RuntimeException $error) {
            $io->error($error->getMessage());

            return Command::FAILURE;
        }
        if ($json) {
            $output->writeln(json_encode($created, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

            return Command::SUCCESS;
        }
        $io->success(sprintf(
            'Created MCP activity key %s for %s.',
            $created['id'],
            $created['website_token'],
        ));
        $io->writeln($created['secret']);
        $io->note(
            'Copy this key now. Only its SHA-256 hash is stored and it cannot be shown again.',
        );

        return Command::SUCCESS;
    }
}
