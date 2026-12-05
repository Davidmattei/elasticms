<?php

declare(strict_types=1);

namespace EMS\TableBundle\DataSource;

use EMS\TableBundle\Query\SortDirection;
use EMS\TableBundle\Query\TableQuery;
use EMS\TableBundle\Table\Column;

final readonly class ArrayDataSource implements DataSourceInterface
{
    /** @var array<string, Column> */
    private array $columns;

    /**
     * @param list<mixed>  $data
     * @param list<Column> $columns
     */
    public function __construct(private array $data, array $columns)
    {
        $this->columns = \array_column(\array_map(static fn (Column $c): array => [$c->key, $c], $columns), 1, 0);
    }

    #[\Override]
    public function count(TableQuery $query): int
    {
        return \count($this->filter($query));
    }

    #[\Override]
    public function rows(TableQuery $query): iterable
    {
        $rows = $this->sort($this->filter($query), $query);

        return \array_slice($rows, $query->offset(), $query->size, true);
    }

    /** @return array<int, mixed> */
    private function filter(TableQuery $query): array
    {
        if ('' === $query->search) {
            return $this->data;
        }

        $needle = \mb_strtolower($query->search);

        return \array_filter($this->data, function (mixed $row) use ($needle): bool {
            foreach ($this->columns as $column) {
                if (\str_contains(\mb_strtolower($column->searchText($row)), $needle)) {
                    return true;
                }
            }

            return false;
        });
    }

    /**
     * @param array<int, mixed> $rows
     *
     * @return array<int, mixed>
     */
    private function sort(array $rows, TableQuery $query): array
    {
        $column = null !== $query->sort ? ($this->columns[$query->sort] ?? null) : null;
        if (null === $column || !$column->sortable) {
            return $rows;
        }

        $factor = SortDirection::DESC === $query->direction ? -1 : 1;
        $values = \array_map($column->sortValue(...), $rows);
        $collator = self::collator();

        \uksort($rows, static fn (int $a, int $b): int => $factor * self::compare($collator, $values[$a], $values[$b]) ?: $a <=> $b);

        return $rows;
    }

    /**
     * Strings sort naturally ("item 2" before "item 10") and ignore case and accents ("élan" next to "Elan"), nulls last.
     */
    private static function compare(\Collator $collator, int|float|string|null $a, int|float|string|null $b): int
    {
        return match (true) {
            null === $a || null === $b => (null === $a) <=> (null === $b),
            \is_string($a) || \is_string($b) => $collator->compare((string) $a, (string) $b) ?: 0,
            default => $a <=> $b,
        };
    }

    private static function collator(): \Collator
    {
        $collator = new \Collator(\Locale::getDefault());
        $collator->setStrength(\Collator::PRIMARY);
        $collator->setAttribute(\Collator::NUMERIC_COLLATION, \Collator::ON);

        return $collator;
    }
}
