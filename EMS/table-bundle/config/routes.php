<?php

declare(strict_types=1);

use EMS\TableBundle\Render\TableRenderer;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    $routes->add(TableRenderer::ROUTE, '/data')
        ->controller('ems_table.controller.data')
        ->methods(['GET']);
};
