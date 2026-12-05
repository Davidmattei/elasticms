<?php

declare(strict_types=1);

namespace EMS\TableBundle\Tests\Unit\Controller;

use EMS\TableBundle\Controller\TableDataController;
use EMS\TableBundle\Tests\Fixtures\TableKit;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class TableDataControllerTest extends TestCase
{
    private TableKit $kit;
    private TableDataController $controller;

    protected function setUp(): void
    {
        $this->kit = new TableKit();
        $this->controller = new TableDataController($this->kit->signer, $this->kit->factory, $this->kit->renderer, $this->kit->twig);
    }

    public function testDefaultState(): void
    {
        $data = $this->request();

        self::assertSame(2, $data['v']);
        self::assertSame(['page' => 1, 'size' => 2, 'sort' => 'created', 'direction' => 'desc', 'search' => ''], $data['state']);
        self::assertSame(3, $data['total']);
        self::assertSame(3, $data['filtered']);
        self::assertSame(2, $data['pageCount']);
        self::assertSame(['u3', 'u2'], $this->rowIds($data['body']));
        self::assertSame('Showing 1 to 2 of 3 rows', $data['info']);
    }

    public function testSortPageAndSize(): void
    {
        $data = $this->request(['sort' => 'name', 'page' => '2']);
        self::assertSame(['page' => 2, 'size' => 2, 'sort' => 'name', 'direction' => 'asc', 'search' => ''], $data['state']);
        self::assertSame(['u3'], $this->rowIds($data['body']));
        self::assertStringContainsString('<button type="button" class="page-link" aria-current="page" data-ems-table-page="2">2</button>', $data['pagination']);
        self::assertStringContainsString('<button type="button" class="page-link" disabled>Next</button>', $data['pagination']);

        $data = $this->request(['sort' => 'name', 'direction' => 'desc', 'size' => '10']);
        self::assertSame(['u3', 'u2', 'u1'], $this->rowIds($data['body']));
        self::assertSame(1, $data['pageCount']);
    }

    public function testPageIsClampedToLastPage(): void
    {
        $data = $this->request(['page' => '99']);

        self::assertSame(2, $data['state']['page']);
        self::assertSame(['u1'], $this->rowIds($data['body']));
    }

    public function testSearch(): void
    {
        $data = $this->request(['search' => 'bo']);
        self::assertSame(['u2'], $this->rowIds($data['body']));
        self::assertSame('Showing 1 to 1 of 1 rows (filtered from 3 rows)', $data['info']);

        $data = $this->request(['search' => 'nobody']);
        self::assertSame([], $this->rowIds($data['body']));
        self::assertStringContainsString('No matching rows found', $data['body']);
        self::assertSame('No rows', $data['info']);
    }

    public function testInvalidValuesFallBackToDefaults(): void
    {
        $data = $this->request(['sort' => 'active', 'direction' => 'up', 'size' => '7']);

        self::assertSame(['page' => 1, 'size' => 2, 'sort' => 'created', 'direction' => 'desc', 'search' => ''], $data['state']);
    }

    public function testSignedOptionsAreUsed(): void
    {
        $data = $this->request(['size' => '10'], $this->kit->signer->sign('users', ['rows' => 1, 'selectable' => false]));

        self::assertSame(1, $data['total']);
        self::assertStringNotContainsString('data-ems-table-select', $data['body']);
    }

    public function testTamperedTokenIsDenied(): void
    {
        [, $hash] = \explode('.', $this->kit->signer->sign('users', ['rows' => 1]));
        [$data] = \explode('.', $this->kit->signer->sign('users', ['rows' => 4]));

        $this->expectException(AccessDeniedHttpException::class);
        $this->request([], $data.'.'.$hash);
    }

    public function testMissingTokenIsDenied(): void
    {
        $this->expectException(AccessDeniedHttpException::class);
        ($this->controller)(new Request());
    }

    public function testUnknownTypeIsNotFound(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->request([], $this->kit->signer->sign('removed', []));
    }

    /**
     * @param array<string, string> $query
     *
     * @return array{v: int, state: array<string, mixed>, total: int, filtered: int, pageCount: int, body: string, info: string, pagination: string}
     */
    private function request(array $query = [], ?string $token = null): array
    {
        $response = ($this->controller)(new Request([...$query, 'token' => $token ?? $this->kit->signer->sign('users', [])]));
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));

        /** @var array{v: int, state: array<string, mixed>, total: int, filtered: int, pageCount: int, body: string, info: string, pagination: string} $data */
        $data = \json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        return $data;
    }

    /** @return list<string> */
    private function rowIds(string $body): array
    {
        \preg_match_all('/data-ems-table-row="([^"]+)"/', $body, $matches);

        return $matches[1];
    }
}
