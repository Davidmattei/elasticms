<?php

declare(strict_types=1);

namespace EMS\TableBundle\Tests\Fixtures;

use EMS\TableBundle\DataSource\ArrayDataSource;
use EMS\TableBundle\DataSource\DataSourceInterface;
use EMS\TableBundle\Table\TableConfig;
use EMS\TableBundle\Table\TableTypeInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class UsersTableType implements TableTypeInterface
{
    #[\Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefaults(['selectable' => true, 'rows' => 3])
            ->setAllowedTypes('selectable', 'bool')
            ->setAllowedTypes('rows', 'int');
    }

    #[\Override]
    public function build(array $options): array
    {
        return [
            'id' => 'users',
            'rowId' => 'id',
            'selectable' => $options['selectable'],
            'pageSize' => 2,
            'pageSizes' => [2, 10],
            'sort' => ['key' => 'created', 'direction' => 'desc'],
            'labels' => ['search' => 'Find'],
            'columns' => [
                ['key' => 'name', 'sortable' => true, 'template' => 'cells.html.twig', 'block' => 'name_cell'],
                ['key' => 'created', 'sortable' => true, 'format' => 'date'],
                ['key' => 'size', 'sortable' => true, 'format' => 'bytes', 'class' => 'text-end'],
                ['key' => 'active', 'format' => 'bool'],
            ],
        ];
    }

    #[\Override]
    public function dataSource(array $options, TableConfig $config): DataSourceInterface
    {
        $data = [
            ['id' => 'u1', 'name' => 'Alice', 'created' => '2024-01-01T00:00:00+00:00', 'size' => 1536, 'active' => true],
            ['id' => 'u2', 'name' => 'Bob', 'created' => '2024-02-01T00:00:00+00:00', 'size' => 10, 'active' => false],
            ['id' => 'u3', 'name' => 'Carol', 'created' => '2024-03-01T00:00:00+00:00', 'size' => null, 'active' => null],
            ['id' => 'u4', 'name' => '<script>alert(1)</script>', 'created' => '2025-01-01T00:00:00+00:00', 'size' => 0, 'active' => true],
        ];

        return new ArrayDataSource(\array_slice($data, 0, $options['rows']), $config->columns);
    }
}
