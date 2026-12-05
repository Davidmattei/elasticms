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
        self::assertSame(25, $config->pageSize);
        self::assertSame([10, 25, 50, 100], $config->pageSizes);
        self::assertTrue($config->searchable);
        self::assertFalse($config->selectable);
        self::assertNull($config->sort);
        self::assertSame(SortDirection::ASC, $config->sortDirection);
    }

    public function testFullConfig(): void
    {
        $config = TableConfig::fromArray([
            'id' => 'users',
            'columns' => [new Column('id', 'ID'), ['key' => 'created', 'sortable' => true, 'format' => 'date']],
            'pageSize' => 15,
            'sort' => ['key' => 'created', 'direction' => 'desc'],
            'labels' => ['search' => 'Find'],
            'attr' => ['class' => 'table'],
        ]);

        self::assertSame([10, 15, 25, 50, 100], $config->pageSizes);
        self::assertSame('created', $config->sort);
        self::assertSame(SortDirection::DESC, $config->sortDirection);
        self::assertSame('created', $config->query()->sort);
        self::assertSame(SortDirection::DESC, $config->query()->direction);
        self::assertSame(15, $config->query()->size);
    }

    public function testQueryFallsBackToDefaultsForInvalidValues(): void
    {
        $config = TableConfig::fromArray([
            'id' => 'users',
            'pageSize' => 10,
            'sort' => ['key' => 'created', 'direction' => 'desc'],
            'columns' => ['name', ['key' => 'created', 'sortable' => true], ['key' => 'title', 'sortable' => true]],
        ]);

        $query = $config->query(page: -3, size: 7, sort: 'name', direction: 'sideways', search: ' x ');
        self::assertSame(1, $query->page);
        self::assertSame(10, $query->size);
        self::assertSame('created', $query->sort);
        self::assertSame(SortDirection::DESC, $query->direction);
        self::assertSame('x', $query->search);

        $query = $config->query(size: 50, sort: 'title');
        self::assertSame(50, $query->size);
        self::assertSame('title', $query->sort);
        self::assertSame(SortDirection::ASC, $query->direction, 'a new sort column starts ascending');

        self::assertSame(SortDirection::DESC, $config->query(sort: 'title', direction: 'desc')->direction);
        self::assertSame('', TableConfig::fromArray(['id' => 'a', 'columns' => ['name'], 'searchable' => false])->query(search: 'x')->search);
        self::assertSame(255, \mb_strlen($config->query(search: \str_repeat('é', 300))->search));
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

    public function testUnknownOption(): void
    {
        $this->expectException(UndefinedOptionsException::class);
        TableConfig::fromArray(['id' => 'users', 'columns' => ['name'], 'paging' => true]);
    }
}
