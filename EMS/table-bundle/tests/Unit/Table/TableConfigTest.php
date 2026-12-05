<?php

declare(strict_types=1);

namespace EMS\TableBundle\Tests\Unit\Table;

use EMS\TableBundle\Query\SortDirection;
use EMS\TableBundle\Table\Column;
use EMS\TableBundle\Table\TableConfig;
use PHPUnit\Framework\TestCase;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Exception\MissingOptionsException;
use Symfony\Component\OptionsResolver\Exception\UndefinedOptionsException;

final class TableConfigTest extends TestCase
{
    public function testDefaults(): void
    {
        $config = TableConfig::fromArray(['id' => 'users', 'columns' => ['name']]);

        self::assertSame('users', $config->id);
        self::assertCount(1, $config->columns);
        self::assertSame('name', $config->columns[0]->key);
        self::assertSame([], $config->data);
        self::assertSame(25, $config->pageSize);
        self::assertSame([10, 25, 50, 100], $config->pageSizes);
        self::assertTrue($config->searchable);
        self::assertFalse($config->selectable);
        self::assertNull($config->sort);
        self::assertSame(SortDirection::ASC, $config->sortDirection);
        self::assertSame(['type' => TableConfig::SOURCE_ARRAY], $config->source);
    }

    public function testFullConfig(): void
    {
        $config = TableConfig::fromArray([
            'id' => 'users',
            'columns' => [new Column('id', 'ID'), ['key' => 'created', 'sortable' => true, 'format' => 'date']],
            'data' => (static function (): \Generator {
                yield 'a' => ['id' => 1];
                yield 'b' => ['id' => 2];
            })(),
            'pageSize' => 15,
            'sort' => ['key' => 'created', 'direction' => 'desc'],
            'labels' => ['search' => 'Find'],
            'attr' => ['class' => 'table'],
        ]);

        self::assertSame([['id' => 1], ['id' => 2]], $config->data);
        self::assertSame([10, 15, 25, 50, 100], $config->pageSizes);
        self::assertSame('created', $config->sort);
        self::assertSame(SortDirection::DESC, $config->sortDirection);
        self::assertSame('created', $config->initialQuery()->sort);
        self::assertSame(15, $config->initialQuery()->size);
    }

    public function testRowId(): void
    {
        $config = TableConfig::fromArray(['id' => 'users', 'columns' => ['name'], 'rowId' => 'uuid']);

        self::assertSame('abc', $config->rowId(0, ['uuid' => 'abc']));
        self::assertSame('3', $config->rowId(3, ['name' => 'no uuid']));
    }

    public function testMissingColumns(): void
    {
        $this->expectException(MissingOptionsException::class);
        TableConfig::fromArray(['id' => 'users']);
    }

    public function testEmptyColumns(): void
    {
        $this->expectException(InvalidOptionsException::class);
        TableConfig::fromArray(['id' => 'users', 'columns' => []]);
    }

    public function testDuplicateColumns(): void
    {
        $this->expectException(InvalidOptionsException::class);
        TableConfig::fromArray(['id' => 'users', 'columns' => ['name', 'name']]);
    }

    public function testInvalidId(): void
    {
        $this->expectException(InvalidOptionsException::class);
        TableConfig::fromArray(['id' => '1 users', 'columns' => ['name']]);
    }

    public function testSortOnNonSortableColumn(): void
    {
        $this->expectException(InvalidOptionsException::class);
        TableConfig::fromArray(['id' => 'users', 'columns' => ['name'], 'sort' => ['key' => 'name']]);
    }

    public function testUnknownSource(): void
    {
        $this->expectException(InvalidOptionsException::class);
        TableConfig::fromArray(['id' => 'users', 'columns' => ['name'], 'source' => ['type' => 'dbal']]);
    }

    public function testUnknownOption(): void
    {
        $this->expectException(UndefinedOptionsException::class);
        TableConfig::fromArray(['id' => 'users', 'columns' => ['name'], 'paging' => true]);
    }
}
