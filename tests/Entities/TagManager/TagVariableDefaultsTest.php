<?php

declare(strict_types=1);

namespace App\Tests\Entities\TagManager;

use App\Entities\TagManager\TagVariableDefaults;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TagVariableDefaultsTest extends TestCase
{
    public function testAcceptsScalarDefaultsForDeclaredVariables(): void
    {
        $defaults = ['a' => null, 'b' => true, 'c' => 0, 'd' => 1.5, 'e' => 'free', 'f' => ''];
        self::assertSame($defaults, TagVariableDefaults::validate($defaults, array_fill_keys(array_keys($defaults), 'path')));
        self::assertSame([], TagVariableDefaults::validate([], []));
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalidDefaults(): iterable
    {
        yield 'list' => [['x']];
        yield 'string' => ['x'];
        yield 'undeclared alias' => [['other' => 'x']];
        yield 'array value' => [['plan' => []]];
        yield 'object value' => [['plan' => ['tier' => 'x']]];
        yield 'too long' => [['plan' => str_repeat('x', 501)]];
        yield 'not UTF-8' => [['plan' => "\xff"]];
        yield 'infinite' => [['plan' => INF]];
        yield 'unsafe integer' => [['plan' => 9007199254740992]];
    }

    #[DataProvider('invalidDefaults')]
    public function testRejectsInvalidDefaults(mixed $defaults): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TagVariableDefaults::validate($defaults, ['plan' => 'props.plan']);
    }

    /** @return iterable<string, array{string, bool, mixed}> */
    public static function fields(): iterable
    {
        yield 'blank' => ['', false, null];
        yield 'spaces' => ['  ', false, null];
        yield 'null' => ['null', true, null];
        yield 'boolean' => ['false', true, false];
        yield 'integer' => ['12', true, 12];
        yield 'decimal' => ['1.5', true, 1.5];
        yield 'quoted word' => ['"null"', true, 'null'];
        yield 'quoted empty text' => ['""', true, ''];
        yield 'plain text' => ['free', true, 'free'];
        yield 'JSON object stays text' => ['{"a":1}', true, '{"a":1}'];
    }

    #[DataProvider('fields')]
    public function testReadsTheDefaultBox(string $field, bool $has, mixed $value): void
    {
        self::assertSame([$has, $value], TagVariableDefaults::fromField($field));
    }

    public function testWritesEachDefaultSoTheBoxReadsItBack(): void
    {
        foreach ([null, true, 0, 1.0, 1.5, '12', 'null', 'free', '', ' ', 'a"b', 'é'] as $value) {
            $field = TagVariableDefaults::toField($value);
            self::assertSame([true, $value], TagVariableDefaults::fromField($field), $field);
        }
        self::assertSame('free', TagVariableDefaults::toField('free'));
        self::assertSame('"12"', TagVariableDefaults::toField('12'));
    }
}
