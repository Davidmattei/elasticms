<?php

declare(strict_types=1);

namespace EMS\TableBundle\DataSource;

use EMS\TableBundle\Query\TableQuery;

interface DataSourceInterface
{
    public function count(TableQuery $query): int;

    /**
     * Rows of the requested page, keyed by their position in the unfiltered data.
     *
     * @return iterable<int, mixed>
     */
    public function rows(TableQuery $query): iterable;
}
