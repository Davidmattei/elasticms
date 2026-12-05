<?php

declare(strict_types=1);

namespace EMS\TableBundle\Render;

use EMS\TableBundle\DataSource\ArrayDataSource;
use EMS\TableBundle\Table\Column;
use EMS\TableBundle\Table\ColumnFormat;
use EMS\TableBundle\Table\TableConfig;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

final readonly class TableRenderer
{
    public const int PAYLOAD_VERSION = 1;
    public const string TEMPLATE = '@EMSTable/table.html.twig';
    public const string TRANSLATION_DOMAIN = 'emstable';

    private const array DEFAULT_ATTR = ['class' => 'table table-striped table-hover align-middle'];

    public const array DEFAULT_LABELS = [
        'search' => 'Search',
        'page_size' => 'Rows per page',
        'info' => 'Showing {from} to {to} of {total} rows',
        'info_filtered' => '(filtered from {max} rows)',
        'info_empty' => 'No rows',
        'no_results' => 'No matching rows found',
        'pagination' => 'Pagination',
        'previous' => 'Previous',
        'next' => 'Next',
        'select_all' => 'Select all rows',
        'select_row' => 'Select row',
        'yes' => 'Yes',
        'no' => 'No',
    ];

    private const array PLACEHOLDERS = ['{from}' => '{from}', '{to}' => '{to}', '{total}' => '{total}', '{max}' => '{max}'];

    public function __construct(private ?TranslatorInterface $translator = null)
    {
    }

    public function render(Environment $twig, TableConfig $config): string
    {
        return $twig->render(self::TEMPLATE, ['table' => $this->view($twig, $config)]);
    }

    /**
     * @return array{v: int, id: string, columns: list<array{key: string, label: string, sortable: bool, searchable: bool, class: ?string}>, rows: list<array{id: string, cells: list<string>, sort: list<int|float|string|null>, search: string}>, pageSize: int, pageSizes: list<int>, searchable: bool, selectable: bool, sort: array{key: ?string, direction: string}, labels: array<string, string>}
     */
    public function payload(Environment $twig, TableConfig $config): array
    {
        $labels = $this->labels($config);

        return $this->buildPayload($config, $labels, $this->renderRows($twig, $config, $labels));
    }

    /** @return array<string, mixed> */
    public function view(Environment $twig, TableConfig $config): array
    {
        $labels = $this->labels($config);
        $rows = $this->renderRows($twig, $config, $labels);

        $query = $config->initialQuery();
        $dataSource = new ArrayDataSource($config->data, $config->columns);
        $total = $dataSource->count($query);
        $page = [];
        foreach ($dataSource->rows($query) as $index => $row) {
            $page[] = ['id' => $rows[$index]['id'], 'cells' => $rows[$index]['cells']];
        }

        return [
            'id' => $config->id,
            'attr' => [...self::DEFAULT_ATTR, ...$config->attr],
            'columns' => \array_map(static fn (Column $column): array => [
                'key' => $column->key,
                'label' => $column->label,
                'sortable' => $column->sortable,
                'class' => $column->class,
                'sorted' => $column->key === $query->sort ? $query->direction->value : null,
            ], $config->columns),
            'rows' => $page,
            'total' => $total,
            'searchable' => $config->searchable,
            'selectable' => $config->selectable,
            'pageSize' => $config->pageSize,
            'pageSizes' => $config->pageSizes,
            'labels' => $labels,
            'info' => $this->info($labels, $query->offset(), \count($page), $total),
            'payload' => \json_encode($this->buildPayload($config, $labels, $rows), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE),
        ];
    }

    /** @return array<string, string> */
    public function labels(TableConfig $config): array
    {
        $labels = self::DEFAULT_LABELS;
        if (null !== $this->translator) {
            foreach (\array_keys($labels) as $key) {
                $labels[$key] = $this->translator->trans('table.'.$key, self::PLACEHOLDERS, self::TRANSLATION_DOMAIN);
            }
        }

        return [...$labels, ...\array_intersect_key($config->labels, $labels)];
    }

    /** @param array<string, string> $labels */
    private function info(array $labels, int $offset, int $count, int $total): string
    {
        if (0 === $total) {
            return $labels['info_empty'];
        }

        return \strtr($labels['info'], ['{from}' => (string) ($offset + 1), '{to}' => (string) ($offset + $count), '{total}' => (string) $total]);
    }

    /**
     * @param array<string, string>                                                                                 $labels
     * @param array<int, array{id: string, cells: list<string>, sort: list<int|float|string|null>, search: string}> $rows
     *
     * @return array{v: int, id: string, columns: list<array{key: string, label: string, sortable: bool, searchable: bool, class: ?string}>, rows: list<array{id: string, cells: list<string>, sort: list<int|float|string|null>, search: string}>, pageSize: int, pageSizes: list<int>, searchable: bool, selectable: bool, sort: array{key: ?string, direction: string}, labels: array<string, string>}
     */
    private function buildPayload(TableConfig $config, array $labels, array $rows): array
    {
        return [
            'v' => self::PAYLOAD_VERSION,
            'id' => $config->id,
            'columns' => \array_map(static fn (Column $column): array => [
                'key' => $column->key,
                'label' => $column->label,
                'sortable' => $column->sortable,
                'searchable' => $column->searchable,
                'class' => $column->class,
            ], $config->columns),
            'rows' => \array_values($rows),
            'pageSize' => $config->pageSize,
            'pageSizes' => $config->pageSizes,
            'searchable' => $config->searchable,
            'selectable' => $config->selectable,
            'sort' => ['key' => $config->sort, 'direction' => $config->sortDirection->value],
            'labels' => $labels,
        ];
    }

    /**
     * @param array<string, string> $labels
     *
     * @return array<int, array{id: string, cells: list<string>, sort: list<int|float|string|null>, search: string}>
     */
    private function renderRows(Environment $twig, TableConfig $config, array $labels): array
    {
        $rows = [];
        foreach ($config->data as $index => $row) {
            $rows[$index] = [
                'id' => $config->rowId($index, $row),
                'cells' => \array_map(fn (Column $column): string => $this->renderCell($twig, $config, $column, $row, $labels), $config->columns),
                'sort' => \array_map(static fn (Column $column): int|float|string|null => $column->sortable ? $column->sortValue($row) : null, $config->columns),
                'search' => \implode("\n", \array_filter(\array_map(static fn (Column $column): string => $column->searchText($row), $config->columns))),
            ];
        }

        return $rows;
    }

    /** @param array<string, string> $labels */
    private function renderCell(Environment $twig, TableConfig $config, Column $column, mixed $row, array $labels): string
    {
        if (null !== $column->template) {
            $context = ['value' => $column->value($row), 'row' => $row, 'column' => $column, 'tableId' => $config->id];
            $template = $twig->load($column->template);

            return null !== $column->block ? $template->renderBlock($column->block, $context) : $template->render($context);
        }

        $text = $column->text($row);
        if (ColumnFormat::BOOL === $column->format && '' !== $text) {
            $text = '1' === $text ? $labels['yes'] : $labels['no'];
        }

        return \htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
    }
}
