<?php

declare(strict_types=1);

namespace App\Delivery\Cli\TrafficClassification;

use App\Features\TrafficClassification\LogIngestKeys\LogIngestKeys;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Creates a write-only log ingestion key for one website and prints it once.
 */
#[AsCommand(
    name: 'app:traffic:log-key:create',
    description: 'Create a write-only HTTPS log ingestion key for a website',
)]
final class LogKeyCreateCommand
{
    public function __construct(
        private readonly LogIngestKeys $keys,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        OutputInterface $output,
        #[Option('Website token', shortcut: 'w')]
        string $website = '',
        #[Option('Short label for this key')]
        string $name = 'Log sender',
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
        $expiresAt = null;
        if (trim($expires) !== '') {
            try {
                $expiresAt = new \DateTimeImmutable($expires);
            } catch (\Throwable) {
                $io->error('Invalid --expires value.');

                return Command::FAILURE;
            }
        }
        try {
            $created = $this->keys->create($website, $name, $now, $expiresAt);
        } catch (\Throwable $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }
        if ($json) {
            $output->writeln(json_encode($created, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

            return Command::SUCCESS;
        }
        $io->success(sprintf(
            'Created log ingestion key %s for %s.',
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
