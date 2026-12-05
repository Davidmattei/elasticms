<?php

declare(strict_types=1);

namespace EMS\TableBundle\Tests\Unit\Twig;

use EMS\TableBundle\Render\TableRenderer;
use EMS\TableBundle\Twig\TableExtension;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Extension\AttributeExtension;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

final class TableExtensionTest extends TestCase
{
    private const string SNAPSHOTS = __DIR__.'/../../Resources/snapshots';

    private Environment $twig;

    protected function setUp(): void
    {
        $filesystem = new FilesystemLoader();
        $filesystem->addPath(\dirname(__DIR__, 3).'/templates', 'EMSTable');

        $this->twig = new Environment(new ChainLoader([
            $filesystem,
            new ArrayLoader([
                'cells.html.twig' => '{% block name_cell %}<strong>{{ value }}</strong> ({{ row.id }}, {{ tableId }}){% endblock %}',
                'page.html.twig' => '{{ ems_table(config) }}',
                'payload.html.twig' => '<div data-ems-table="{{ ems_table_payload(config) }}"></div>',
            ]),
        ]), ['strict_variables' => true]);

        $this->twig->addExtension(new AttributeExtension(TableExtension::class));
        $this->twig->addRuntimeLoader(new FactoryRuntimeLoader([
            TableExtension::class => static fn (): TableExtension => new TableExtension(new TableRenderer()),
        ]));
    }

    public function testRenderSnapshot(): void
    {
        $html = $this->twig->render('page.html.twig', ['config' => $this->config()]);

        self::assertStringEqualsFile(self::SNAPSHOTS.'/table.html', $html);
    }

    public function testRenderEmptyTable(): void
    {
        $html = $this->twig->render('page.html.twig', ['config' => ['id' => 'empty', 'columns' => ['name'], 'searchable' => false, 'pageSizes' => []]]);

        self::assertStringContainsString('<td colspan="1" class="text-center text-body-secondary">No rows</td>', $html);
        self::assertStringContainsString('data-ems-table-info>No rows</div>', $html);
        self::assertStringNotContainsString('data-ems-table-toolbar', $html);
    }

    public function testCellValuesAreEscaped(): void
    {
        $html = $this->twig->render('page.html.twig', ['config' => ['id' => 'xss', 'columns' => ['name'], 'data' => [['name' => '<script>alert(1)</script>']]]]);

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('<td>&lt;script&gt;alert(1)&lt;/script&gt;</td>', $html);
    }

    public function testPayload(): void
    {
        $html = $this->twig->render('payload.html.twig', ['config' => $this->config()]);
        self::assertSame(1, \preg_match('/data-ems-table="([^"]+)"/', $html, $matches));

        /** @var array{v: int, rows: list<array{id: string, cells: list<string>, sort: list<mixed>, search: string}>, sort: array{key: string, direction: string}, labels: array<string, string>} $payload */
        $payload = \json_decode(\html_entity_decode($matches[1], \ENT_QUOTES), true, 512, \JSON_THROW_ON_ERROR);

        self::assertSame(1, $payload['v']);
        self::assertCount(3, $payload['rows']);
        self::assertSame(['key' => 'created', 'direction' => 'desc'], $payload['sort']);
        self::assertSame('u1', $payload['rows'][0]['id']);
        self::assertSame(['<strong>Alice</strong> (u1, users)', '2024-01-01', '1.5 KB', 'Yes'], $payload['rows'][0]['cells']);
        self::assertSame(['Alice', 1704067200, 1536, null], $payload['rows'][0]['sort']);
        self::assertSame("Alice\n2024-01-01\n1.5 KB", $payload['rows'][0]['search']);
        self::assertSame('Find', $payload['labels']['search']);
        self::assertSame('Showing {from} to {to} of {total} rows', $payload['labels']['info']);
    }

    /** @return array<string, mixed> */
    private function config(): array
    {
        return [
            'id' => 'users',
            'rowId' => 'id',
            'selectable' => true,
            'pageSize' => 2,
            'pageSizes' => [2, 10],
            'sort' => ['key' => 'created', 'direction' => 'desc'],
            'labels' => ['search' => 'Find'],
            'columns' => [
                ['key' => 'name', 'sortable' => true, 'template' => 'cells.html.twig', 'block' => 'name_cell'],
                ['key' => 'created', 'sortable' => true, 'format' => 'date'],
                ['key' => 'size', 'sortable' => true, 'format' => 'bytes', 'class' => 'text-end'],
                ['key' => 'active', 'format' => 'bool'],
            ],
            'data' => [
                ['id' => 'u1', 'name' => 'Alice', 'created' => '2024-01-01T00:00:00+00:00', 'size' => 1536, 'active' => true],
                ['id' => 'u2', 'name' => 'Bob', 'created' => '2024-02-01T00:00:00+00:00', 'size' => 10, 'active' => false],
                ['id' => 'u3', 'name' => 'Carol', 'created' => '2024-03-01T00:00:00+00:00', 'size' => null, 'active' => null],
            ],
        ];
    }
}
