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
    public const string SOURCE_ARRAY = 'array';

    /**
     * @param list<Column>          $columns
     * @param list<mixed>           $data
     * @param list<int>             $pageSizes
     * @param array<string, string> $labels
     * @param array<string, string> $attr
     * @param array{type: string}   $source
     */
    private function __construct(
        public string $id,
        public array $columns,
        public array $data,
        public int $pageSize,
        public array $pageSizes,
        public bool $searchable,
        public bool $selectable,
        public ?string $rowId,
        public ?string $sort,
        public SortDirection $sortDirection,
        public array $labels,
        public array $attr,
        public array $source,
    ) {
    }

    /** @param array<string, mixed> $options */
    public static function fromArray(array $options): self
    {
        /** @var array{id: string, columns: list<Column>, data: list<mixed>, pageSize: int, pageSizes: list<int>, searchable: bool, selectable: bool, rowId: ?string, sort: array{key: ?string, direction: SortDirection}, labels: array<string, string>, attr: array<string, string>, source: array{type: string}} $resolved */
        $resolved = self::resolver()->resolve($options);

        return new self(
            id: $resolved['id'],
            columns: $resolved['columns'],
            data: $resolved['data'],
            pageSize: $resolved['pageSize'],
            pageSizes: $resolved['pageSizes'],
            searchable: $resolved['searchable'],
            selectable: $resolved['selectable'],
            rowId: $resolved['rowId'],
            sort: $resolved['sort']['key'],
            sortDirection: $resolved['sort']['direction'],
            labels: $resolved['labels'],
            attr: $resolved['attr'],
            source: $resolved['source'],
        );
    }

    public function initialQuery(): TableQuery
    {
        return new TableQuery(size: $this->pageSize, sort: $this->sort, direction: $this->sortDirection);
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
                'data' => [],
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
            ->setAllowedTypes('data', 'iterable')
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
            ->setNormalizer('data', static fn (Options $options, iterable $data): array => \is_array($data) ? \array_values($data) : \iterator_to_array($data, false))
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
            })
            ->setOptions('source', static function (OptionsResolver $source): void {
                $source
                    ->setDefaults(['type' => self::SOURCE_ARRAY])
                    ->setAllowedValues('type', [self::SOURCE_ARRAY]);
            });

        return $resolver;
    }
}
