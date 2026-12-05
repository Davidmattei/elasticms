<?php

declare(strict_types=1);

namespace EMS\TableBundle\Table;

enum ColumnFormat: string
{
    case DATE = 'date';
    case DATETIME = 'datetime';
    case BOOL = 'bool';
    case BYTES = 'bytes';

    public function defaultDateFormat(): string
    {
        return match ($this) {
            self::DATETIME => 'Y-m-d H:i',
            default => 'Y-m-d',
        };
    }
}
