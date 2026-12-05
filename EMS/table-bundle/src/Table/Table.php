<?php

declare(strict_types=1);

namespace EMS\TableBundle\Table;

use EMS\TableBundle\DataSource\DataSourceInterface;

final readonly class Table
{
    /** @param array<string, mixed> $options the options as given, before resolving */
    public function __construct(
        public string $type,
        public array $options,
        public TableConfig $config,
        public DataSourceInterface $dataSource,
    ) {
    }
}
