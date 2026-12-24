<?php

declare(strict_types=1);

namespace App\Integrations\TrafficLogs;

use App\Entities\TrafficClass\LogIngestKey;
use App\Entities\TrafficClass\LogIngestKeyStore;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Manages hashed write-only per-website log ingestion keys stored in
 * config/secrets/log-ingest-keys.yaml (preserved across updates, never shipped).
 */
final class FileLogIngestKeyStore implements LogIngestKeyStore
{
    public const FILE = 'config/secrets/log-ingest-keys.yaml';
    public const PREFIX = 'agglog_';
    public const MAX_KEYS = 200;
    public const MAX_NAME = 80;
    private const SECRET_PATTERN = '/^agglog_([a-f0-9]{8})_([A-Za-z0-9_-]{43})$/D';

    private readonly LogIngestKeyYamlFile $file;

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
        $this->file = new LogIngestKeyYamlFile($this->projectDir.'/'.self::FILE);
    }

    public function path(): string
    {
        return $this->projectDir.'/'.self::FILE;
    }

    public function list(): array
    {
        return $this->file->read();
    }

    public function find(string $id): ?LogIngestKey
    {
        return $this->list()[$id] ?? null;
    }

    public function authenticate(
        #[\SensitiveParameter] string $presented,
        \DateTimeImmutable $now,
    ): ?LogIngestKey {
        $hash = self::hash($presented);
        if (preg_match(self::SECRET_PATTERN, $presented, $matches) !== 1) {
            return null;
        }
        $key = $this->find($matches[1]);
        if ($key === null || !hash_equals($key->hash, $hash) || $key->isExpired($now)) {
            return null;
        }

        return $key;
    }

    public function create(
        string $websiteToken,
        string $name,
        \DateTimeImmutable $now,
        ?\DateTimeImmutable $expiresAt = null,
    ): array {
        $websiteToken = trim($websiteToken);
        if ($websiteToken === '') {
            throw new \InvalidArgumentException('Website token is required.');
        }
        $name = self::cleanName($name);
        $createdAt = $now->setTimezone(new \DateTimeZone('UTC'));
        $expiresUtc = $expiresAt?->setTimezone(new \DateTimeZone('UTC'));
        if ($expiresUtc !== null && $expiresUtc <= $createdAt) {
            throw new \InvalidArgumentException('Expiry date must be in the future.');
        }

        return $this->file->withLock(function () use (
            $websiteToken,
            $name,
            $createdAt,
            $expiresUtc,
        ): array {
            $keys = $this->file->read();
            if (count($keys) >= self::MAX_KEYS) {
                throw new \RuntimeException('Maximum number of log ingestion keys reached.');
            }
            $id = self::newId($keys);
            $random = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $secret = self::PREFIX.$id.'_'.$random;
            $key = new LogIngestKey(
                id: $id,
                websiteToken: $websiteToken,
                name: $name,
                hash: self::hash($secret),
                createdAt: $createdAt,
                expiresAt: $expiresUtc,
            );
            $keys[$id] = $key;
            $this->file->write($keys);

            return ['key' => $key, 'secret' => $secret];
        });
    }

    public function revoke(string $id): bool
    {
        if (preg_match(LogIngestKeyYamlFile::ID_PATTERN, $id) !== 1) {
            return false;
        }

        return $this->file->withLock(function () use ($id): bool {
            $keys = $this->file->read();
            if (!isset($keys[$id])) {
                return false;
            }
            unset($keys[$id]);
            $this->file->write($keys);

            return true;
        });
    }

    private static function hash(#[\SensitiveParameter] string $secret): string
    {
        return 'sha256:'.hash('sha256', $secret);
    }

    private static function cleanName(string $name): string
    {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        if ($name === '' || mb_strlen($name) > self::MAX_NAME) {
            throw new \InvalidArgumentException(
                sprintf('Key name must be 1-%d characters.', self::MAX_NAME),
            );
        }

        return $name;
    }

    /** @param array<string, LogIngestKey> $existing */
    private static function newId(array $existing): string
    {
        do {
            $id = bin2hex(random_bytes(4));
        } while (isset($existing[$id]));

        return $id;
    }
}
