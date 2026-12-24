<?php

declare(strict_types=1);

namespace App\Entities\TrafficClass;

/**
 * Extra automation signals used when classifying server or CDN access logs.
 *
 * The browser classifier leaves HTTP libraries and empty User-Agents as human
 * because server-side callers and privacy tools can hit the tracker without
 * one. In access logs the rule is "keep only non-human", so those callers need
 * to be recognized here without changing browser classification.
 */
final class LogAutomation
{
    /** pattern => [token label, operator|null] */
    private const CLIENTS = [
        '/^curl(?:\/|$|\s)/i' => ['curl', null],
        '/\bpython-requests(?:\/|$|\s)/i' => ['python-requests', null],
        '/\bpython-urllib(?:\/|$|\s)/i' => ['python-urllib', null],
        '/\bpython-httpx(?:\/|$|\s)/i' => ['python-httpx', null],
        '/\baiohttp(?:\/|$|\s)/i' => ['aiohttp', null],
        '/\bGo-http-client(?:\/|$|\s)/i' => ['Go-http-client', null],
        '/\bnode-fetch(?:\/|$|\s)/i' => ['node-fetch', null],
        '/\bundici(?:\/|$|\s)/i' => ['undici', null],
        '/\baxios(?:\/|$|\s)/i' => ['axios', null],
        '/\bClaude[ -]Code(?:\/|$|\s)/i' => ['Claude Code', 'anthropic'],
        '/\bclaude-cli(?:\/|$|\s)/i' => ['claude-cli', 'anthropic'],
        '/\bwget(?:\/|$|\s)/i' => ['wget', null],
        '/\blibwww-perl(?:\/|$|\s)/i' => ['libwww-perl', null],
        '/\bScrapy(?:\/|$|\s)/i' => ['Scrapy', null],
        '/\bokhttp(?:\/|$|\s)/i' => ['okhttp', null],
        '/\bApache-HttpClient(?:\/|$|\s)/i' => ['Apache-HttpClient', null],
        '/\bJava\/\d/i' => ['Java', null],
        '/\bFaraday(?:\/|$|\s)/i' => ['Faraday', null],
        '/\bHTTParty(?:\/|$|\s)/i' => ['HTTParty', null],
        '/\bRestSharp(?:\/|$|\s)/i' => ['RestSharp', null],
        '/\bDeno(?:\/|$|\s)/i' => ['Deno', null],
        '/\bBun\/\d/i' => ['Bun', null],
        '/\bDart\/\d/i' => ['Dart', null],
    ];

    /**
     * Refines a browser-oriented classification for an access log line.
     * Already-automated results are kept as they are.
     */
    public static function refine(Classification $classification, string $userAgent): Classification
    {
        if ($classification->class->isAutomated()) {
            return $classification;
        }
        $trimmed = trim(substr($userAgent, 0, KnownAgents::MAX_LENGTH));
        if ($trimmed === '') {
            return new Classification(
                TrafficClass::Automation,
                Confidence::Inferred,
                null,
                ['The log line has no User-Agent.'],
            );
        }
        $client = self::matchClient($trimmed);
        if ($client !== null) {
            return new Classification(
                TrafficClass::Automation,
                Confidence::Declared,
                $client['operator'],
                [sprintf(
                    'The User-Agent names HTTP client or CLI tool %s; the address is not verified.',
                    $client['token'],
                )],
            );
        }

        return $classification;
    }

    /** @return array{token: string, operator: ?string}|null */
    public static function matchClient(string $userAgent): ?array
    {
        foreach (self::CLIENTS as $pattern => [$token, $operator]) {
            if (preg_match($pattern, $userAgent) === 1) {
                return ['token' => $token, 'operator' => $operator];
            }
        }

        return null;
    }
}
