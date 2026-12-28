<?php

declare(strict_types=1);

namespace App\Features\TrafficClassification\MeasureLog;

use App\Entities\TrafficClass\BotUserAgents;
use App\Entities\TrafficClass\Classifier;
use App\Entities\TrafficClass\Confidence;
use App\Entities\TrafficClass\KnownAgents;
use App\Entities\TrafficClass\LogAutomation;
use App\Entities\TrafficClass\LogLineParser;
use App\Entities\TrafficClass\LogRequestRules;
use App\Entities\TrafficClass\LogRequestFilter;
use App\Entities\TrafficClass\PublishedRanges;
use App\Entities\TrafficClass\Signals;
use App\Entities\TrafficClass\TrafficClass;

/**
 * Reads access log lines in memory, classifies each page or document request,
 * and returns aggregate counts by class, operator, confidence and top pages.
 * Addresses, User-Agents and query strings are discarded and nothing is stored.
 */
final class MeasureLog
{
    public function __construct(
        private readonly PublishedRanges $ranges,
        private readonly BotUserAgents $bots,
        private readonly LogRequestRules $rules,
    ) {
    }

    /**
     * @param iterable<string> $lines
     *
     * @return array{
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
     * }
     */
    public function measure(iterable $lines, int $topPages = 20): array
    {
        $total = 0;
        $malformed = 0;
        $skipped = 0;
        $noUserAgent = 0;
        $measured = 0;
        $automated = 0;
        $byClass = self::emptyClassCounts();
        $byConfidence = self::emptyConfidenceCounts();
        $byOperator = [];
        $pages = [];

        foreach ($lines as $rawLine) {
            if (trim($rawLine) === '') {
                continue;
            }
            $total++;
            $parsed = LogLineParser::parse($rawLine);
            if ($parsed === null) {
                $malformed++;
                continue;
            }
            $logged = LogRequestFilter::pagePath($parsed);
            $path = $logged === null ? null : $this->rules->sanitize($logged);
            if ($path === null) {
                $skipped++;
                continue;
            }
            if ($parsed->userAgent === null) {
                $noUserAgent++;
                continue;
            }
            $measured++;
            $signals = new Signals(
                knownAgent: KnownAgents::match($parsed->userAgent),
                botUserAgent: $parsed->userAgent !== '' && $this->bots->isBot($parsed->userAgent),
                automationReported: false,
                ranges: $parsed->ip === '' ? [] : $this->ranges->sourcesContaining($parsed->ip),
            );
            $result = LogAutomation::refine(Classifier::classify($signals), $parsed->userAgent);
            $byClass[$result->class->value]++;
            $byConfidence[$result->confidence->value]++;
            if ($result->class->isAutomated()) {
                $automated++;
                $operator = $result->operator ?? 'unknown';
                $byOperator[$operator] = ($byOperator[$operator] ?? 0) + 1;
                $pages[$path] = ($pages[$path] ?? 0) + 1;
            }
        }

        arsort($byOperator);
        arsort($pages);
        $limit = max(0, $topPages);
        $top = [];
        foreach (array_slice($pages, 0, $limit, true) as $path => $count) {
            $top[] = ['path' => (string) $path, 'count' => $count];
        }

        return [
            'total_lines' => $total,
            'malformed_lines' => $malformed,
            'skipped_lines' => $skipped,
            'skipped_no_user_agent' => $noUserAgent,
            'measured_requests' => $measured,
            'human_requests' => $measured - $automated,
            'automated_requests' => $automated,
            'automated_share' => $measured > 0 ? round(($automated / $measured) * 100, 2) : 0.0,
            'by_class' => $byClass,
            'by_confidence' => $byConfidence,
            'by_operator' => $byOperator,
            'top_pages' => $top,
        ];
    }

    /** @return array<string, int> */
    private static function emptyClassCounts(): array
    {
        $counts = [];
        foreach (TrafficClass::cases() as $case) {
            $counts[$case->value] = 0;
        }

        return $counts;
    }

    /** @return array<string, int> */
    private static function emptyConfidenceCounts(): array
    {
        $counts = [];
        foreach (Confidence::cases() as $case) {
            $counts[$case->value] = 0;
        }

        return $counts;
    }
}
