<?php

declare(strict_types=1);

namespace EMS\TableBundle\Table;

use EMS\TableBundle\Query\SortDirection;
use EMS\TableBundle\Query\TableQuery;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

final readonly class TableConfig
{
    private const int SEARCH_MAX_LENGTH = 255;

    /**
     * @param list<Column>          $columns
     * @param list<int>             $pageSizes
     * @param array<string, string> $labels
     * @param array<string, string> $attr
     */
    private function __construct(
        public string $id,
        public array $columns,
        public int $pageSize,
        public array $pageSizes,
        public bool $searchable,
        public bool $selectable,
        public ?string $rowId,
        public ?string $sort,
        public SortDirection $sortDirection,
        public array $labels,
        public array $attr,
    ) {
    }

    /** @param array<string, mixed> $options */
    public static function fromArray(array $options): self
    {
        /** @var array{id: string, columns: list<Column>, pageSize: int, pageSizes: list<int>, searchable: bool, selectable: bool, rowId: ?string, sort: array{key: ?string, direction: SortDirection}, labels: array<string, string>, attr: array<string, string>} $resolved */
        $resolved = self::resolver()->resolve($options);

        return new self(
            id: $resolved['id'],
            columns: $resolved['columns'],
            pageSize: $resolved['pageSize'],
            pageSizes: $resolved['pageSizes'],
            searchable: $resolved['searchable'],
            selectable: $resolved['selectable'],
            rowId: $resolved['rowId'],
            sort: $resolved['sort']['key'],
            sortDirection: $resolved['sort']['direction'],
            labels: $resolved['labels'],
            attr: $resolved['attr'],
        );
    }

    /**
     * Builds a query from (untrusted) request values, falling back to the table defaults for invalid values.
     */
    public function query(int $page = 1, ?int $size = null, ?string $sort = null, ?string $direction = null, string $search = ''): TableQuery
    {
        $column = $this->column($sort ?? '');
        $sortKey = null !== $column && $column->sortable ? $column->key : null;

        return new TableQuery(
            page: $page,
            size: null !== $size && \in_array($size, $this->pageSizes, true) ? $size : $this->pageSize,
            sort: $sortKey ?? $this->sort,
            direction: SortDirection::tryFrom($direction ?? '') ?? (null !== $sortKey && $sortKey !== $this->sort ? SortDirection::ASC : $this->sortDirection),
            search: $this->searchable ? \mb_substr($search, 0, self::SEARCH_MAX_LENGTH) : '',
        );
    }

    public function column(string $key): ?Column
    {
        foreach ($this->columns as $column) {
            if ($column->key === $key) {
                return $column;
            }
        }

        return null;
    }

    public function rowId(int $index, mixed $row): string
    {
        if (null === $this->rowId) {
            return (string) $index;
        }

        $value = new Column(key: $this->rowId, label: $this->rowId)->value($row);

        return \is_scalar($value) || $value instanceof \Stringable ? (string) $value : (string) $index;
    }

    private static function resolver(): OptionsResolver
    {
        $resolver = new OptionsResolver();
        $resolver
            ->setRequired(['id', 'columns'])
            ->setDefaults([
                'pageSize' => 25,
                'pageSizes' => [10, 25, 50, 100],
                'searchable' => true,
                'selectable' => false,
                'rowId' => null,
                'labels' => [],
                'attr' => [],
            ])
            ->setAllowedTypes('id', 'string')
            ->setAllowedValues('id', static fn (string $id): bool => 1 === \preg_match('/^[A-Za-z][\w\-]*$/', $id))
            ->setAllowedTypes('columns', 'array')
            ->setAllowedTypes('pageSize', 'int')
            ->setAllowedValues('pageSize', static fn (int $size): bool => $size > 0)
            ->setAllowedTypes('pageSizes', 'int[]')
            ->setAllowedTypes('searchable', 'bool')
            ->setAllowedTypes('selectable', 'bool')
            ->setAllowedTypes('rowId', ['null', 'string'])
            ->setAllowedTypes('labels', 'string[]')
            ->setAllowedTypes('attr', 'string[]')
            ->setNormalizer('columns', static function (Options $options, array $columns): array {
                if ([] === $columns) {
                    throw new InvalidOptionsException('A table needs at least one column');
                }
                $columns = \array_values(\array_map(
                    static fn (mixed $column): Column => match (true) {
                        $column instanceof Column => $column,
                        \is_string($column) => Column::fromArray(['key' => $column]),
                        \is_array($column) => Column::fromArray($column),
                        default => throw new InvalidOptionsException(\sprintf('Invalid column definition of type "%s"', \get_debug_type($column))),
                    },
                    $columns
                ));
                $keys = \array_map(static fn (Column $column): string => $column->key, $columns);
                if (\count($keys) !== \count(\array_unique($keys))) {
                    throw new InvalidOptionsException('Column keys must be unique');
                }

                return $columns;
            })
            ->setNormalizer('pageSizes', static function (Options $options, array $sizes): array {
                $sizes = \array_filter([...$sizes, $options['pageSize']], static fn (int $size): bool => $size > 0);
                $sizes = \array_values(\array_unique($sizes));
                \sort($sizes);

                return $sizes;
            })
            ->setOptions('sort', static function (OptionsResolver $sort, Options $parent): void {
                $sort
                    ->setDefaults(['key' => null, 'direction' => SortDirection::ASC->value])
                    ->setAllowedTypes('key', ['null', 'string'])
                    ->setAllowedValues('direction', \array_column(SortDirection::cases(), 'value'))
                    ->setNormalizer('direction', static fn (Options $options, string $direction): SortDirection => SortDirection::from($direction))
                    ->setNormalizer('key', static function (Options $options, ?string $key) use ($parent): ?string {
                        if (null === $key) {
                            return null;
                        }
                        foreach ($parent['columns'] as $column) {
                            if ($column->key === $key && $column->sortable) {
                                return $key;
                            }
                        }
                        throw new InvalidOptionsException(\sprintf('Sort key "%s" is not a sortable column', $key));
                    });
            });

        return $resolver;
    }
}
