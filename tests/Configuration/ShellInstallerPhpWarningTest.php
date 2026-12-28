<?php

declare(strict_types=1);

namespace App\Tests\Configuration;

use App\Entities\PhpRuntime\PhpSecurityFixes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/** The shell installers print the same PHP advice as the setup page and never stop for it. */
final class ShellInstallerPhpWarningTest extends TestCase
{
    #[DataProvider('installers')]
    public function testTheInstallerPrintsTheWarningAndContinues(string $installer): void
    {
        $root = dirname(__DIR__, 2);
        $output = $this->runWarning($installer, $root);
        $warning = PhpSecurityFixes::warning(\PHP_VERSION, 'cli');

        self::assertStringContainsString('CONTINUED', $output);
        self::assertSame($warning !== null, str_contains($output, (string) ($warning ?? 'PHP project')));
    }

    #[DataProvider('installers')]
    public function testAMissingFileDoesNotStopTheInstaller(string $installer): void
    {
        self::assertSame("CONTINUED\n", $this->runWarning($installer, sys_get_temp_dir()));
    }

    /** @return iterable<string, array{string}> */
    public static function installers(): iterable
    {
        yield 'install.sh' => ['install.sh'];
        yield 'plesk-setup.sh' => ['plesk-setup.sh'];
    }

    private function runWarning(string $installer, string $directory): string
    {
        $script = (string) file_get_contents(dirname(__DIR__, 2).'/'.$installer);
        self::assertSame(1, preg_match('/^PHP_WARNING=.*?^fi$/ms', $script, $block));

        // Only the advice runs: no installation step, and the PHP running the tests.
        $process = new Process(
            ['bash', '-c', "set -e\nphp() { \"\$TEST_PHP\" \"\$@\"; }\n".$block[0]."\necho CONTINUED\n"],
            $directory,
            ['TEST_PHP' => \PHP_BINARY],
        );
        $process->mustRun();

        return $process->getOutput();
    }
}
