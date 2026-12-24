<?php

declare(strict_types=1);

namespace App\Tests\Integrations\TrafficLogs;

use App\Integrations\TrafficLogs\FileLogIngestKeyStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class FileLogIngestKeyStoreTest extends TestCase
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
        $store = new FileLogIngestKeyStore($this->projectDir);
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
        $store = new FileLogIngestKeyStore($this->projectDir);
        $now = new \DateTimeImmutable('2026-12-24T10:00:00Z');

        $this->expectException(\InvalidArgumentException::class);
        $store->create('site-a', 'Expired', $now, $now->modify('-1 minute'));
    }

    public function testCorruptFileThrowsInsteadOfAuthenticating(): void
    {
        $store = new FileLogIngestKeyStore($this->projectDir);
        file_put_contents($store->path(), "keys:\n  bad_id: nope\n");

        $this->expectException(\RuntimeException::class);
        $store->list();
    }
}
