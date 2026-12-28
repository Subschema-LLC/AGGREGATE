<?php

declare(strict_types=1);

namespace App\Delivery\Cli\TrafficClassification;

use App\Features\TrafficClassification\LogIngestKeys\LogIngestKeys;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Revokes a write-only log ingestion key by its 8-character hex ID.
 */
#[AsCommand(
    name: 'app:traffic:log-key:revoke',
    description: 'Revoke a write-only HTTPS log ingestion key by ID',
)]
final class LogKeyRevokeCommand
{
    public function __construct(
        private readonly LogIngestKeys $keys,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('8-character hex key ID')]
        string $id,
    ): int {
        if (!$this->keys->revoke(trim($id))) {
            $io->error(sprintf('Log ingestion key not found: %s', $id));

            return Command::FAILURE;
        }
        $io->success(sprintf('Revoked log ingestion key %s.', $id));

        return Command::SUCCESS;
    }
}
