<?php

declare(strict_types=1);

namespace EMS\TableBundle\Tests\Fixtures;

use EMS\TableBundle\Render\TableRenderer;
use EMS\TableBundle\Security\TableSigner;
use EMS\TableBundle\Table\TableFactory;
use EMS\TableBundle\Twig\TableExtension;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Twig\Environment;
use Twig\Extension\AttributeExtension;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

/**
 * Wires the bundle services by hand: a "users" table type, a Twig environment with ems_table() and the template.
 */
final readonly class TableKit
{
    public TableSigner $signer;
    public TableFactory $factory;
    public TableRenderer $renderer;
    public Environment $twig;

    public function __construct()
    {
        $this->signer = new TableSigner('test-secret');
        $this->factory = new TableFactory(new ServiceLocator(['users' => static fn (): UsersTableType => new UsersTableType()]));

        $routes = new RouteCollection();
        $routes->add(TableRenderer::ROUTE, new Route('/table/data'));
        $this->renderer = new TableRenderer($this->signer, new UrlGenerator($routes, new RequestContext()));

        $filesystem = new FilesystemLoader();
        $filesystem->addPath(\dirname(__DIR__, 2).'/templates', 'EMSTable');
        $this->twig = new Environment(new ChainLoader([
            $filesystem,
            new ArrayLoader([
                'cells.html.twig' => '{% block name_cell %}<strong>{{ value }}</strong> ({{ row.id }}, {{ tableId }}){% endblock %}',
                'page.html.twig' => '{{ ems_table(type, options) }}',
            ]),
        ]), ['strict_variables' => true]);

        $extension = new TableExtension($this->factory, $this->renderer);
        $this->twig->addExtension(new AttributeExtension(TableExtension::class));
        $this->twig->addRuntimeLoader(new FactoryRuntimeLoader([TableExtension::class => static fn (): TableExtension => $extension]));
    }

    /** @param array<string, mixed> $options */
    public function render(array $options = [], string $type = 'users'): string
    {
        return $this->twig->render('page.html.twig', ['type' => $type, 'options' => $options]);
    }

    /** @return array{v: int, url: string, token: string, state: array<string, mixed>} */
    public static function payload(string $html): array
    {
        if (1 !== \preg_match('/data-ems-table="([^"]+)"/', $html, $matches)) {
            throw new \RuntimeException('No payload found');
        }

        /** @var array{v: int, url: string, token: string, state: array<string, mixed>} $payload */
        $payload = \json_decode(\html_entity_decode($matches[1], \ENT_QUOTES), true, 512, \JSON_THROW_ON_ERROR);

        return $payload;
    }
}
