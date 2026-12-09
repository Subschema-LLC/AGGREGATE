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
 * Rebuilds the six bi_anonymous_* views so they count consented (enhanced)
 * events as well as anonymous ones, with a consent_mode column. The views are
 * views over the event and archive tables, so rebuilding them is the whole
 * backfill: past days are counted again from what is stored.
 *
 * The views are rebuilt exactly as app:analytics:bi-views:regenerate builds
 * them, from the configured thresholds, page groups, reporting timezone,
 * website group column and split_out_consented_traffic. consent_mode is the
 * last column, so Postgres replaces each view in place and keeps its grants.
 * When the configuration cannot be read or compiled, the views are left as
 * they are and the message says to run the command once it is fixed.
 */
final class Version20261208000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Count consented events in the bi_anonymous_* views, with a consent_mode column';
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
        $this->write('The BI views keep counting consented events. They are views, so no data changes.');
    }
}
