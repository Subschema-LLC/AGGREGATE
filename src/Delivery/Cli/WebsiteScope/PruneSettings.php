<?php

declare(strict_types=1);

namespace App\Delivery\Cli\WebsiteScope;

use App\Features\WebsiteScope\PruneScopeSettings\PruneScopeSettings;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * `app:website-scopes prune [--check]`: lists, or removes, the settings a
 * website or group sets to the same value as the broader setting.
 */
final class PruneSettings
{
    public function __construct(private readonly PruneScopeSettings $prune)
    {
    }

    public function run(SymfonyStyle $io, bool $check): int
    {
        $found = $this->prune->prune($check);
        if ($found === []) {
            $io->success('No website or group sets a value equal to the broader setting.');

            return Command::SUCCESS;
        }
        $io->table(
            ['Scope', 'Name', 'Settings equal to the broader value'],
            array_map(
                static fn (array $item): array => [
                    $item['scope'],
                    $item['name'],
                    implode(', ', $item['keys']),
                ],
                $found,
            ),
        );
        $io->success($check
            ? 'Nothing was changed. Run prune without --check to remove these, so they follow '
                .'the broader setting again.'
            : 'Removed these settings. Each one now follows the broader setting, with the '
                .'same value as before.');

        return Command::SUCCESS;
    }
}
