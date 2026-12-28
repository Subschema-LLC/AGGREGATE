<?php

declare(strict_types=1);

namespace App\Integrations\TrafficLogs;

use App\Entities\TrafficClass\IngestKey;
use App\Entities\TrafficClass\IngestKeyStore;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Manages hashed write-only per-website ingestion keys stored in one file in
 * config/secrets (preserved across updates, never shipped): access-log keys in
 * log-ingest-keys.yaml unless told otherwise. The prefix a secret starts with
 * says which kind it is, so a key for one kind is never accepted for another.
 */
final class FileIngestKeyStore implements IngestKeyStore
{
    public const FILE = 'config/secrets/log-ingest-keys.yaml';
    public const PREFIX = 'agglog_';
    public const MAX_KEYS = 200;
    public const MAX_NAME = 80;
    private const SECRET_PATTERN = '/^([a-z]+_)([a-f0-9]{8})_([A-Za-z0-9_-]{43})$/D';

    private readonly IngestKeyYamlFile $file;

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        private readonly string $name = self::FILE,
        private readonly string $prefix = self::PREFIX,
    ) {
        $this->file = new IngestKeyYamlFile($this->path(), $name);
    }

    public function path(): string
    {
        return $this->projectDir.'/'.$this->name;
    }

    public function list(): array
    {
        return $this->file->read();
    }

    public function find(string $id): ?IngestKey
    {
        return $this->list()[$id] ?? null;
    }

    public function authenticate(
        #[\SensitiveParameter] string $presented,
        \DateTimeImmutable $now,
    ): ?IngestKey {
        $hash = self::hash($presented);
        if (preg_match(self::SECRET_PATTERN, $presented, $matches) !== 1
            || $matches[1] !== $this->prefix) {
            return null;
        }
        $key = $this->find($matches[2]);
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
                throw new \RuntimeException('Maximum number of ingestion keys reached.');
            }
            $id = self::newId($keys);
            $random = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $secret = $this->prefix.$id.'_'.$random;
            $key = new IngestKey(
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
        if (preg_match(IngestKeyYamlFile::ID_PATTERN, $id) !== 1) {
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

    /** @param array<string, IngestKey> $existing */
    private static function newId(array $existing): string
    {
        do {
            $id = bin2hex(random_bytes(4));
        } while (isset($existing[$id]));

        return $id;
    }
}
