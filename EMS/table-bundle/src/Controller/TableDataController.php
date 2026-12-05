<?php

declare(strict_types=1);

namespace EMS\TableBundle\Controller;

use EMS\TableBundle\Exception\InvalidTableTokenException;
use EMS\TableBundle\Exception\TableTypeNotFoundException;
use EMS\TableBundle\Render\TableRenderer;
use EMS\TableBundle\Security\TableSigner;
use EMS\TableBundle\Table\TableFactory;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;

final readonly class TableDataController
{
    public function __construct(
        private TableSigner $signer,
        private TableFactory $factory,
        private TableRenderer $renderer,
        private Environment $twig,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        try {
            [$type, $options] = $this->signer->verify($request->query->getString('token'));
            $table = $this->factory->create($type, $options);
        } catch (InvalidTableTokenException|\JsonException $e) {
            throw new AccessDeniedHttpException('Invalid table token', $e);
        } catch (TableTypeNotFoundException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        $query = $table->config->query(
            page: $request->query->getInt('page', 1),
            size: $request->query->has('size') ? $request->query->getInt('size') : null,
            sort: $request->query->getString('sort'),
            direction: $request->query->getString('direction'),
            search: $request->query->getString('search'),
        );

        $response = new JsonResponse($this->renderer->data($this->twig, $table, $query));
        $response->setPrivate();

        return $response;
    }
}
