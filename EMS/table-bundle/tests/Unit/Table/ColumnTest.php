<?php

declare(strict_types=1);

namespace EMS\TableBundle\Tests\Unit\Table;

use EMS\TableBundle\Table\Column;
use EMS\TableBundle\Table\ColumnFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Exception\MissingOptionsException;

final class ColumnTest extends TestCase
{
    public function testDefaults(): void
    {
        $column = Column::fromArray(['key' => 'createdAt']);

        self::assertSame('createdAt', $column->key);
        self::assertSame('Created at', $column->label);
        self::assertFalse($column->sortable);
        self::assertTrue($column->searchable);
        self::assertNull($column->format);
    }

    public function testFormatFromString(): void
    {
        self::assertSame(ColumnFormat::BYTES, Column::fromArray(['key' => 'size', 'format' => 'bytes'])->format);
    }

    public function testInvalidFormat(): void
    {
        $this->expectException(InvalidOptionsException::class);
        Column::fromArray(['key' => 'size', 'format' => 'money']);
    }

    public function testMissingKey(): void
    {
        $this->expectException(MissingOptionsException::class);
        Column::fromArray(['label' => 'Name']);
    }

    public function testBlockRequiresTemplate(): void
    {
        $this->expectException(InvalidOptionsException::class);
        Column::fromArray(['key' => 'name', 'block' => 'cell']);
    }

    public function testValueFromArrayAndObject(): void
    {
        $column = new Column('name', 'Name');
        $object = new \stdClass();
        $object->name = 'object';

        self::assertSame('array', $column->value(['name' => 'array']));
        self::assertSame('object', $column->value($object));
        self::assertSame('access', $column->value(new \ArrayObject(['name' => 'access'])));
        self::assertNull($column->value(['other' => 'x']));
    }

    /** @return iterable<string, array{?ColumnFormat, mixed, string}> */
    public static function texts(): iterable
    {
        yield 'string' => [null, 'Hello', 'Hello'];
        yield 'int' => [null, 42, '42'];
        yield 'null' => [null, null, ''];
        yield 'list' => [null, ['a', 'b', ['nested']], 'a, b'];
        yield 'date from string' => [ColumnFormat::DATE, '2024-03-01T10:20:00+00:00', '2024-03-01'];
        yield 'datetime from object' => [ColumnFormat::DATETIME, new \DateTimeImmutable('2024-03-01 10:20:00'), '2024-03-01 10:20'];
        yield 'invalid date' => [ColumnFormat::DATE, 'not a date', 'not a date'];
        yield 'bytes' => [ColumnFormat::BYTES, 512, '512 B'];
        yield 'kilobytes' => [ColumnFormat::BYTES, 1536, '1.5 KB'];
        yield 'whole kilobytes' => [ColumnFormat::BYTES, 2048, '2 KB'];
        yield 'megabytes' => [ColumnFormat::BYTES, 150 * 1024 * 1024, '150 MB'];
        yield 'bool' => [ColumnFormat::BOOL, true, '1'];
    }

    #[DataProvider('texts')]
    public function testText(?ColumnFormat $format, mixed $value, string $expected): void
    {
        self::assertSame($expected, new Column('v', 'V', format: $format)->text(['v' => $value]));
    }

    public function testSortValue(): void
    {
        $date = new \DateTimeImmutable('2024-03-01 00:00:00 UTC');

        self::assertSame($date->getTimestamp(), new Column('v', 'V')->sortValue(['v' => $date]));
        self::assertSame($date->getTimestamp(), new Column('v', 'V', format: ColumnFormat::DATE)->sortValue(['v' => 1709251200]));
        self::assertSame(1, new Column('v', 'V')->sortValue(['v' => true]));
        self::assertNull(new Column('v', 'V')->sortValue(['v' => ['a']]));
    }

    public function testSearchText(): void
    {
        self::assertSame('Alice', new Column('v', 'V')->searchText(['v' => 'Alice']));
        self::assertSame('', new Column('v', 'V', searchable: false)->searchText(['v' => 'Alice']));
        self::assertSame('', new Column('v', 'V', format: ColumnFormat::BOOL)->searchText(['v' => true]));
    }
}
