<?php

declare(strict_types=1);

namespace App\Entities\BiDisclosure;

/** Where split_out_consented_traffic is kept, and whether the environment overrides it. */
interface ConsentedTrafficSplits
{
    /** The effective setting; an invalid value throws \InvalidArgumentException. */
    public function current(): ConsentedTrafficSplit;

    public function save(ConsentedTrafficSplit $split): void;

    public function isOverriddenByEnvironment(): bool;
}
