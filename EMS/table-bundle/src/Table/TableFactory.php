<?php

declare(strict_types=1);

namespace EMS\TableBundle\Table;

use EMS\TableBundle\Exception\TableTypeNotFoundException;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\OptionsResolver;

final readonly class TableFactory
{
    /** @param ServiceLocator<TableTypeInterface> $types */
    public function __construct(private ServiceLocator $types)
    {
    }

    /** @param array<string, mixed> $options */
    public function create(string $type, array $options = []): Table
    {
        if (!$this->types->has($type)) {
            throw TableTypeNotFoundException::forName($type);
        }
        self::assertScalar($options, $type);

        $tableType = $this->types->get($type);
        $resolver = new OptionsResolver();
        $tableType->configureOptions($resolver);
        $resolved = $resolver->resolve($options);

        $config = TableConfig::fromArray([
            'id' => \preg_replace('/[^\w\-]+/', '-', \ltrim($type, '0123456789_-')) ?: 'table',
            ...$tableType->build($resolved),
        ]);

        return new Table($type, $options, $config, $tableType->dataSource($resolved, $config));
    }

    /** @param array<mixed> $options */
    private static function assertScalar(array $options, string $type): void
    {
        \array_walk_recursive($options, static function (mixed $value) use ($type): void {
            if (null !== $value && !\is_scalar($value)) {
                throw new InvalidOptionsException(\sprintf('Options of table type "%s" must be scalars or arrays of scalars, got "%s"', $type, \get_debug_type($value)));
            }
        });
    }
}
