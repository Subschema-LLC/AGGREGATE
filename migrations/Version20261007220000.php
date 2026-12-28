<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Adds tracking_source (default 'tracker') to events and
 * analytics_archive_events. Columns only, and dated before
 * Version20261008000000: that migration and the later ones that create the
 * bi_anonymous_* views compile them with the current builder, which reads the
 * column, so a new install needs it first. An existing install runs this one
 * out of order, then Version20261224000001 rebuilds its views.
 */
final class Version20261007220000 extends AbstractMigration
{
    private const TABLES = ['events', 'analytics_archive_events'];

    public function getDescription(): string
    {
        return 'Add tracking_source to events and analytics_archive_events';
    }

    public function isTransactional(): bool
    {
        // MySQL and MariaDB commit column changes implicitly.
        return !($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform);
    }

    public function up(Schema $schema): void
    {
        foreach (self::TABLES as $name) {
            $table = $schema->getTable($name);
            if (!$table->hasColumn('tracking_source')) {
                $table->addColumn('tracking_source', 'string', ['length' => 20, 'default' => 'tracker']);
            }
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException(
            'The bi_anonymous_* views read tracking_source, so it cannot be dropped while they exist.',
        );
    }
}
