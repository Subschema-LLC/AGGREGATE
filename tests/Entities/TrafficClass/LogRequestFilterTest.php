<?php

declare(strict_types=1);

namespace App\Tests\Entities\TrafficClass;

use App\Entities\TrafficClass\LogRequestFilter;
use App\Entities\TrafficClass\ParsedLogLine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LogRequestFilterTest extends TestCase
{
    #[DataProvider('keptProvider')]
    public function testKeepsPagesAndAgentReadableDocuments(
        string $method,
        string $target,
        int $status,
        string $expectedPath,
    ): void {
        $line = new ParsedLogLine($method, $target, $status, 'GPTBot/1.1', '198.51.100.1');

        self::assertSame($expectedPath, LogRequestFilter::pagePath($line));
    }

    /** @return iterable<string, array{string, string, int, string}> */
    public static function keptProvider(): iterable
    {
        yield 'root' => ['GET', '/', 200, '/'];
        yield 'page-with-query' => ['GET', '/docs/guide?token=secret#intro', 200, '/docs/guide'];
        yield 'html' => ['GET', '/about.html', 200, '/about.html'];
        yield 'json' => ['GET', '/api/catalog.json?v=2', 200, '/api/catalog.json'];
        yield 'markdown' => ['GET', '/README.md', 200, '/README.md'];
        yield 'llms-txt' => ['GET', '/llms.txt', 200, '/llms.txt'];
        yield 'llms-full-txt' => ['GET', '/llms-full.txt', 200, '/llms-full.txt'];
        yield 'status-206' => ['GET', '/docs', 206, '/docs'];
    }

    #[DataProvider('skippedProvider')]
    public function testSkipsNonGetErrorsAssetsRobotsAndSitemaps(
        string $method,
        string $target,
        int $status,
    ): void {
        $line = new ParsedLogLine($method, $target, $status, 'GPTBot/1.1', '198.51.100.1');

        self::assertNull(LogRequestFilter::pagePath($line));
    }

    /** @return iterable<string, array{string, string, int}> */
    public static function skippedProvider(): iterable
    {
        yield 'post' => ['POST', '/submit', 200];
        yield 'head' => ['HEAD', '/', 200];
        yield 'redirect' => ['GET', '/old', 301];
        yield 'not-found' => ['GET', '/missing', 404];
        yield 'error' => ['GET', '/boom', 500];
        yield 'image' => ['GET', '/assets/logo.png', 200];
        yield 'stylesheet' => ['GET', '/assets/site.css?v=1', 200];
        yield 'script' => ['GET', '/assets/app.js', 200];
        yield 'font' => ['GET', '/fonts/sans.woff2', 200];
        yield 'robots' => ['GET', '/robots.txt', 200];
        yield 'sitemap' => ['GET', '/sitemap.xml', 200];
        yield 'sitemap-index' => ['GET', '/sitemap_index.xml', 200];
        yield 'post-sitemap' => ['GET', '/post-sitemap.xml', 200];
    }
}
