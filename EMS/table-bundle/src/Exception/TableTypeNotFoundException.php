<?php

declare(strict_types=1);

namespace EMS\TableBundle\Exception;

final class TableTypeNotFoundException extends \InvalidArgumentException
{
    public static function forName(string $type): self
    {
        return new self(\sprintf('Table type "%s" does not exist', $type));
    }
}
