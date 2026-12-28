<?php

declare(strict_types=1);

namespace App\Delivery\Cli\McpActivity;

use App\Features\McpActivity\ActivityKeys\ActivityKeys;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Revokes an MCP activity key by its 8-character ID. */
#[AsCommand(
    name: 'app:mcp-activity:key:revoke',
    description: 'Revoke an MCP activity key by ID',
)]
final class ActivityKeyRevokeCommand
{
    public function __construct(
        private readonly ActivityKeys $keys,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('8-character hex key ID')]
        string $id,
    ): int {
        if (!$this->keys->revoke(trim($id))) {
            $io->error(sprintf('MCP activity key not found: %s', $id));

            return Command::FAILURE;
        }
        $io->success(sprintf('Revoked MCP activity key %s.', $id));

        return Command::SUCCESS;
    }
}
