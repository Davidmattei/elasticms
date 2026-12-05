<?php

declare(strict_types=1);

namespace EMS\TableBundle\Tests\Unit\Twig;

use EMS\TableBundle\Exception\TableTypeNotFoundException;
use EMS\TableBundle\Render\TableRenderer;
use EMS\TableBundle\Tests\Fixtures\TableKit;
use PHPUnit\Framework\TestCase;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Twig\Error\RuntimeError;

final class TableExtensionTest extends TestCase
{
    private const string SNAPSHOTS = __DIR__.'/../../Resources/snapshots';

    private TableKit $kit;

    protected function setUp(): void
    {
        $this->kit = new TableKit();
    }

    public function testRenderSnapshot(): void
    {
        self::assertStringEqualsFile(self::SNAPSHOTS.'/table.html', $this->kit->render());
    }

    public function testRenderEmptyTable(): void
    {
        $html = $this->kit->render(['rows' => 0, 'selectable' => false]);

        self::assertStringContainsString('<td colspan="4" class="text-center text-body-secondary">No rows</td>', $html);
        self::assertStringContainsString('data-ems-table-info>No rows</div>', $html);
        self::assertStringNotContainsString('data-ems-table-select', $html);
    }

    public function testCellValuesAreEscaped(): void
    {
        $html = $this->kit->render(['rows' => 4]);

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function testPayloadHasNoRows(): void
    {
        $payload = TableKit::payload($this->kit->render(['selectable' => false]));

        self::assertSame(TableRenderer::PAYLOAD_VERSION, $payload['v']);
        self::assertSame('/table/data', $payload['url']);
        self::assertSame(['users', ['selectable' => false]], $this->kit->signer->verify($payload['token']));
        self::assertSame(['page' => 1, 'size' => 2, 'sort' => 'created', 'direction' => 'desc', 'search' => ''], $payload['state']);
        self::assertSame(['v', 'url', 'token', 'state'], \array_keys($payload));
    }

    public function testUnknownType(): void
    {
        try {
            $this->kit->render(type: 'unknown');
            self::fail('Expected an exception');
        } catch (RuntimeError $e) {
            self::assertInstanceOf(TableTypeNotFoundException::class, $e->getPrevious());
        }
    }

    public function testInvalidOptions(): void
    {
        try {
            $this->kit->render(['rows' => 'all']);
            self::fail('Expected an exception');
        } catch (RuntimeError $e) {
            self::assertInstanceOf(InvalidOptionsException::class, $e->getPrevious());
        }
    }

    public function testOptionsMustBeScalar(): void
    {
        try {
            $this->kit->render(['rows' => new \ArrayObject()]);
            self::fail('Expected an exception');
        } catch (RuntimeError $e) {
            self::assertInstanceOf(InvalidOptionsException::class, $e->getPrevious());
            self::assertStringContainsString('must be scalars', $e->getPrevious()->getMessage());
        }
    }
}
