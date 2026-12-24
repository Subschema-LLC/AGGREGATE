<?php

declare(strict_types=1);

namespace App\Delivery\Cli\ConsentManager;

use App\Features\ConsentManager\ShowPastBanner\BannerPeriod;
use App\Features\ConsentManager\ShowPastBanner\ShowPastBanner;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Lists the consent banners a website's visitors were shown, with the dates of
 * each, and writes one of them to an HTML file that opens on its own.
 */
#[AsCommand(
    name: 'app:consent:history',
    description: 'List a website\'s past consent banners, or write one to an HTML file',
)]
final class HistoryCommand
{
    public function __construct(private readonly ShowPastBanner $past)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('The website script ID; app:tag-manager:sites lists them')]
        string $site,
        #[Option('Only banners served on this day, YYYY-MM-DD in UTC')]
        string $on = '',
        #[Option('The ID of one banner in the list')]
        string $id = '',
        #[Option('Write the banner with --id to this new HTML file')]
        string $output = '',
        #[Option('List as JSON')]
        bool $json = false,
    ): int {
        if (($id !== '') !== ($output !== '')) {
            $io->error('Use --id and --output together to write one banner to a file.');

            return Command::INVALID;
        }
        if ($output !== '') {
            return $this->write($io, $site, (int) $id, $output);
        }
        $day = $on === '' ? null : self::day($on);
        if ($on !== '' && $day === null) {
            $io->error('Give the day as YYYY-MM-DD, such as 2026-12-31.');

            return Command::INVALID;
        }
        $periods = $this->past->periods($site, $day);
        if ($json) {
            $io->writeln(
                json_encode(array_map(self::row(...), $periods), JSON_THROW_ON_ERROR
                    | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                SymfonyStyle::OUTPUT_RAW,
            );

            return Command::SUCCESS;
        }
        if ($periods === []) {
            $io->text($day === null
                ? 'No banner is kept for this website ID. A banner is kept once a visitor\'s '
                    .'browser has loaded it.'
                : 'No banner is kept for that day. Leave out --on to see when the history starts.');

            return Command::SUCCESS;
        }
        $io->table(
            ['ID', 'Banner', 'First served (UTC)', 'Served until (UTC)', 'Release', 'Fingerprint'],
            array_map(static fn (BannerPeriod $period): array => [
                $period->id,
                $period->label.($period->isOff ? ' (off)' : ''),
                $period->from->format('Y-m-d H:i:s'),
                $period->until?->format('Y-m-d H:i:s') ?? 'latest',
                OutputFormatter::escape($period->release),
                substr($period->fingerprint, 0, 12),
            ], $periods),
        );
        $io->text('Add --id=<ID> --output=<file>.html to see one as visitors saw it.');

        return Command::SUCCESS;
    }

    private function write(SymfonyStyle $io, string $site, int $id, string $output): int
    {
        $period = $this->past->period($site, $id);
        if ($period === null) {
            $io->error('This website has no banner with that ID.');

            return Command::FAILURE;
        }
        // Mode x never overwrites a file.
        $file = @fopen($output, 'x');
        if ($file === false) {
            $io->error('The file exists already or its folder cannot be written to.');

            return Command::FAILURE;
        }
        $page = $this->past->page($period);
        $written = fwrite($file, $page);
        fclose($file);
        if ($written !== strlen($page)) {
            $io->error('The file could not be written completely.');

            return Command::FAILURE;
        }
        $io->success('Banner written. Open the file in a browser.');

        return Command::SUCCESS;
    }

    /** @return array<string, bool|int|string|null> */
    private static function row(BannerPeriod $period): array
    {
        return [
            'id' => $period->id,
            'banner' => $period->banner,
            'off' => $period->isOff,
            'website' => $period->website,
            'first_served' => $period->from->format(\DateTimeInterface::ATOM),
            'served_until' => $period->until?->format(\DateTimeInterface::ATOM),
            'release' => $period->release,
            'fingerprint' => $period->fingerprint,
        ];
    }

    private static function day(string $value): ?\DateTimeImmutable
    {
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));

        return $day !== false && $day->format('Y-m-d') === $value ? $day : null;
    }
}
