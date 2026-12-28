<?php

declare(strict_types=1);

namespace App\Tests\Entities\PhpRuntime;

use App\Entities\PhpRuntime\PhpSecurityFixes;
use App\Service\PhpRequirementResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class PhpSecurityFixesTest extends TestCase
{
    #[DataProvider('endingVersions')]
    public function testPhp82IsWarnedAboutWithItsDateAndWhatToDo(string $version): void
    {
        $warning = (string) PhpSecurityFixes::warning($version, 'fpm-fcgi');

        self::assertStringStartsWith('This website runs on PHP '.$version.'.', $warning);
        self::assertStringContainsString('no security fixes for PHP 8.2 after December 31, 2026', $warning);
        self::assertStringContainsString('This release still works on it', $warning);
        self::assertStringContainsString('to PHP 8.3, which this release is tested on', $warning);
    }

    /** @return iterable<string, array{string}> */
    public static function endingVersions(): iterable
    {
        yield 'first release' => ['8.2.0'];
        yield 'later release' => ['8.2.30'];
        yield 'distribution build' => ['8.2.37-1~deb12u1'];
    }

    #[DataProvider('otherVersions')]
    public function testOtherVersionsAreNotWarnedAbout(string $version): void
    {
        self::assertNull(PhpSecurityFixes::warning($version, 'fpm-fcgi'));
    }

    /** @return iterable<string, array{string}> */
    public static function otherVersions(): iterable
    {
        yield 'too old, which the version check refuses' => ['8.1.34'];
        yield 'recommended' => ['8.3.0'];
        yield 'newer' => ['8.5.1'];
        yield 'a longer number that starts the same' => ['8.20.1'];
    }

    public function testTheCommandLineIsNamedBecauseItCanRunAnotherPhpThanTheWebsite(): void
    {
        self::assertStringStartsWith(
            'This command runs on PHP 8.2.30.',
            (string) PhpSecurityFixes::warning('8.2.30', 'cli'),
        );
    }

    public function testTheRecommendedVersionIsTheNewestOneTheWorkflowTests(): void
    {
        $workflow = Yaml::parseFile(dirname(__DIR__, 3).'/.github/workflows/ci.yml');
        $tested = $workflow['jobs']['php']['strategy']['matrix']['php'];
        usort($tested, 'version_compare');

        self::assertSame(end($tested), PhpSecurityFixes::TESTED_VERSION);
    }

    public function testTheWarningIsOnlyKeptWhileItsVersionIsSupported(): void
    {
        $minimum = PhpRequirementResolver::DEFAULT_MINIMUM_PHP_VERSION;

        self::assertTrue(
            version_compare(PhpSecurityFixes::ENDING_VERSION.'.99', $minimum, '>='),
            'PHP '.PhpSecurityFixes::ENDING_VERSION.' is refused now, so nobody can see this warning.',
        );
    }
}
