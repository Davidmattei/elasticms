<?php

declare(strict_types=1);

namespace EMS\TableBundle\Table;

use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

final readonly class Column
{
    private const array BYTE_UNITS = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];

    public function __construct(
        public string $key,
        public string $label,
        public bool $sortable = false,
        public bool $searchable = true,
        public ?ColumnFormat $format = null,
        public ?string $dateFormat = null,
        public ?string $template = null,
        public ?string $block = null,
        public ?string $class = null,
    ) {
    }

    /** @param array<string, mixed> $options */
    public static function fromArray(array $options): self
    {
        /** @var array{key: string, label: string, sortable: bool, searchable: bool, format: ?ColumnFormat, dateFormat: ?string, template: ?string, block: ?string, class: ?string} $resolved */
        $resolved = self::resolver()->resolve($options);

        return new self(...$resolved);
    }

    public function value(mixed $row): mixed
    {
        if (\is_array($row)) {
            return $row[$this->key] ?? null;
        }
        if ($row instanceof \ArrayAccess) {
            return $row->offsetExists($this->key) ? $row->offsetGet($this->key) : null;
        }
        if (\is_object($row) && isset($row->{$this->key})) {
            return $row->{$this->key};
        }

        return null;
    }

    public function sortValue(mixed $row): int|float|string|null
    {
        $value = $this->value($row);

        return match (true) {
            null === $value => null,
            $value instanceof \DateTimeInterface => $value->getTimestamp(),
            \in_array($this->format, [ColumnFormat::DATE, ColumnFormat::DATETIME], true) => $this->toDate($value)?->getTimestamp() ?? $this->stringify($value),
            \is_int($value), \is_float($value), \is_string($value) => $value,
            \is_bool($value) => (int) $value,
            $value instanceof \Stringable => (string) $value,
            default => null,
        };
    }

    public function searchText(mixed $row): string
    {
        if (!$this->searchable || ColumnFormat::BOOL === $this->format) {
            return '';
        }

        return $this->text($row);
    }

    public function text(mixed $row): string
    {
        $value = $this->value($row);

        if (null === $value) {
            return '';
        }

        return match ($this->format) {
            ColumnFormat::DATE, ColumnFormat::DATETIME => $this->formatDate($value),
            ColumnFormat::BYTES => $this->formatBytes($value),
            ColumnFormat::BOOL => (string) (int) (bool) $value,
            null => $this->stringify($value),
        };
    }

    private static function resolver(): OptionsResolver
    {
        $resolver = new OptionsResolver();
        $resolver
            ->setRequired('key')
            ->setAllowedTypes('key', 'string')
            ->setAllowedValues('key', static fn (string $key): bool => '' !== $key)
            ->setDefaults([
                'label' => null,
                'sortable' => false,
                'searchable' => true,
                'format' => null,
                'dateFormat' => null,
                'template' => null,
                'block' => null,
                'class' => null,
            ])
            ->setAllowedTypes('label', ['null', 'string'])
            ->setAllowedTypes('sortable', 'bool')
            ->setAllowedTypes('searchable', 'bool')
            ->setAllowedTypes('format', ['null', 'string', ColumnFormat::class])
            ->setAllowedTypes('dateFormat', ['null', 'string'])
            ->setAllowedTypes('template', ['null', 'string'])
            ->setAllowedTypes('block', ['null', 'string'])
            ->setAllowedTypes('class', ['null', 'string'])
            ->setNormalizer('label', static fn (Options $options, ?string $label): string => $label ?? self::humanize($options['key']))
            ->setNormalizer('format', static function (Options $options, string|ColumnFormat|null $format): ?ColumnFormat {
                if (!\is_string($format)) {
                    return $format;
                }

                return ColumnFormat::tryFrom($format) ?? throw new InvalidOptionsException(\sprintf('Invalid column format "%s", allowed: %s', $format, \implode(', ', \array_column(ColumnFormat::cases(), 'value'))));
            })
            ->setNormalizer('block', static function (Options $options, ?string $block): ?string {
                if (null !== $block && null === $options['template']) {
                    throw new InvalidOptionsException(\sprintf('Column "%s" defines a block without a template', $options['key']));
                }

                return $block;
            });

        return $resolver;
    }

    private static function humanize(string $key): string
    {
        $words = \preg_replace(['/([a-z\d])([A-Z])/', '/[_\-.]+/'], ['$1 $2', ' '], $key) ?? $key;

        return \ucfirst(\strtolower(\trim($words)));
    }

    private function stringify(mixed $value): string
    {
        return match (true) {
            \is_string($value) => $value,
            \is_bool($value) => (string) (int) $value,
            \is_int($value), \is_float($value), $value instanceof \Stringable => (string) $value,
            $value instanceof \DateTimeInterface => $value->format(ColumnFormat::DATETIME->defaultDateFormat()),
            \is_array($value) => \implode(', ', \array_map($this->stringify(...), \array_filter($value, static fn (mixed $v): bool => \is_scalar($v) || $v instanceof \Stringable))),
            default => '',
        };
    }

    private function formatDate(mixed $value): string
    {
        $date = $this->toDate($value);
        if (null === $date) {
            return $this->stringify($value);
        }

        return $date->format($this->dateFormat ?? ($this->format ?? ColumnFormat::DATE)->defaultDateFormat());
    }

    private function toDate(mixed $value): ?\DateTimeInterface
    {
        try {
            return match (true) {
                $value instanceof \DateTimeInterface => $value,
                \is_int($value) => new \DateTimeImmutable()->setTimestamp($value),
                \is_string($value) && '' !== $value => new \DateTimeImmutable($value),
                default => null,
            };
        } catch (\Exception) {
            return null;
        }
    }

    private function formatBytes(mixed $value): string
    {
        if (!\is_numeric($value)) {
            return $this->stringify($value);
        }

        $bytes = (float) $value;
        $unit = 0;
        while ($bytes >= 1024 && $unit < \count(self::BYTE_UNITS) - 1) {
            $bytes /= 1024;
            ++$unit;
        }

        $decimals = (0 === $unit || $bytes >= 100) ? 0 : 1;

        return \sprintf('%s %s', \preg_replace('/\.0$/', '', \number_format($bytes, $decimals, '.', '')), self::BYTE_UNITS[$unit]);
    }
}
