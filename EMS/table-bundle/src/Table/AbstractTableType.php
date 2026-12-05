<?php

declare(strict_types=1);

namespace EMS\TableBundle\Table;

use Symfony\Component\OptionsResolver\OptionsResolver;

abstract class AbstractTableType implements TableTypeInterface
{
    #[\Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
    }
}
