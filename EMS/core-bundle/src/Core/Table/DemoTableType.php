<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Core\Table;

use EMS\TableBundle\DataSource\ArrayDataSource;
use EMS\TableBundle\DataSource\DataSourceInterface;
use EMS\TableBundle\Table\TableConfig;
use EMS\TableBundle\Table\TableTypeInterface;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Symfony\Component\OptionsResolver\OptionsResolver;

final readonly class DemoTableType implements TableTypeInterface
{
    public const string NAME = 'emsco_demo';
    public const string DATASET_USERS = 'users';
    public const string DATASET_EDGE_CASES = 'edge_cases';
    public const string DATASET_EMPTY = 'empty';

    private const int USER_COUNT = 320;
    private const array FIRST_NAMES = ['Adam', 'bob', 'Charlie', 'Émile', 'eva', 'Zoë', 'Ángel', 'Søren', 'Íñigo', 'Chloé', 'liam', 'Noah', 'Olivia', 'Mia', 'Lucas', 'Ines', 'Jan', 'Sofie', 'Marc', 'Ellen'];
    private const array LAST_NAMES = ['Dupont', 'Janssens', 'Peeters', "O'Brien", 'van der Berg', 'Müller', 'Łukasiewicz', 'García', 'Smith', 'de Smet', 'Maes', 'Willems', 'Claes', 'Wouters', 'Lambert'];
    private const array ROLES = ['admin', 'author', 'publisher', 'reviewer', 'viewer'];
    private const array STATUSES = ['draft', 'published', 'archived'];
    private const array TAGS = ['news', 'media', 'internal', 'legal', 'finance', 'hr', 'it'];
    private const array NOTES = [
        'Item 2',
        'Item 10',
        'Item 1',
        '<script>alert("escaped")</script>',
        '<b>bold markup must be escaped</b>',
        'A very long note that keeps going so that the column has to wrap or scroll, to see how the table behaves with long content in a single cell.',
        'Café',
        'cafe',
    ];

    public function __construct(private string $templateNamespace)
    {
    }

    #[\Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setRequired('dataset')
            ->setAllowedValues('dataset', [self::DATASET_USERS, self::DATASET_EDGE_CASES, self::DATASET_EMPTY]);
    }

    #[\Override]
    public function build(array $options): array
    {
        $cells = \sprintf('@%s/table/demo_cells.html.twig', $this->templateNamespace);

        return match ($options['dataset']) {
            self::DATASET_USERS => [
                'id' => 'table-demo-users',
                'rowId' => 'id',
                'selectable' => true,
                'sort' => ['key' => 'created', 'direction' => 'desc'],
                'attr' => ['class' => 'table table-sm table-striped table-hover align-middle ems-table-sticky'],
                'columns' => [
                    ['key' => 'id', 'label' => '#', 'sortable' => true, 'searchable' => false, 'class' => 'text-end'],
                    ['key' => 'name', 'sortable' => true],
                    ['key' => 'email', 'sortable' => true, 'template' => $cells, 'block' => 'cell_email'],
                    ['key' => 'role', 'sortable' => true],
                    ['key' => 'status', 'sortable' => true, 'template' => $cells, 'block' => 'cell_status'],
                    ['key' => 'active', 'format' => 'bool', 'sortable' => true],
                    ['key' => 'created', 'format' => 'date', 'sortable' => true],
                    ['key' => 'lastLogin', 'format' => 'datetime', 'sortable' => true],
                    ['key' => 'size', 'format' => 'bytes', 'sortable' => true, 'class' => 'text-end'],
                    ['key' => 'score', 'sortable' => true, 'class' => 'text-end'],
                    ['key' => 'tags', 'template' => $cells, 'block' => 'cell_tags'],
                    ['key' => 'note', 'sortable' => true],
                ],
            ],
            self::DATASET_EDGE_CASES => [
                'id' => 'table-demo-edge-cases',
                'searchable' => false,
                'pageSize' => 5,
                'pageSizes' => [],
                'sort' => ['key' => 'label'],
                'columns' => [
                    ['key' => 'label', 'sortable' => true],
                    ['key' => 'value', 'sortable' => true, 'class' => 'text-end'],
                    ['key' => 'date', 'format' => 'date', 'sortable' => true],
                ],
            ],
            default => [
                'id' => 'table-demo-empty',
                'selectable' => true,
                'columns' => ['name', 'created'],
            ],
        };
    }

    #[\Override]
    public function dataSource(array $options, TableConfig $config): DataSourceInterface
    {
        $data = match ($options['dataset']) {
            self::DATASET_USERS => $this->users(),
            self::DATASET_EDGE_CASES => [
                ['label' => 'item 10', 'value' => 10, 'date' => '2024-01-10'],
                ['label' => 'item 2', 'value' => 2, 'date' => '2024-01-02'],
                ['label' => 'Item 1', 'value' => 1, 'date' => null],
                ['label' => 'élan', 'value' => -5, 'date' => '2023-12-31'],
                ['label' => 'Elan', 'value' => 0, 'date' => 'not a date'],
                ['label' => 'zebra', 'value' => 1.5, 'date' => '2024-02-29'],
                ['label' => null, 'value' => null, 'date' => '2024-03-01T10:15:00+01:00'],
                ['label' => '', 'value' => 100, 'date' => '1970-01-01'],
            ],
            default => [],
        };

        return new ArrayDataSource($data, $config->columns);
    }

    /** @return list<array<string, mixed>> */
    private function users(): array
    {
        $random = new Randomizer(new Mt19937(42));
        $now = new \DateTimeImmutable('2026-12-01 12:00:00');
        $users = [];

        for ($id = 1; $id <= self::USER_COUNT; ++$id) {
            $firstName = self::FIRST_NAMES[$random->getInt(0, \count(self::FIRST_NAMES) - 1)];
            $lastName = self::LAST_NAMES[$random->getInt(0, \count(self::LAST_NAMES) - 1)];
            $created = $now->modify(\sprintf('-%d minutes', $random->getInt(0, 3 * 365 * 24 * 60)));
            $tags = $random->pickArrayKeys(self::TAGS, $random->getInt(1, 3));

            $users[] = [
                'id' => $id,
                'name' => \sprintf('%s %s', $firstName, $lastName),
                'email' => \sprintf('%s.%s%d@example.com', \strtolower($firstName), \strtolower(\str_replace([' ', "'"], '', $lastName)), $id),
                'role' => self::ROLES[$random->getInt(0, \count(self::ROLES) - 1)],
                'status' => self::STATUSES[$random->getInt(0, \count(self::STATUSES) - 1)],
                'active' => 0 !== $random->getInt(0, 3),
                'created' => $created,
                'lastLogin' => 0 === $random->getInt(0, 4) ? null : $created->modify(\sprintf('+%d minutes', $random->getInt(1, 200_000))),
                'size' => 0 === $random->getInt(0, 9) ? null : $random->getInt(0, 1 << $random->getInt(1, 32)),
                'score' => \round($random->getFloat(0, 100), 1),
                'tags' => \array_map(static fn (int $key): string => self::TAGS[$key], $tags),
                'note' => 0 === $random->getInt(0, 2) ? null : self::NOTES[$random->getInt(0, \count(self::NOTES) - 1)],
            ];
        }

        return $users;
    }
}
