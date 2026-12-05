<?php

declare(strict_types=1);

namespace EMS\TableBundle\Query;

enum SortDirection: string
{
    case ASC = 'asc';
    case DESC = 'desc';
}
