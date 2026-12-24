<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Delivery\Cli\TrafficClassification\LogKeyCreateCommand;
use App\Delivery\Cli\TrafficClassification\LogKeyListCommand;
use App\Delivery\Cli\TrafficClassification\LogKeyRevokeCommand;
use App\Entities\TrafficClass\LogIngestionAccess;
use App\Features\TrafficClassification\LogIngestKeys\LogIngestKeys;
use App\Integrations\TrafficLogs\FileLogIngestKeyStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

final class LogKeyCommandsTest extends TestCase
{
    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir().'/aggregate-log-key-cmd-'.bin2hex(random_bytes(5));
        mkdir($this->projectDir.'/config/secrets', 0700, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    public function testCreateListAndRevokeKeyViaCommands(): void
    {
        $access = $this->createStub(LogIngestionAccess::class);
        $access->method('isRegistered')->willReturnCallback(
            static fn (string $token): bool => $token === 'site-a',
        );
        $keys = new LogIngestKeys(new FileLogIngestKeyStore($this->projectDir), $access);

        $create = new CommandTester(new Command(null, new LogKeyCreateCommand($keys)));
        $exit = $create->execute([
            '--website' => 'site-a',
            '--name' => 'Logpush',
            '--json' => true,
        ]);
        self::assertSame(Command::SUCCESS, $exit);
        $created = json_decode($create->getDisplay(), true, 8, JSON_THROW_ON_ERROR);
        self::assertSame('site-a', $created['website_token']);
        self::assertStringStartsWith('agglog_'.$created['id'].'_', $created['secret']);

        self::assertSame(Command::FAILURE, $create->execute(['--website' => 'site-aa']));
        self::assertStringContainsString('No registered website', $create->getDisplay());

        $list = new CommandTester(new Command(null, new LogKeyListCommand($keys)));
        self::assertSame(Command::SUCCESS, $list->execute([]));
        self::assertStringContainsString($created['id'], $list->getDisplay());
        self::assertStringNotContainsString($created['secret'], $list->getDisplay());

        $revoke = new CommandTester(new Command(null, new LogKeyRevokeCommand($keys)));
        self::assertSame(Command::SUCCESS, $revoke->execute(['id' => $created['id']]));
        self::assertSame(Command::FAILURE, $revoke->execute(['id' => $created['id']]));
    }
}
