<?php

declare(strict_types=1);

namespace EMS\TableBundle\Tests\Unit\DataSource;

use EMS\TableBundle\DataSource\ArrayDataSource;
use EMS\TableBundle\Query\SortDirection;
use EMS\TableBundle\Query\TableQuery;
use EMS\TableBundle\Table\Column;
use EMS\TableBundle\Table\ColumnFormat;
use PHPUnit\Framework\TestCase;

final class ArrayDataSourceTest extends TestCase
{
    private ArrayDataSource $dataSource;

    protected function setUp(): void
    {
        $this->dataSource = new ArrayDataSource(
            [
                ['name' => 'Charlie', 'size' => 300, 'created' => '2024-01-03', 'tag' => 'beta'],
                ['name' => 'alice', 'size' => 10, 'created' => '2024-01-01', 'tag' => 'alpha'],
                ['name' => 'Bob', 'size' => null, 'created' => '2024-01-02', 'tag' => 'gamma'],
                ['name' => 'file10', 'size' => 2, 'created' => '2023-12-31', 'tag' => 'alpha'],
                ['name' => 'file9', 'size' => 2, 'created' => '2023-12-30', 'tag' => 'beta'],
            ],
            [
                new Column('name', 'Name', sortable: true),
                new Column('size', 'Size', sortable: true, format: ColumnFormat::BYTES),
                new Column('created', 'Created', sortable: true, format: ColumnFormat::DATE),
                new Column('tag', 'Tag', searchable: false),
            ],
        );
    }

    public function testNoSortKeepsOrder(): void
    {
        self::assertSame([0, 1, 2, 3, 4], \array_keys($this->rows(new TableQuery())));
        self::assertSame(5, $this->dataSource->count(new TableQuery()));
    }

    public function testSortStringNaturalCaseInsensitive(): void
    {
        self::assertSame([1, 2, 0, 4, 3], \array_keys($this->rows(new TableQuery(sort: 'name'))));
        self::assertSame([3, 4, 0, 2, 1], \array_keys($this->rows(new TableQuery(sort: 'name', direction: SortDirection::DESC))));
    }

    public function testSortStringsIgnoreAccentsAndCompareNumbersNaturally(): void
    {
        $wrap = static fn (?string $label): array => ['label' => $label];
        $dataSource = new ArrayDataSource(\array_map($wrap, ['item 10', 'zebra', 'élan', 'item 2', 'Elan', 'Item 1', null, '']), [new Column('label', 'Label', sortable: true)]);
        $rows = \iterator_to_array($dataSource->rows(new TableQuery(size: 10, sort: 'label')));

        self::assertSame(['', 'élan', 'Elan', 'Item 1', 'item 2', 'item 10', 'zebra', null], \array_column(\array_values($rows), 'label'));
    }

    public function testSortNumbersWithNullLastAndStableTies(): void
    {
        self::assertSame([3, 4, 1, 0, 2], \array_keys($this->rows(new TableQuery(sort: 'size'))));
        self::assertSame([2, 0, 1, 3, 4], \array_keys($this->rows(new TableQuery(sort: 'size', direction: SortDirection::DESC))));
    }

    public function testSortDates(): void
    {
        self::assertSame([4, 3, 1, 2, 0], \array_keys($this->rows(new TableQuery(sort: 'created'))));
    }

    public function testUnknownOrNonSortableColumnIsIgnored(): void
    {
        self::assertSame([0, 1, 2, 3, 4], \array_keys($this->rows(new TableQuery(sort: 'tag'))));
        self::assertSame([0, 1, 2, 3, 4], \array_keys($this->rows(new TableQuery(sort: 'unknown'))));
    }

    public function testSearchIsCaseInsensitiveOnSearchableColumns(): void
    {
        $query = new TableQuery(search: '  ALI ');

        self::assertSame([1], \array_keys($this->rows($query)));
        self::assertSame(1, $this->dataSource->count($query));
        self::assertSame(0, $this->dataSource->count(new TableQuery(search: 'gamma')));
        self::assertSame([1, 2, 0], \array_keys($this->rows(new TableQuery(sort: 'created', search: '2024-01'))));
    }

    public function testSearchUsesFormattedText(): void
    {
        self::assertSame([0], \array_keys($this->rows(new TableQuery(search: '300 B'))));
    }

    public function testPaging(): void
    {
        self::assertSame([1, 2], \array_keys($this->rows(new TableQuery(page: 1, size: 2, sort: 'name'))));
        self::assertSame([0, 4], \array_keys($this->rows(new TableQuery(page: 2, size: 2, sort: 'name'))));
        self::assertSame([3], \array_keys($this->rows(new TableQuery(page: 3, size: 2, sort: 'name'))));
        self::assertSame([], $this->rows(new TableQuery(page: 4, size: 2)));
        self::assertSame(5, $this->dataSource->count(new TableQuery(page: 3, size: 2)));
    }

    /** @return array<int, mixed> */
    private function rows(TableQuery $query): array
    {
        $rows = $this->dataSource->rows($query);

        return \is_array($rows) ? $rows : \iterator_to_array($rows);
    }
}
