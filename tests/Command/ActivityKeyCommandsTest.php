<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Delivery\Cli\McpActivity\ActivityKeyCreateCommand;
use App\Delivery\Cli\McpActivity\ActivityKeyListCommand;
use App\Delivery\Cli\McpActivity\ActivityKeyRevokeCommand;
use App\Entities\McpActivity\ActivityAccess;
use App\Entities\McpActivity\BatchId;
use App\Features\McpActivity\ActivityKeys\ActivityKeys;
use App\Integrations\TrafficLogs\FileIngestKeyStore;
use App\Tests\Support\ActivityDatabase;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

final class ActivityKeyCommandsTest extends TestCase
{
    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir().'/aggregate-activity-key-cmd-'.bin2hex(random_bytes(5));
        mkdir($this->projectDir.'/config/secrets', 0700, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    public function testAKeyIsCreatedListedWithWhenItLastSentAndRevoked(): void
    {
        $access = $this->createStub(ActivityAccess::class);
        $access->method('isRegistered')->willReturnCallback(
            static fn (string $token): bool => $token === 'site-a',
        );
        $database = new ActivityDatabase();
        $keys = new ActivityKeys(
            new FileIngestKeyStore($this->projectDir, 'config/secrets/mcp-activity-keys.yaml', 'aggactivity_'),
            $access,
            $database->store,
        );

        $create = new CommandTester(new Command(null, new ActivityKeyCreateCommand($keys)));
        self::assertSame(Command::SUCCESS, $create->execute(['--website' => 'site-a', '--json' => true]));
        $created = json_decode($create->getDisplay(), true, 8, JSON_THROW_ON_ERROR);
        self::assertStringStartsWith('aggactivity_'.$created['id'].'_', $created['secret']);
        self::assertSame(Command::FAILURE, $create->execute(['--website' => 'site-aa']));
        self::assertStringContainsString('No registered website', $create->getDisplay());
        self::assertSame(Command::FAILURE, $create->execute(['--website' => 'site-a', '--expires' => 'someday']));

        $list = new CommandTester(new Command(null, new ActivityKeyListCommand($keys)));
        self::assertSame(Command::SUCCESS, $list->execute([]));
        self::assertStringContainsString('nothing yet', $list->getDisplay());
        self::assertStringNotContainsString($created['secret'], $list->getDisplay());

        $batch = BatchId::fromHeader('a-batch-id-long-enough');
        self::assertNotNull($batch);
        $sent = new \DateTimeImmutable('2026-12-28T10:41:00Z');
        $database->store->saveBatch('site-a', $created['id'], $batch, [], $sent);
        $list->execute([]);
        self::assertStringContainsString('2026-12-28T10:00:00', $list->getDisplay());

        $revoke = new CommandTester(new Command(null, new ActivityKeyRevokeCommand($keys)));
        self::assertSame(Command::SUCCESS, $revoke->execute(['id' => $created['id']]));
        self::assertSame(Command::FAILURE, $revoke->execute(['id' => $created['id']]));
    }
}
