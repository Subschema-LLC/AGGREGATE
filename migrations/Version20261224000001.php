<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Entities\DataModel\LaterReservedColumns;
use App\Integrations\BiDisclosure\YamlConsentedTrafficSplits;
use App\Service\AggregateConfigLoader;
use App\Service\AnalyticsPrivacySettings;
use App\Service\AnonymousBiViewManager;
use App\Service\BiPageGroups;
use App\Service\CustomDataSettings;
use App\Service\ReportingTimezone;
use App\Service\WebsiteScopeCatalog;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Rebuilds the bi_anonymous_* views so the hourly, daily, roll-up and coverage
 * views carry tracking_source last. Version20261007220000 adds the column,
 * because Doctrine runs a migration's own SQL before the schema changes it
 * describes. A new install already has these views; rebuilding is harmless.
 */
final class Version20261224000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rebuild the bi_anonymous_* views with a tracking_source column';
    }

    public function isTransactional(): bool
    {
        return !($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform);
    }

    public function up(Schema $schema): void
    {
        $projectDir = dirname(__DIR__);
        $environment = $_SERVER['APP_ENV'] ?? $_ENV['APP_ENV'] ?? 'prod';
        $environment = is_string($environment) ? $environment : 'prod';
        try {
            $config = new AggregateConfigLoader($projectDir, $environment);
            $notice = LaterReservedColumns::notice($config->all()[CustomDataSettings::PROPERTIES_KEY] ?? null);
            if ($notice !== null) {
                $this->write($notice);
            }
            $minimums = (new AnalyticsPrivacySettings($config))->getMinimumCellCounts();
            $views = new AnonymousBiViewManager(
                $this->connection,
                new BiPageGroups($config),
                new ReportingTimezone($config),
                null,
                new CustomDataSettings($config),
                new WebsiteScopeCatalog($projectDir, $environment),
                new YamlConsentedTrafficSplits($config),
            );
            $statements = $views->previewSql($minimums['anonymous'], $minimums['geo']);
        } catch (\Throwable $e) {
            $this->write('The BI views were left as they were, because their configuration could not be compiled: '
                .$e->getMessage().' Fix it, then run php bin/console app:analytics:bi-views:regenerate.');

            return;
        }

        foreach ($statements as $statement) {
            $this->addSql($statement);
        }
    }

    public function down(Schema $schema): void
    {
        $this->write('The BI views keep their tracking_source column. They are views, so no data changes.');
    }
}
