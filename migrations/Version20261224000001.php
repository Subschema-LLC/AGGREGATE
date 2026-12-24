<?php

declare(strict_types=1);

namespace DoctrineMigrations;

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
 * Adds tracking_source (default 'tracker') to events and
 * analytics_archive_events, then rebuilds the bi_anonymous_* views so the
 * hourly, daily, roll-up and coverage views carry tracking_source last.
 */
final class Version20261224000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add tracking_source to events and analytics_archive_events and rebuild BI views';
    }

    public function isTransactional(): bool
    {
        return !($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform);
    }

    public function up(Schema $schema): void
    {
        foreach (['events', 'analytics_archive_events'] as $tableName) {
            if (!$schema->hasTable($tableName)) {
                continue;
            }
            $table = $schema->getTable($tableName);
            if ($table->hasColumn('tracking_source')) {
                continue;
            }
            $table->addColumn('tracking_source', 'string', [
                'length' => 20,
                'default' => 'tracker',
                'notnull' => true,
            ]);
        }

        $this->rebuildBiViews();
    }

    public function down(Schema $schema): void
    {
        foreach (['events', 'analytics_archive_events'] as $tableName) {
            if (!$schema->hasTable($tableName)) {
                continue;
            }
            $table = $schema->getTable($tableName);
            if ($table->hasColumn('tracking_source')) {
                $table->dropColumn('tracking_source');
            }
        }
    }

    private function rebuildBiViews(): void
    {
        $projectDir = dirname(__DIR__);
        $environment = $_SERVER['APP_ENV'] ?? $_ENV['APP_ENV'] ?? 'prod';
        $environment = is_string($environment) ? $environment : 'prod';
        try {
            $config = new AggregateConfigLoader($projectDir, $environment);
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
}
