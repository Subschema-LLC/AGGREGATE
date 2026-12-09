<?php

declare(strict_types=1);

namespace App\Entities\BiDisclosure;

/**
 * Whether the anonymous reporting views split out consented traffic. By
 * default they don't: a cell's consented and anonymous events are counted
 * together against the minimum, and shown per consent mode only when each mode
 * reaches it on its own. Split out, consented rows are shown at any count while
 * anonymous rows keep the minimum. It is off by default because implied consent
 * (implicit_us regions) is stored as granted too, and these views are the ones
 * shared widely: BigQuery sync, the API and AI assistants.
 */
final class ConsentedTrafficSplit
{
    public const SETTING = 'split_out_consented_traffic';
    public const DEFAULT = false;

    private function __construct(private readonly bool $splitOut)
    {
    }

    public static function pooled(): self
    {
        return new self(false);
    }

    public static function splitOut(): self
    {
        return new self(true);
    }

    /** A YAML boolean, or an environment string such as true, false, 1 or 0. */
    public static function fromSetting(mixed $value): self
    {
        if (is_bool($value)) {
            return new self($value);
        }
        $text = is_string($value) || is_int($value) ? strtolower(trim((string) $value)) : null;
        if (in_array($text, ['1', 'true', 'yes', 'on'], true)) {
            return new self(true);
        }
        if (in_array($text, ['0', 'false', 'no', 'off'], true)) {
            return new self(false);
        }

        throw new \InvalidArgumentException(self::SETTING.' must be true or false.');
    }

    public function isSplitOut(): bool
    {
        return $this->splitOut;
    }
}
