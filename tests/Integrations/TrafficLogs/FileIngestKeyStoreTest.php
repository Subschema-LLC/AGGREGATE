<?php

declare(strict_types=1);

namespace App\Tests\Integrations\TrafficLogs;

use App\Entities\TrafficClass\IngestKey;
use App\Integrations\TrafficLogs\FileIngestKeyStore;
use App\Integrations\TrafficLogs\IngestKeyYamlFile;
use App\Service\Operations\ConfigurationChanges;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class FileIngestKeyStoreTest extends TestCase
{
    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir().'/aggregate-log-keys-'.bin2hex(random_bytes(5));
        mkdir($this->projectDir.'/config/secrets', 0700, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    public function testCreateListAuthenticateAndRevokeWithoutStoringPlaintext(): void
    {
        $store = new FileIngestKeyStore($this->projectDir);
        $now = new \DateTimeImmutable('2026-12-24T10:00:00Z');

        $created = $store->create(
            'site-a',
            'Cloudflare Logpush',
            $now,
            $now->modify('+30 days'),
        );
        $key = $created['key'];
        $secret = $created['secret'];

        self::assertStringStartsWith('agglog_'.$key->id.'_', $secret);
        $raw = (string) file_get_contents($store->path());
        self::assertStringNotContainsString($secret, $raw);
        self::assertStringContainsString('sha256:', $raw);
        self::assertSame(0600, fileperms($store->path()) & 0777);

        self::assertArrayHasKey($key->id, $store->list());
        self::assertNotNull($store->authenticate($secret, $now));
        self::assertNull($store->authenticate($secret.'x', $now));
        self::assertNull($store->authenticate('invalid', $now));
        self::assertNull($store->authenticate($secret, $now->modify('+31 days')));

        self::assertTrue($store->revoke($key->id));
        self::assertFalse($store->revoke($key->id));
        self::assertNull($store->authenticate($secret, $now));
    }

    public function testRejectsInvalidExpiryAndEmptyWebsite(): void
    {
        $store = new FileIngestKeyStore($this->projectDir);
        $now = new \DateTimeImmutable('2026-12-24T10:00:00Z');

        $this->expectException(\InvalidArgumentException::class);
        $store->create('site-a', 'Expired', $now, $now->modify('-1 minute'));
    }

    #[DataProvider('numericIds')]
    public function testAKeyWhoseIdLooksLikeANumberCanBeUsedAndRevoked(string $id): void
    {
        $store = new FileIngestKeyStore($this->projectDir);
        $now = new \DateTimeImmutable('2026-12-24T10:00:00Z');
        $secret = 'agglog_'.$id.'_'.str_repeat('a', 43);
        $hash = 'sha256:'.hash('sha256', $secret);
        $key = new IngestKey($id, 'site-a', 'Numeric', $hash, $now, null);
        (new IngestKeyYamlFile($store->path(), FileIngestKeyStore::FILE))->write([$id => $key]);

        self::assertSame($id, $store->authenticate($secret, $now)?->id);
        $store->create('site-b', 'Another', $now);
        self::assertCount(2, $store->list());
        self::assertTrue($store->revoke($id));
        self::assertNull($store->authenticate($secret, $now));
    }

    public static function numericIds(): iterable
    {
        yield 'only digits' => ['22718808'];
        yield 'leading zero' => ['01234567'];
        yield 'exponent' => ['12345e67'];
    }

    public function testAKeyOfOneKindIsNeverAcceptedForAnother(): void
    {
        $now = new \DateTimeImmutable('2026-12-24T10:00:00Z');
        $logs = new FileIngestKeyStore($this->projectDir);
        $other = new FileIngestKeyStore($this->projectDir, 'config/secrets/other-keys.yaml', 'aggother_');
        $logSecret = $logs->create('site-a', 'Logs', $now)['secret'];
        $otherSecret = $other->create('site-a', 'Other', $now)['secret'];

        self::assertStringStartsWith('aggother_', $otherSecret);
        self::assertNotNull($logs->authenticate($logSecret, $now));
        self::assertNotNull($other->authenticate($otherSecret, $now));
        self::assertNull($logs->authenticate($otherSecret, $now));
        self::assertNull($other->authenticate($logSecret, $now));
        // Not even when an entry is copied into the wrong file.
        copy($logs->path(), $other->path());
        self::assertNull($other->authenticate($logSecret, $now));
    }

    public function testCorruptFileThrowsInsteadOfAuthenticating(): void
    {
        $store = new FileIngestKeyStore($this->projectDir);
        file_put_contents($store->path(), "keys:\n  bad_id: nope\n");

        $this->expectException(\RuntimeException::class);
        $store->list();
    }

    public function testCreatingAndRevokingNamesTheKeyInTheAuditTrailButNoSecret(): void
    {
        $store = new FileIngestKeyStore($this->projectDir);
        ConfigurationChanges::start();
        $created = $store->create('site-a', 'Worker', new \DateTimeImmutable('2026-12-24'));
        $changes = ConfigurationChanges::finish();
        $id = $created['key']->id;

        self::assertSame([FileIngestKeyStore::FILE => ['keys.'.$id]], $changes);

        ConfigurationChanges::start();
        $store->revoke($id);
        self::assertSame([FileIngestKeyStore::FILE => ['keys.'.$id]], ConfigurationChanges::finish());
    }
}
