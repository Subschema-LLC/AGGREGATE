<?php

declare(strict_types=1);

namespace App\Integrations\BiDisclosure;

use App\Entities\BiDisclosure\ConsentedTrafficSplit;
use App\Entities\BiDisclosure\ConsentedTrafficSplits;
use App\Service\AggregateConfigLoader;

/**
 * Keeps split_out_consented_traffic in config/aggregate*.yaml beside the other
 * BI disclosure settings; SPLIT_OUT_CONSENTED_TRAFFIC in the environment wins.
 */
final class YamlConsentedTrafficSplits implements ConsentedTrafficSplits
{
    public function __construct(private readonly AggregateConfigLoader $config)
    {
    }

    public function current(): ConsentedTrafficSplit
    {
        return ConsentedTrafficSplit::fromSetting($this->config->getWithEnvFallback(
            ConsentedTrafficSplit::SETTING,
            ConsentedTrafficSplit::DEFAULT,
        ));
    }

    public function save(ConsentedTrafficSplit $split): void
    {
        $this->config->set(ConsentedTrafficSplit::SETTING, $split->isSplitOut());
    }

    public function isOverriddenByEnvironment(): bool
    {
        return $this->config->hasEnvironmentOverride(ConsentedTrafficSplit::SETTING);
    }
}
