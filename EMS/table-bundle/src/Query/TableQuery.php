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

    public function withPage(int $page): self
    {
        return new self($page, $this->size, $this->sort, $this->direction, $this->search);
    }

    public function withSearch(string $search): self
    {
        return new self($this->page, $this->size, $this->sort, $this->direction, $search);
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->size;
    }
}
