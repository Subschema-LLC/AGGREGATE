<?php

declare(strict_types=1);

namespace App\Entities\WebsiteScope;

/**
 * One website or website group that can set its own settings.
 *
 * Written as `group:<id>` or `website:<script id>`, the form the dashboard's
 * website selector and `app:config --scope` use. The whole installation is
 * not a scope here: it has no broader setting to follow.
 */
final class ScopeId
{
    private const GROUP = '/^group:([a-z0-9][a-z0-9-]{0,62})$/D';
    private const WEBSITE = '/^website:([a-f0-9]{24})$/D';

    private function __construct(
        private readonly bool $group,
        private readonly string $id,
    ) {
    }

    public static function fromValue(string $value): self
    {
        if (preg_match(self::GROUP, $value, $match) === 1) {
            return new self(true, $match[1]);
        }
        if (preg_match(self::WEBSITE, $value, $match) === 1) {
            return new self(false, $match[1]);
        }

        throw new \InvalidArgumentException('Choose a website or group.');
    }

    public static function group(string $id): self
    {
        return self::fromValue('group:'.$id);
    }

    public static function website(string $siteId): self
    {
        return self::fromValue('website:'.$siteId);
    }

    public function isGroup(): bool
    {
        return $this->group;
    }

    /** The group id or the website's script id. */
    public function id(): string
    {
        return $this->id;
    }

    public function value(): string
    {
        return ($this->group ? 'group:' : 'website:').$this->id;
    }

    public function equals(self $other): bool
    {
        return $this->value() === $other->value();
    }
}
