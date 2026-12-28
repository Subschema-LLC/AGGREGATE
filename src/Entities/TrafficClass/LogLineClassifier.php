<?php

declare(strict_types=1);

namespace App\Entities\TrafficClass;

/**
 * Classifies one raw access-log line into either a LogEventRecord or a skip reason,
 * discarding IP addresses, User-Agents, query strings, and human traffic in memory.
 */
final class LogLineClassifier
{
    public const SKIP_MALFORMED = 'malformed_lines';
    public const SKIP_NON_PAGE = 'skipped_lines';
    public const SKIP_OTHER_HOST = 'skipped_other_host';
    public const SKIP_TIMESTAMP = 'skipped_timestamp';
    public const SKIP_OLD = 'skipped_old';
    public const SKIP_FUTURE = 'skipped_future';
    public const SKIP_NO_USER_AGENT = 'skipped_no_user_agent';
    public const SKIP_HUMAN = 'human_requests';

    /** A sender's clock may run this far ahead of this server's. */
    private const CLOCK_SKEW = '+5 minutes';

    public function __construct(
        private readonly PublishedRanges $ranges,
        private readonly BotUserAgents $bots,
        private readonly LogRequestRules $rules,
    ) {
    }

    /**
     * Returns a LogEventRecord for automated page/document requests, or one of
     * the SKIP_* constants when the line should be counted and discarded.
     */
    public function classify(
        string $websiteToken,
        string $rawLine,
        \DateTimeImmutable $now,
        \DateTimeImmutable $oldestAllowed,
    ): LogEventRecord|string {
        $parsed = LogLineParser::parse($rawLine);
        if ($parsed === null) {
            return self::SKIP_MALFORMED;
        }
        if ($parsed->host !== null && !$this->rules->acceptsHost($websiteToken, $parsed->host)) {
            return self::SKIP_OTHER_HOST;
        }
        $logged = LogRequestFilter::pagePath($parsed);
        $path = $logged === null ? null : $this->rules->sanitize($logged);
        if ($path === null || $this->rules->isExcluded($websiteToken, $path)) {
            return self::SKIP_NON_PAGE;
        }
        if ($parsed->userAgent === null) {
            return self::SKIP_NO_USER_AGENT;
        }
        $timestamp = LogTimestamp::parse($parsed->timestamp);
        if ($timestamp === null) {
            return self::SKIP_TIMESTAMP;
        }
        if ($timestamp < $oldestAllowed) {
            return self::SKIP_OLD;
        }
        if ($timestamp > $now->modify(self::CLOCK_SKEW)) {
            return self::SKIP_FUTURE;
        }
        // Never record an hour that has not begun here.
        $timestamp = min($timestamp, $now);

        $signals = new Signals(
            knownAgent: KnownAgents::match($parsed->userAgent),
            botUserAgent: $parsed->userAgent !== '' && $this->bots->isBot($parsed->userAgent),
            automationReported: false,
            ranges: $parsed->ip === '' ? [] : $this->ranges->sourcesContaining($parsed->ip),
        );
        $result = LogAutomation::refine(Classifier::classify($signals), $parsed->userAgent);
        if (!$result->class->isAutomated()) {
            return self::SKIP_HUMAN;
        }

        return new LogEventRecord(
            websiteToken: $websiteToken,
            eventName: 'log_'.$result->class->value,
            path: $path,
            hourStart: LogTimestamp::startOfHour($timestamp),
            confidence: $result->confidence->value,
            operator: $result->operator,
        );
    }
}
