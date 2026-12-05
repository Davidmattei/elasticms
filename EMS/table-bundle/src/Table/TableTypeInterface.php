<?php

declare(strict_types=1);

namespace EMS\TableBundle\Table;

use EMS\TableBundle\DataSource\DataSourceInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A table definition. The data endpoint rebuilds the table from the type name and its options on every request,
 * so options must be scalars or arrays of scalars and building must not depend on request state.
 */
interface TableTypeInterface
{
    public const string TAG = 'ems_table.type';

    public function configureOptions(OptionsResolver $resolver): void;

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed> table config, see TableConfig::fromArray()
     */
    public function build(array $options): array;

    /** @param array<string, mixed> $options */
    public function dataSource(array $options, TableConfig $config): DataSourceInterface;
}
