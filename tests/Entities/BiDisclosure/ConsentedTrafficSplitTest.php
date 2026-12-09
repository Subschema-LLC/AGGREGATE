<?php

declare(strict_types=1);

namespace App\Tests\Entities\BiDisclosure;

use App\Entities\BiDisclosure\ConsentedTrafficSplit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConsentedTrafficSplitTest extends TestCase
{
    public function testConsentedTrafficIsPooledByDefault(): void
    {
        self::assertFalse(ConsentedTrafficSplit::fromSetting(ConsentedTrafficSplit::DEFAULT)->isSplitOut());
        self::assertFalse(ConsentedTrafficSplit::pooled()->isSplitOut());
        self::assertTrue(ConsentedTrafficSplit::splitOut()->isSplitOut());
    }

    #[DataProvider('settings')]
    public function testYamlAndEnvironmentValuesAreRead(mixed $value, bool $splitOut): void
    {
        self::assertSame($splitOut, ConsentedTrafficSplit::fromSetting($value)->isSplitOut());
    }

    public static function settings(): iterable
    {
        yield 'YAML true' => [true, true];
        yield 'YAML false' => [false, false];
        yield 'environment 1' => ['1', true];
        yield 'environment TRUE' => [' TRUE ', true];
        yield 'environment off' => ['off', false];
        yield 'integer 0' => [0, false];
    }

    #[DataProvider('invalidSettings')]
    public function testAnythingElseIsRefusedRatherThanGuessed(mixed $value): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ConsentedTrafficSplit::fromSetting($value);
    }

    public static function invalidSettings(): iterable
    {
        yield 'empty' => [''];
        yield 'word' => ['sometimes'];
        yield 'null' => [null];
        yield 'list' => [[true]];
    }
}
