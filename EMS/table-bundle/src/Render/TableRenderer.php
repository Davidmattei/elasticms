<?php

declare(strict_types=1);

namespace EMS\TableBundle\Render;

use EMS\TableBundle\Query\TableQuery;
use EMS\TableBundle\Security\TableSigner;
use EMS\TableBundle\Table\Column;
use EMS\TableBundle\Table\ColumnFormat;
use EMS\TableBundle\Table\Table;
use EMS\TableBundle\Table\TableConfig;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

final readonly class TableRenderer
{
    public const int PAYLOAD_VERSION = 2;
    public const string TEMPLATE = '@EMSTable/table.html.twig';
    public const string TRANSLATION_DOMAIN = 'emstable';
    public const string ROUTE = 'ems_table_data';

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

    public function __construct(
        private TableSigner $signer,
        private UrlGeneratorInterface $urlGenerator,
        private ?TranslatorInterface $translator = null,
    ) {
    }

    public function render(Environment $twig, Table $table, ?TableQuery $query = null): string
    {
        return $twig->render(self::TEMPLATE, ['table' => $this->view($twig, $table, $query ?? $table->config->query())]);
    }

    /**
     * Response of the data endpoint: the new state and the server-rendered parts the client swaps in.
     *
     * @return array{v: int, state: array{page: int, size: int, sort: ?string, direction: string, search: string}, total: int, filtered: int, pageCount: int, body: string, info: string, pagination: string}
     */
    public function data(Environment $twig, Table $table, TableQuery $query): array
    {
        $view = $this->view($twig, $table, $query);
        $template = $twig->load(self::TEMPLATE);

        return [
            'v' => self::PAYLOAD_VERSION,
            'state' => $view['state'],
            'total' => $view['total'],
            'filtered' => $view['filtered'],
            'pageCount' => $view['pageCount'],
            'body' => $template->renderBlock('ems_table_body', ['table' => $view]),
            'info' => $view['info'],
            'pagination' => $template->renderBlock('ems_table_pagination', ['table' => $view]),
        ];
    }

    /** @return array{state: array{page: int, size: int, sort: ?string, direction: string, search: string}, total: int, filtered: int, pageCount: int, info: string, ...} */
    private function view(Environment $twig, Table $table, TableQuery $query): array
    {
        $config = $table->config;
        $labels = $this->labels($config);

        $filtered = $table->dataSource->count($query);
        $total = '' === $query->search ? $filtered : $table->dataSource->count($query->withSearch(''));
        $pageCount = \max(1, (int) \ceil($filtered / $query->size));
        if ($query->page > $pageCount) {
            $query = $query->withPage($pageCount);
        }

        $rows = [];
        foreach ($table->dataSource->rows($query) as $index => $row) {
            $rows[] = [
                'id' => $config->rowId($index, $row),
                'cells' => \array_map(fn (Column $column): string => $this->renderCell($twig, $config, $column, $row, $labels), $config->columns),
            ];
        }

        $state = [
            'page' => $query->page,
            'size' => $query->size,
            'sort' => $query->sort,
            'direction' => $query->direction->value,
            'search' => $query->search,
        ];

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
            'rows' => $rows,
            'searchable' => $config->searchable,
            'selectable' => $config->selectable,
            'pageSizes' => $config->pageSizes,
            'labels' => $labels,
            'state' => $state,
            'total' => $total,
            'filtered' => $filtered,
            'pageCount' => $pageCount,
            'pages' => $this->pages($labels, $query->page, $pageCount),
            'empty' => '' === $query->search ? $labels['info_empty'] : $labels['no_results'],
            'info' => $this->info($labels, $query->offset(), \count($rows), $filtered, $total),
            'payload' => \json_encode([
                'v' => self::PAYLOAD_VERSION,
                'url' => $this->urlGenerator->generate(self::ROUTE),
                'token' => $this->signer->sign($table->type, $table->options),
                'state' => $state,
            ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE),
        ];
    }

    /** @return array<string, string> */
    private function labels(TableConfig $config): array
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
    private function info(array $labels, int $offset, int $count, int $filtered, int $total): string
    {
        if (0 === $filtered) {
            return $labels['info_empty'];
        }

        $info = \strtr($labels['info'], ['{from}' => (string) ($offset + 1), '{to}' => (string) ($offset + $count), '{total}' => (string) $filtered]);
        if ($filtered !== $total) {
            $info .= ' '.\strtr($labels['info_filtered'], ['{max}' => (string) $total]);
        }

        return $info;
    }

    /**
     * Previous, first, last, current ± 1 with ellipses, next. A null page renders as a disabled item.
     *
     * @param array<string, string> $labels
     *
     * @return list<array{label: string, page: ?int, active: bool}>
     */
    private function pages(array $labels, int $current, int $pageCount): array
    {
        $numbers = \array_values(\array_unique(\array_filter(
            [1, $current - 1, $current, $current + 1, $pageCount],
            static fn (int $page): bool => $page >= 1 && $page <= $pageCount,
        )));
        \sort($numbers);

        $pages = [['label' => $labels['previous'], 'page' => $current > 1 ? $current - 1 : null, 'active' => false]];
        foreach ($numbers as $index => $page) {
            if ($index > 0 && $page - $numbers[$index - 1] > 1) {
                $pages[] = ['label' => '…', 'page' => null, 'active' => false];
            }
            $pages[] = ['label' => (string) $page, 'page' => $page, 'active' => $page === $current];
        }
        $pages[] = ['label' => $labels['next'], 'page' => $current < $pageCount ? $current + 1 : null, 'active' => false];

        return $pages;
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
