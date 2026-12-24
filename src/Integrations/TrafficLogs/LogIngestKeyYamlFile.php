<?php

declare(strict_types=1);

namespace App\Integrations\TrafficLogs;

use App\Entities\TrafficClass\LogIngestKey;
use App\Service\Operations\ConfigurationChanges;
use Symfony\Component\Yaml\Yaml;

/**
 * Atomic, locked YAML persistence for hashed log ingestion keys under
 * config/secrets/log-ingest-keys.yaml.
 */
final class LogIngestKeyYamlFile
{
    public const ID_PATTERN = '/^[a-f0-9]{8}$/D';
    private const HASH_PATTERN = '/^sha256:[a-f0-9]{64}$/D';

    /** @param string $name the file as the audit trail names it */
    public function __construct(
        private readonly string $path,
        private readonly string $name,
    ) {
    }

    /**
     * @return array<string, LogIngestKey>
     */
    public function read(): array
    {
        if (!is_file($this->path)) {
            return [];
        }
        $raw = @file_get_contents($this->path);
        if ($raw === false) {
            throw new \RuntimeException('Could not read log ingestion keys file.');
        }
        if (trim($raw) === '') {
            return [];
        }
        $data = Yaml::parse($raw);
        if (!is_array($data)) {
            throw new \RuntimeException('Log ingestion keys file must be a YAML mapping.');
        }
        $entries = $data['keys'] ?? [];
        if (!is_array($entries)) {
            throw new \RuntimeException('Log ingestion keys entry must be a mapping.');
        }

        $keys = [];
        foreach ($entries as $id => $row) {
            // PHP turns an ID of only digits into an integer array key.
            $id = (string) $id;
            if (preg_match(self::ID_PATTERN, $id) !== 1 || !is_array($row)) {
                throw new \RuntimeException('Invalid log ingestion key entry.');
            }
            $keys[$id] = self::parseEntry($id, $row);
        }

        return $keys;
    }

    /**
     * @param array<string, LogIngestKey> $keys
     */
    public function write(array $keys): void
    {
        $before = $this->read();
        $rows = [];
        foreach ($keys as $id => $key) {
            $rows[$id] = [
                'website_token' => $key->websiteToken,
                'name' => $key->name,
                'hash' => $key->hash,
                'created_at' => $key->createdAt->format(\DateTimeInterface::ATOM),
                'expires_at' => $key->expiresAt?->format(\DateTimeInterface::ATOM),
            ];
        }
        $dir = $this->ensureDirectory();
        $tmp = tempnam($dir, '.log-keys-');
        if ($tmp === false) {
            throw new \RuntimeException('Could not create temporary key file.');
        }
        $yaml = Yaml::dump(['keys' => $rows], 4);
        if (file_put_contents($tmp, $yaml, LOCK_EX) === false) {
            @unlink($tmp);
            throw new \RuntimeException('Could not write log ingestion keys file.');
        }
        @chmod($tmp, 0600);
        if (!@rename($tmp, $this->path)) {
            @unlink($tmp);
            throw new \RuntimeException('Could not save log ingestion keys file.');
        }
        ConfigurationChanges::record($this->name, array_map(
            static fn (string|int $id): string => 'keys.'.$id,
            array_keys(array_diff_key($before, $keys) + array_diff_key($keys, $before)),
        ));
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function withLock(callable $callback): mixed
    {
        $this->ensureDirectory();
        $lock = @fopen($this->path.'.lock', 'c');
        if ($lock === false) {
            throw new \RuntimeException('Could not lock log ingestion keys file.');
        }
        try {
            if (!flock($lock, LOCK_EX)) {
                throw new \RuntimeException('Could not acquire lock on log ingestion keys.');
            }

            return $callback();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function ensureDirectory(): string
    {
        $dir = dirname($this->path);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('Could not create config/secrets directory.');
        }

        return $dir;
    }

    /**
     * @param array<mixed> $row
     */
    private static function parseEntry(string $id, array $row): LogIngestKey
    {
        $website = $row['website_token'] ?? null;
        $name = $row['name'] ?? null;
        $hash = $row['hash'] ?? null;
        $createdAt = $row['created_at'] ?? null;
        $expiresAt = $row['expires_at'] ?? null;
        if (
            !is_string($website) || $website === ''
            || !is_string($name) || $name === ''
            || !is_string($hash) || preg_match(self::HASH_PATTERN, $hash) !== 1
            || !is_string($createdAt)
        ) {
            throw new \RuntimeException(sprintf('Invalid log ingestion key "%s".', $id));
        }
        $expires = null;
        if ($expiresAt !== null) {
            if (!is_string($expiresAt)) {
                throw new \RuntimeException(sprintf('Invalid expiry on log key "%s".', $id));
            }
            $expires = new \DateTimeImmutable($expiresAt);
        }

        return new LogIngestKey(
            id: $id,
            websiteToken: $website,
            name: $name,
            hash: $hash,
            createdAt: new \DateTimeImmutable($createdAt),
            expiresAt: $expires,
        );
    }
}
