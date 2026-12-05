<?php

declare(strict_types=1);

namespace EMS\TableBundle\Query;

final readonly class TableQuery
{
    public int $page;
    public int $size;
    public string $search;

    public function __construct(
        int $page = 1,
        int $size = 25,
        public ?string $sort = null,
        public SortDirection $direction = SortDirection::ASC,
        string $search = '',
    ) {
        $this->page = \max(1, $page);
        $this->size = \max(1, $size);
        $this->search = \trim($search);
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->size;
    }
}
