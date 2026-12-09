<?php

declare(strict_types=1);

namespace App\Tests\Entities\WebsiteScope;

use App\Entities\WebsiteScope\ScopeId;
use PHPUnit\Framework\TestCase;

final class ScopeIdTest extends TestCase
{
    private const SITE = '0123456789abcdef01234567';

    public function testReadsGroupsAndWebsitesAsTheSelectorWritesThem(): void
    {
        $group = ScopeId::fromValue('group:brands');
        $website = ScopeId::fromValue('website:'.self::SITE);

        self::assertTrue($group->isGroup());
        self::assertSame('brands', $group->id());
        self::assertSame('group:brands', $group->value());
        self::assertFalse($website->isGroup());
        self::assertSame(self::SITE, $website->id());
        self::assertTrue($website->equals(ScopeId::website(self::SITE)));
        self::assertFalse($website->equals($group));
    }

    /**
     * @dataProvider notScopes
     */
    public function testRefusesAnythingElse(string $value): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ScopeId::fromValue($value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notScopes(): iterable
    {
        yield 'whole installation' => ['deployment'];
        yield 'empty' => [''];
        yield 'group with capitals' => ['group:Brands'];
        yield 'group with a leading dash' => ['group:-brands'];
        yield 'short website id' => ['website:0123'];
        yield 'trailing newline' => ["group:brands\n"];
        yield 'path' => ['group:../brands'];
    }
}
