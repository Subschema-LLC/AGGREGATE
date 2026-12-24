<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Adds the consent banner history: one row per version of each website's
 * banner with the time it was first served, and one row per banner script any
 * version used. The tables start empty, because past banners were never kept.
 */
final class Version20261224000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add consent_banner_history and consent_banner_scripts, a dated copy of each consent banner';
    }

    public function up(Schema $schema): void
    {
        $history = $schema->createTable('consent_banner_history');
        self::utf8mb4($history);
        $history->addColumn('id', Types::BIGINT, ['autoincrement' => true]);
        $history->addColumn('site_id', Types::STRING, ['length' => 24]);
        $history->addColumn('banner', Types::STRING, ['length' => 16]);
        $history->addColumn('first_served_at', Types::DATETIME_IMMUTABLE);
        $history->addColumn('website', Types::STRING, ['length' => 255]);
        $history->addColumn('release_version', Types::STRING, ['length' => 64]);
        $history->addColumn('fingerprint', Types::STRING, ['length' => 64]);
        $history->addColumn('settings', Types::TEXT, ['notnull' => false]);
        $history->addColumn('script_hash', Types::STRING, ['length' => 64, 'notnull' => false]);
        $history->setPrimaryKey(['id']);
        $history->addIndex(['site_id', 'banner', 'id'], 'IDX_CONSENT_BANNER_SITE');

        $scripts = $schema->createTable('consent_banner_scripts');
        self::utf8mb4($scripts);
        $scripts->addColumn('script_hash', Types::STRING, ['length' => 64]);
        $scripts->addColumn('content', Types::TEXT);
        $scripts->setPrimaryKey(['script_hash']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('consent_banner_history');
        $schema->dropTable('consent_banner_scripts');
    }

    private static function utf8mb4(Table $table): void
    {
        $table->addOption('charset', 'utf8mb4');
        $table->addOption('collation', 'utf8mb4_unicode_ci');
    }
}
