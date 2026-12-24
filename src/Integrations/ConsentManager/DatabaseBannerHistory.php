<?php

declare(strict_types=1);

namespace App\Integrations\ConsentManager;

use App\Entities\ConsentBanner\BannerContent;
use App\Entities\ConsentBanner\BannerHistory;
use App\Entities\ConsentBanner\BannerRecord;
use App\Entities\ConsentBanner\BannerVersion;
use App\Entities\ConsentBanner\HostedBanner;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;

/**
 * The private consent_banner_history table, one row per version, and
 * consent_banner_scripts, one row per script that any version used. Rows are
 * added and read, never changed or removed. Both contents are stored as ASCII
 * JSON, so every engine returns them byte for byte whatever its character set.
 */
final class DatabaseBannerHistory implements BannerHistory
{
    private const HISTORY = 'consent_banner_history';
    private const SCRIPTS = 'consent_banner_scripts';

    public function __construct(private readonly Connection $connection)
    {
    }

    public function latestFingerprint(string $siteId, HostedBanner $banner): ?string
    {
        $fingerprint = $this->connection->createQueryBuilder()
            ->select('fingerprint')
            ->from(self::HISTORY)
            ->where('site_id = :site')
            ->andWhere('banner = :banner')
            ->orderBy('id', 'DESC')
            ->setMaxResults(1)
            ->setParameter('site', $siteId)
            ->setParameter('banner', $banner->value)
            ->executeQuery()
            ->fetchOne();

        return $fingerprint === false ? null : (string) $fingerprint;
    }

    public function add(BannerVersion $version, \DateTimeImmutable $firstServed): void
    {
        $content = $version->content;
        if ($content !== null) {
            $this->keepScript($content);
        }
        $this->connection->insert(self::HISTORY, [
            'site_id' => $version->siteId,
            'banner' => $version->banner->value,
            'first_served_at' => $firstServed->setTimezone(new \DateTimeZone('UTC')),
            'website' => mb_substr($version->website, 0, 255),
            'release_version' => mb_substr($version->release, 0, 64),
            'fingerprint' => $version->fingerprint(),
            'settings' => $content?->settingsJson(),
            'script_hash' => $content?->scriptHash(),
        ], ['first_served_at' => Types::DATETIME_IMMUTABLE]);
    }

    public function records(string $siteId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, banner, first_served_at, website, release_version, fingerprint, script_hash'
            .' FROM '.self::HISTORY.' WHERE site_id = :site ORDER BY id',
            ['site' => $siteId],
        );

        return array_map(fn (array $row): BannerRecord => new BannerRecord(
            (int) $row['id'],
            $siteId,
            HostedBanner::from((string) $row['banner']),
            (string) $row['website'],
            (string) $row['release_version'],
            (string) $row['fingerprint'],
            $row['script_hash'] === null,
            $this->time($row['first_served_at']),
        ), $rows);
    }

    public function content(int $id): ?BannerContent
    {
        $row = $this->connection->fetchAssociative(
            'SELECT h.settings, s.content FROM '.self::HISTORY.' h'
            .' INNER JOIN '.self::SCRIPTS.' s ON s.script_hash = h.script_hash WHERE h.id = :id',
            ['id' => $id],
        );
        if ($row === false) {
            return null;
        }
        $settings = json_decode((string) $row['settings'], true, 32, JSON_THROW_ON_ERROR);

        return new BannerContent(
            $settings,
            (string) json_decode((string) $row['content'], true, 2, JSON_THROW_ON_ERROR),
        );
    }

    private function keepScript(BannerContent $content): void
    {
        $hash = $content->scriptHash();
        $known = $this->connection->fetchOne(
            'SELECT COUNT(*) FROM '.self::SCRIPTS.' WHERE script_hash = :hash',
            ['hash' => $hash],
        );
        if ((int) $known > 0) {
            return;
        }
        try {
            $this->connection->insert(self::SCRIPTS, [
                'script_hash' => $hash,
                'content' => json_encode($content->script, JSON_UNESCAPED_SLASHES
                    | JSON_THROW_ON_ERROR),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Another request kept the same script a moment ago.
        }
    }

    private function time(mixed $value): \DateTimeImmutable
    {
        $time = $this->connection->convertToPHPValue($value, Types::DATETIME_IMMUTABLE);
        if (!$time instanceof \DateTimeImmutable) {
            throw new \UnexpectedValueException('A banner version has no time.');
        }

        // Stored in UTC without a zone; read back as UTC whatever PHP's default is.
        return new \DateTimeImmutable($time->format('Y-m-d H:i:s'), new \DateTimeZone('UTC'));
    }
}
